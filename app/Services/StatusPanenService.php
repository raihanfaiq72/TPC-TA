<?php

namespace App\Services;

use App\Models\Kolam;
use App\Models\SiklusKolam;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Satu sumber kebenaran untuk status panen.
 *
 * Dipakai semua controller, worker, dan perintah CLI. Service ini hanya
 * membaca; penyimpanan ada di PanenRecommendationService::simpan().
 */
class StatusPanenService
{
    public const BELUM_LENGKAP = 'data belum lengkap';

    public const PERLU_EVALUASI = 'perlu evaluasi';

    public const BELUM_SIAP = 'belum siap';

    public const HAMPIR_SIAP = 'hampir siap';

    public const SIAP_PANEN = 'siap panen';

    public function __construct(private readonly AmbangAirService $ambang) {}

    /**
     * @return array<string, mixed>
     */
    public function evaluasi(Kolam $kolam, ?Carbon $waktu = null): array
    {
        return $this->evaluasiBanyak(collect([$kolam]), $waktu)[$kolam->id];
    }

    /**
     * Status banyak kolam dengan jumlah query tetap.
     *
     * @param  Collection<int, Kolam>  $kolams
     * @return array<int, array<string, mixed>> berkunci ID kolam
     */
    public function evaluasiBanyak(Collection $kolams, ?Carbon $waktu = null): array
    {
        if ($kolams->isEmpty()) {
            return [];
        }

        $ids = $kolams->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $siklus = SiklusKolam::berjalanUntuk($ids);
        $sampling = $this->sampling($ids, $siklus);
        $ikan = DB::table('ikans')
            ->whereIn('kolam_id', $ids)
            ->groupBy('kolam_id')
            ->selectRaw("kolam_id, COUNT(*) AS total, SUM(CASE WHEN status = 'hidup' THEN 1 ELSE 0 END) AS hidup")
            ->get()
            ->keyBy('kolam_id');

        $pita = $this->ambang->pita();
        $pembacaan = $this->pembacaanTerakhir($ids);
        $jendela = max(1, (int) config('sandbox.rekomendasi.jendela_air_hari'));
        $mulai = [];
        $akhir = [];
        $sekarang = [];
        foreach ($kolams as $kolam) {
            $sekarang[$kolam->id] = $waktu?->copy() ?? $kolam->waktuVirtual();
            $akhir[$kolam->id] = $sekarang[$kolam->id]->toDateTimeString();
            $mulai[$kolam->id] = $sekarang[$kolam->id]->copy()->subDays($jendela)->toDateTimeString();
        }
        $skorAir = $this->ambang->skor($mulai, $akhir, $pita);

        $hasil = [];
        foreach ($kolams as $kolam) {
            $baris = $sampling->get($kolam->id, collect());
            $hasil[$kolam->id] = $this->susun(
                $kolam,
                $siklus->get($kolam->id),
                $baris,
                $this->ikanHidup($kolam, $siklus->get($kolam->id), $baris, $ikan->get($kolam->id)),
                $this->air($pembacaan->get($kolam->id, collect()), $pita, $skorAir[$kolam->id] ?? null),
                $sekarang[$kolam->id],
            );
        }

        return $hasil;
    }

    /**
     * @param  Collection<int, object>  $sampling  terbaru lebih dulu
     * @param  array<string, mixed>  $air
     * @return array<string, mixed>
     */
    private function susun(Kolam $kolam, ?SiklusKolam $siklus, Collection $sampling, int $hidup, array $air, Carbon $sekarang): array
    {
        $cfg = config('sandbox.rekomendasi');
        $target = (float) ($siklus->target_bobot_g ?? $kolam->bobot_target_panen_g);
        $targetBiomassa = $siklus?->target_biomassa_kg;
        $terakhir = $sampling->first();
        $bobot = $terakhir === null ? null : (float) $terakhir->bobot_rata_g;
        $tanggal = $terakhir === null ? null : Carbon::parse($terakhir->tanggal)->startOfDay();
        $umur = $tanggal === null ? null : (int) $tanggal->diffInDays($sekarang->copy()->startOfDay());
        $jadwal = ($tanggal ?? Carbon::parse($siklus->tanggal_mulai ?? $kolam->waktu_mulai_sandbox)->startOfDay())
            ->copy()->addDays((int) config('sandbox.sampling.jarak_minimal_hari'));
        $biomassa = $bobot === null ? null : $bobot * $hidup / 1000;
        $biomassaKurang = $targetBiomassa !== null && $biomassa !== null && round($biomassa, 4) < $targetBiomassa;

        $timbang = $jadwal->lte($sekarang)
            ? 'Timbang lagi hari ini.'
            : 'Timbang lagi '.$this->tanggal($jadwal).'.';
        $ringkas = $bobot === null ? '' : sprintf('Bobot %s g dari target %s g.', $this->angka($bobot), $this->angka($target));
        $kritis = collect($air['parameter'])->firstWhere('tingkat', 'kritis');

        [$status, $alasan, $tindakan, $jenis] = match (true) {
            $target <= 0 => [self::BELUM_LENGKAP, 'Target bobot belum diisi dengan benar.', 'Isi target bobot lebih dari 0 gram.', 'ubah_target'],
            $bobot === null || $bobot <= 0 => [
                self::BELUM_LENGKAP,
                'Ikan pada siklus ini belum pernah ditimbang.',
                $jadwal->lte($sekarang) ? 'Timbang ikan hari ini.' : 'Timbang ikan pertama kali '.$this->tanggal($jadwal).'.',
                'timbang',
            ],
            $kritis !== null => [
                self::PERLU_EVALUASI,
                sprintf('%s kritis: %s %s%s.', $kritis['nama'], $this->angka($kritis['nilai'], 2), $kritis['satuan'], $kritis['zona'] === null ? '' : ' di zona '.$kritis['zona']),
                $kritis['saran'] ?? 'Periksa kondisi air.',
                'periksa_air',
            ],
            $umur > (int) $cfg['sampling_kedaluwarsa_hari'] => [
                self::PERLU_EVALUASI,
                sprintf('Timbangan terakhir sudah %d hari lalu (%s), jadi bobotnya mungkin sudah berubah.', $umur, $this->tanggal($tanggal)),
                'Timbang ulang hari ini.',
                'timbang',
            ],
            $bobot < (float) $cfg['hampir_siap'] * $target => [self::BELUM_SIAP, $ringkas, $timbang, 'timbang'],
            $bobot < $target => [self::HAMPIR_SIAP, $ringkas, $timbang, 'timbang'],
            $biomassaKurang => [
                self::HAMPIR_SIAP,
                sprintf('Bobot sudah mencapai target, tetapi total ikan %s kg dari target %s kg.', $this->angka($biomassa), $this->angka($targetBiomassa)),
                'Lanjutkan pemeliharaan. '.$timbang,
                'timbang',
            ],
            default => [self::SIAP_PANEN, $ringkas, 'Atur jadwal panen dan bandingkan harga.', 'lihat_rencana'],
        };

        $skorBobot = $target > 0 && $bobot !== null ? min(100.0, $bobot / $target * 100) : 0.0;
        $skorAir = $air['skor'] ?? 0.0;

        return [
            'status' => $status,
            'alasan' => $alasan,
            'tindakan' => $tindakan,
            'jenis_tindakan' => $jenis,
            'siklus_id' => $siklus?->id,
            'siklus_urutan' => $siklus->urutan ?? 1,
            'bobot_g' => $bobot,
            'target_g' => $target,
            'persen_target' => round($skorBobot, 2),
            'tanggal_sampling' => $tanggal?->toDateString(),
            'umur_sampling_hari' => $umur,
            'jumlah_sampling' => $sampling->count(),
            'timbang_berikutnya' => $jadwal->toDateString(),
            'ikan_hidup' => $hidup,
            'biomassa_kg' => $biomassa === null ? null : round($biomassa, 3),
            'target_biomassa_kg' => $targetBiomassa,
            'skor_bobot' => round($skorBobot, 2),
            'skor_air' => round($skorAir, 2),
            'skor_kesiapan' => round((float) $cfg['bobot_skor'] * $skorBobot + (float) $cfg['air_skor'] * $skorAir, 2),
            'air' => $air,
            'waktu_virtual' => $sekarang->toDateTimeString(),
        ];
    }

    /**
     * Sampling siklus berjalan per kolam, terbaru lebih dulu.
     *
     * @param  array<int, int>  $ids
     * @param  Collection<int, SiklusKolam>  $siklus
     * @return Collection<int, Collection<int, object>>
     */
    private function sampling(array $ids, Collection $siklus): Collection
    {
        $tanpaSiklus = array_values(array_diff($ids, $siklus->keys()->all()));

        return DB::table('sampling_pertumbuhans')
            ->where(fn ($q) => $q
                ->whereIn('siklus_id', $siklus->pluck('id')->all())
                ->orWhere(fn ($w) => $w->whereIn('kolam_id', $tanpaSiklus)->whereNull('siklus_id')))
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->get(['kolam_id', 'tanggal', 'bobot_rata_g', 'jumlah_mati'])
            ->groupBy('kolam_id');
    }

    /**
     * Ikan hidup pada siklus berjalan. Kolam tanpa catatan ikan per ekor
     * memakai jumlah tebar dikurangi kematian yang dicatat saat timbang.
     *
     * @param  Collection<int, object>  $sampling
     */
    private function ikanHidup(Kolam $kolam, ?SiklusKolam $siklus, Collection $sampling, ?object $ikan): int
    {
        if ($ikan !== null && $siklus?->status !== 'selesai') {
            return (int) $ikan->hidup;
        }

        return max(0, (int) ($siklus->jumlah_tebar ?? $kolam->jumlah_ikan_awal)
            - max((int) ($siklus->jumlah_mati ?? 0), (int) $sampling->sum('jumlah_mati')));
    }

    /**
     * Pembacaan valid terakhir tiap perangkat air, satu query untuk semua kolam.
     *
     * @param  array<int, int>  $ids
     * @return Collection<int, Collection<int, object>>
     */
    private function pembacaanTerakhir(array $ids): Collection
    {
        return DB::table('perangkats as p')
            ->join('pembacaan_sensors as ps', 'ps.id', '=', DB::raw(
                "(SELECT b.id FROM pembacaan_sensors b WHERE b.perangkat_id = p.id AND b.kualitas_data = 'normal' "
                .'AND b.nilai IS NOT NULL ORDER BY b.waktu_ukur DESC, b.id DESC LIMIT 1)'
            ))
            ->leftJoin('zona_kolams as z', 'z.id', '=', 'ps.zona_id')
            ->whereIn('p.kolam_id', $ids)
            ->whereIn('ps.parameter', AmbangAirService::PARAMETER)
            ->orderByDesc('ps.waktu_ukur')
            ->orderByDesc('ps.id')
            ->get(['p.kolam_id', 'ps.parameter', 'ps.nilai', 'ps.satuan', 'ps.waktu_ukur', 'z.nama as zona'])
            ->groupBy('kolam_id');
    }

    /**
     * Kondisi tiap parameter; zona terburuk yang mewakili.
     *
     * @param  Collection<int, object>  $pembacaan
     * @return array{tingkat: string|null, skor: float|null, parameter: list<array<string, mixed>>}
     */
    private function air(Collection $pembacaan, Collection $pita, ?float $skor): array
    {
        $daftar = [];

        foreach (AmbangAirService::PARAMETER as $parameter) {
            $terburuk = null;

            // Urut terbaru; per zona hanya pembacaan paling baru yang dinilai.
            foreach ($pembacaan->where('parameter', $parameter)->unique('zona') as $baca) {
                $nilai = (float) $baca->nilai;
                $aturan = $this->ambang->cocok($pita, $parameter, $baca->zona, $nilai);
                $tingkat = $aturan?->tingkat;

                if ($terburuk !== null
                    && (AmbangAirService::URUTAN[$tingkat] ?? -1) <= (AmbangAirService::URUTAN[$terburuk['tingkat']] ?? -1)) {
                    continue;
                }

                $terburuk = [
                    'parameter' => $parameter,
                    'nama' => AmbangAirService::NAMA[$parameter],
                    'nilai' => round($nilai, 3),
                    'satuan' => $baca->satuan,
                    'zona' => $baca->zona,
                    'tingkat' => $tingkat,
                    'saran' => $aturan === null ? null : $this->ambang->saran($pita, $aturan, $nilai),
                    'waktu_ukur' => (string) $baca->waktu_ukur,
                ];
            }

            $daftar[] = $terburuk ?? [
                'parameter' => $parameter,
                'nama' => AmbangAirService::NAMA[$parameter],
                'nilai' => null,
                'satuan' => null,
                'zona' => null,
                'tingkat' => null,
                'saran' => null,
                'waktu_ukur' => null,
            ];
        }

        $tingkat = collect($daftar)
            ->whereNotNull('tingkat')
            ->sortByDesc(fn (array $p): int => AmbangAirService::URUTAN[$p['tingkat']])
            ->first()['tingkat'] ?? null;

        return ['tingkat' => $tingkat, 'skor' => $skor === null ? null : round($skor, 2), 'parameter' => $daftar];
    }

    private function angka(float $nilai, int $desimal = 1): string
    {
        $teks = number_format($nilai, $desimal, ',', '.');

        return str_contains($teks, ',') ? rtrim(rtrim($teks, '0'), ',') : $teks;
    }

    private function tanggal(Carbon $tanggal): string
    {
        return $tanggal->copy()->locale('id')->translatedFormat('j F');
    }
}
