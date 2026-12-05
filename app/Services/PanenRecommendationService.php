<?php

namespace App\Services;

use App\Models\Kolam;
use App\Models\SiklusKolam;
use App\Support\ModelPanen;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Menyusun masukan model dari basis data dan menjalankan rekomendasi panen.
 *
 * Lapisan ini sengaja dipisah dari ModelPanen supaya kelas model tetap murni
 * rumus tanpa ketergantungan basis data, dan mudah diuji ulang.
 */
class PanenRecommendationService
{
    public function __construct(
        private readonly ModelPanen $model,
        private readonly HargaPasarService $harga,
    ) {}

    /**
     * Rekomendasi untuk satu kolam.
     *
     * $tanggalSampling boleh diisi untuk mengevaluasi sampling historis;
     * bila null dipakai sampling terakhir.
     *
     * @return array<string, mixed>
     */
    public function untukKolam(Kolam $kolam, ?string $tanggalSampling = null): array
    {
        $masukan = $this->masukan($kolam, $tanggalSampling);

        if (($masukan['status'] ?? null) === 'tidak_tersedia') {
            return $masukan;
        }

        $hasil = $this->model->rekomendasi($masukan['nilai']) + $masukan['meta'];

        if (($hasil['status'] ?? null) === 'ok') {
            $hasil = $this->sesuaikanFase($hasil);

            if (($hasil['status'] ?? null) === 'ok') {
                $hasil['penjelasan'] = $this->penjelasan($hasil);
            }
        }

        return $hasil;
    }

    /**
     * Menyesuaikan penyajian menurut fase budidaya.
     *
     * Dua hal yang dijaga di sini:
     *
     * 1. Tanpa catatan pakan, biaya pakan dianggap nol sehingga break-even
     *    jatuh ke angka yang tidak masuk akal. Sistem menolak memberi
     *    keputusan ekonomi daripada menampilkan saran yang menyesatkan.
     * 2. Pada fase awal, kenaikan bobot sangat besar sehingga margin
     *    break-even bisa di atas 90%. Angka itu benar secara aritmetika,
     *    tetapi belum berguna sebagai saran: keputusan panen belum ditentukan
     *    harga. Ditandai agar tidak dibaca sebagai rekomendasi.
     *
     * @param  array<string, mixed>  $hasil
     * @return array<string, mixed>
     */
    private function sesuaikanFase(array $hasil): array
    {
        $umur = (float) ($hasil['umur_hari'] ?? 0);
        $pakan = (float) ($hasil['pakan_interval_g'] ?? 0);
        $margin = (float) ($hasil['margin_break_even_persen'] ?? 0);

        // 1. Data pakan hilang pada siklus yang sudah berjalan beberapa hari.
        if ($pakan <= 0 && $umur > 3) {
            return [
                'status' => 'tidak_dapat_diestimasi',
                'alasan' => 'Catatan pakan pada interval ini belum ada, sehingga biaya pakan tidak bisa dihitung. '
                    .'Tanpa biaya pakan, harga break-even akan tampak jauh lebih rendah daripada kenyataan. '
                    .'Lengkapi data pakan, lalu muat ulang.',
                'bobot_sekarang_g' => $hasil['bobot_sekarang_g'] ?? null,
                'bobot_target_g' => $hasil['bobot_target_g'] ?? null,
                'umur_hari' => $umur,
                'peringatan' => [
                    'Rekomendasi ekonomi ditahan sampai ada catatan pakan minimal satu interval.',
                ],
            ] + ($hasil['meta'] ?? []);
        }

        // 2. Fase awal: harga belum menentukan, beri catatan eksplisit.
        if ($margin > 50) {
            $hasil['fase'] = 'awal';
            $hasil['catatan_fase'] = sprintf(
                'Ikan masih berada di fase pertumbuhan cepat, sehingga margin break-even %.0f%% — '
                .'harga boleh turun sangat banyak sebelum menunggu merugikan. Pada fase ini keputusan panen '
                .'ditentukan pertumbuhan, bukan harga; pemantauan harga baru relevan menjelang target.',
                $margin,
            );
        } else {
            $hasil['fase'] = 'menjelang_panen';
            $hasil['catatan_fase'] = null;
        }

        return $hasil;
    }

    /**
     * Penjelasan bahasa awam untuk setiap angka penting.
     *
     * Bagian ini sengaja dipisah dari hasil hitung supaya antarmuka dan CLI
     * bisa menampilkan "apa artinya" tanpa menebak-nebak. Semua label menyebut
     * asal angka secara jujur: kalender sandbox untuk pertumbuhan, tanggal
     * nyata untuk harga.
     *
     * @param  array<string, mixed>  $hasil
     * @return array<string, mixed>
     */
    private function penjelasan(array $hasil): array
    {
        $tanggalSampling = Carbon::parse((string) $hasil['tanggal_sampling']);
        $tanggalHarga = Carbon::parse((string) $hasil['harga_terakhir']['tanggal']);
        $umurHarga = (int) $tanggalHarga->diffInDays($tanggalSampling, false);
        $lewatData = $tanggalSampling->greaterThan($tanggalHarga);

        $statusHarga = match ((string) $hasil['sumber_harga_target']) {
            'prakiraan' => 'prakiraan',
            'skenario_pola_musiman' => 'skenario',
            default => 'tidak_diketahui',
        };

        $labelStatus = [
            'prakiraan' => 'Prakiraan dari rata-rata 30 hari terakhir, dengan rentang 90%.',
            'skenario' => 'Bukan prakiraan. Angka memakai pola musiman 2024–2026 karena belum ada harga nyata untuk tanggal itu.',
            'tidak_diketahui' => 'Asal angka belum diketahui.',
        ][$statusHarga];

        $breakEven = (float) $hasil['harga_break_even_rp'];
        $nilaiSekarang = (float) $hasil['nilai_sekarang_rp'];
        $biayaPakan = (float) $hasil['biaya_pakan_rp'];
        $biomassTarget = (float) $hasil['biomass_target_kg'];
        $margin = (float) $hasil['margin_break_even_persen'];

        return [
            'waktu' => [
                'tanggal_evaluasi' => $tanggalSampling->toDateString(),
                'kalender' => 'sandbox',
                'catatan' => 'Tanggal pertumbuhan mengikuti kalender sandbox, bukan tanggal nyata. '
                    .'Satu hari sandbox mewakili waktu budidaya yang dipercepat.',
            ],
            'harga' => [
                'nilai_rp' => (float) $hasil['harga_sekarang_rp'],
                'tanggal' => $tanggalHarga->toDateString(),
                'umur_hari' => $umurHarga,
                'status' => $hasil['harga_status'] ?? ($lewatData ? 'historis' : 'terkini'),
                'segar' => (bool) ($hasil['harga_ringkasan']['segar'] ?? false),
                'umur_data_hari' => (int) ($hasil['harga_ringkasan']['umur_hari'] ?? 0),
                'diperbarui_pada' => $hasil['harga_ringkasan']['diperbarui_pada'] ?? null,
                'sumber' => (string) config('modelling.harga_meta.sumber', 'Info Pangan Jakarta'),
                'level' => (string) config('modelling.harga_meta.level_harga', 'eceran pasar'),
                'wilayah' => (string) config('modelling.harga_meta.wilayah', 'DKI Jakarta'),
                'arti' => 'Harga yang dibayar pembeli di pasar eceran, bukan harga yang diterima pembudidaya. '
                    .'Selisihnya bisa 20–30% lebih rendah di tingkat pengepul.',
                'catatan' => match ($hasil['harga_status'] ?? '') {
                    'sebelum_data' => "Data harga belum mencakup tanggal sandbox "
                        ."({$tanggalSampling->toDateString()}). Dipakai harga paling awal yang tersedia "
                        ."({$tanggalHarga->toDateString()}), sehingga angkanya indikatif.",
                    'historis' => "Kalender sandbox sudah berada di {$tanggalSampling->toDateString()}, "
                        ."sedangkan harga pasar nyata baru tercatat sampai {$tanggalHarga->toDateString()} "
                        ."(selisih {$umurHarga} hari). Dipakai harga terakhir yang tersedia; "
                        .'nilai panen sekarang bersifat perkiraan, bukan harga yang benar-benar berlaku.',
                    default => "Harga nyata pada {$tanggalHarga->toDateString()}.",
                },
                'selisih_hari' => $umurHarga,
            ],
            'harga_target' => [
                'nilai_rp' => (float) $hasil['harga_target_rp'],
                'status' => $statusHarga,
                'arti' => $labelStatus,
                'batas_bawah_rp' => $hasil['harga_target_bawah_rp'],
                'batas_atas_rp' => $hasil['harga_target_atas_rp'],
                'catatan' => $statusHarga === 'skenario'
                    ? 'Karena itu skenario "menunggu target" hanya layak dibaca sebagai arah, bukan janji angka.'
                    : 'Rentang 90% berarti 9 dari 10 kejadian historis jatuh di dalam batas ini.',
            ],
            'break_even' => [
                'nilai_rp' => $breakEven,
                'margin_persen' => $margin,
                'rumus' => '(nilai panen sekarang + biaya pakan menunggu) ÷ bobot saat target',
                'contoh' => [
                    'nilai_sekarang_rp' => $nilaiSekarang,
                    'biaya_pakan_rp' => $biayaPakan,
                    'biomass_target_kg' => $biomassTarget,
                    'hasil_rp' => $breakEven,
                ],
                'arti' => 'Harga jual minimum di tanggal target agar menunggu tidak lebih buruk daripada menjual sekarang.',
                'cara_baca' => sprintf(
                    'Kalau harga di tanggal target diperkirakan masih di atas Rp%s/kg, menunggu lebih untung. '
                    .'Kalau turun di bawahnya, jual sekarang lebih untung. Margin %s%% berarti harga boleh turun '
                    .'sampai %s%% sebelum menunggu berhenti menguntungkan.',
                    number_format($breakEven, 0, ',', '.'),
                    number_format($margin, 1, ',', '.'),
                    number_format($margin, 1, ',', '.'),
                ),
                'catatan' => 'Biaya pakan dihitung dari pakan yang benar-benar tercatat selama menunggu, '
                    .'dengan asumsi harga pakan Rp'.number_format((float) config('modelling.harga_pakan_rp_per_kg', 13000), 0, ',', '.').'/kg.',
            ],
            'keputusan' => [
                'nilai' => (string) $hasil['keputusan'],
                'kepastian' => (string) $hasil['kepastian'],
                'fase' => $hasil['fase'] ?? null,
                'catatan_fase' => $hasil['catatan_fase'] ?? null,
                'ringkas' => match ((string) $hasil['keputusan']) {
                    'menunggu' => 'Menunggu ke target masih menguntungkan.',
                    'panen_sekarang' => 'Menjual sekarang lebih menguntungkan.',
                    default => 'Belum bisa dipastikan; harga berada di sekitar titik impas.',
                },
                'arti_kepastian' => match ((string) $hasil['kepastian']) {
                    'pasti' => 'Seluruh rentang prakiraan berada di satu sisi harga break-even.',
                    'rentang' => 'Harga break-even berada di dalam rentang prakiraan, jadi arah masih bisa berubah.',
                    'skenario' => 'Belum ada harga pasar nyata untuk tanggal target, sehingga angka memakai pola musiman 2024–2026.',
                    default => '',
                },
            ],
        ];
    }

    /**
     * Menyusun masukan model tanpa menjalankannya. Dipakai untuk audit fitur.
     *
     * @return array<string, mixed>
     */
    public function masukan(Kolam $kolam, ?string $tanggalSampling = null): array
    {
        $sampling = $this->sampling($kolam->id, $tanggalSampling);

        if ($sampling === null) {
            return $this->tidakTersedia(
                'Belum ada sampling pertumbuhan. Rekomendasi panen memerlukan minimal satu data sampling.'
            );
        }

        $tanggalSampling = Carbon::parse($sampling->tanggal)->startOfDay();
        $siklus = $this->konteksSiklus($kolam, $tanggalSampling);

        if ($siklus === null) {
            return $this->tidakTersedia(
                'Kolam belum memiliki siklus budidaya maupun waktu mulai sandbox.'
            );
        }

        $sebelumnya = $this->samplingSebelum($kolam->id, $tanggalSampling);
        $tanggalMulai = $siklus['tanggal_mulai'];

        // Konvensi data latih: umur hari pertama = 1, bukan 0.
        $umurHari = max(1, $tanggalMulai->diffInDays($tanggalSampling) + 1);
        $intervalHari = $sebelumnya === null
            ? null
            : max(1, Carbon::parse($sebelumnya->tanggal)->startOfDay()->diffInDays($tanggalSampling));

        $pakanInterval = $this->pakanInterval(
            $kolam->id,
            $sebelumnya === null ? $tanggalMulai : Carbon::parse($sebelumnya->tanggal)->startOfDay()->addDay(),
            $tanggalSampling,
        );

        $kematian = $this->kematian(
            $kolam->id,
            $sebelumnya === null ? $tanggalMulai->copy()->subDay() : Carbon::parse($sebelumnya->tanggal)->startOfDay(),
            $tanggalSampling,
            $siklus,
            $sampling,
        );

        // Harga dipotong pada tanggal sampling. Tanpa ini, tanggal sandbox di
        // masa lalu akan memakai harga yang belum terjadi saat itu.
        $tanggalAcuanHarga = $tanggalSampling->toDateString();
        $hargaPada = $this->harga->terakhirSampai($tanggalAcuanHarga);
        $statusHarga = 'terkini';

        if ($hargaPada === null) {
            // Sampling lebih awal daripada seluruh data harga.
            $hargaPada = $this->harga->pertama();
            $statusHarga = 'sebelum_data';
        } elseif ($tanggalAcuanHarga > $hargaPada['tanggal']) {
            // Kalender sandbox sudah melewati harga nyata terakhir.
            $statusHarga = 'historis';
        }

        $hargaHarian = $statusHarga === 'sebelum_data'
            ? $this->harga->nTerakhir()
            : $this->harga->nTerakhirSampai($tanggalAcuanHarga);

        if ($hargaHarian === []) {
            $hargaHarian = $this->harga->nTerakhir();
        }

        $nilai = [
            'tanggal_evaluasi' => $tanggalSampling->toDateString(),
            'bobot_sekarang_g' => (float) $sampling->bobot_rata_g,
            'target_bobot_g' => $siklus['target_bobot_g'],
            'umur_hari' => $umurHari,
            'hari_ke_sampling_sebelumnya' => $intervalHari,
            'pakan_interval_g' => $pakanInterval,
            'jumlah_ikan_mati_interval_ekor' => $kematian['interval'],
            'jumlah_ikan_ditebar' => $siklus['jumlah_tebar'],
            'jumlah_ikan_mati_kumulatif' => $kematian['kumulatif'],
            'harga_sekarang_rp' => $hargaPada['harga_rp'],
            'harga_harian_terakhir' => $hargaHarian,
            'tanggal_data_terakhir' => $hargaPada['tanggal'],
        ];
        if ($intervalHari !== null) {
            $nilai['interval_hari'] = $intervalHari;
        }

        $peringatan = [];
        if ($pakanInterval <= 0) {
            $peringatan[] = 'Tidak ada catatan pakan pada interval ini; prediksi bobot dapat terlalu rendah.';
        }

        return [
            'nilai' => $nilai,
            'meta' => [
                'kolam_id' => $kolam->id,
                'kolam_kode' => $kolam->kode,
                'siklus_urutan' => $siklus['urutan'],
                'siklus_id' => $siklus['id'],
                'tanggal_sampling' => $tanggalSampling->toDateString(),
                'umur_hari' => $umurHari,
                'bobot_sekarang_g' => (float) $sampling->bobot_rata_g,
                'pakan_interval_g' => $pakanInterval,
                'peringatan' => $peringatan,
                'harga_terakhir' => $hargaPada,
                'harga_status' => $statusHarga,
                'harga_ringkasan' => $this->harga->ringkasan(),
            ],
        ];
    }

    private function sampling(int $kolamId, ?string $tanggal): ?object
    {
        $query = DB::table('sampling_pertumbuhans')->where('kolam_id', $kolamId);

        if ($tanggal !== null) {
            $query->whereDate('tanggal', $tanggal);
        }

        return $query->orderByDesc('tanggal')->orderByDesc('id')->first();
    }

    private function samplingSebelum(int $kolamId, Carbon $tanggal): ?object
    {
        return DB::table('sampling_pertumbuhans')
            ->where('kolam_id', $kolamId)
            ->where('tanggal', '<', $tanggal->toDateString())
            ->orderByDesc('tanggal')
            ->first();
    }

    /**
     * Konteks siklus yang mencakup tanggal sampling.
     *
     * Satu kolam bisa punya beberapa siklus berurutan, jadi siklus terbaru
     * belum tentu siklus yang berlaku pada sampling lama. Bila kolam belum
     * punya baris siklus, dipakai kolom rencana pada tabel kolam.
     *
     * @return array{id: int|null, urutan: int, jumlah_tebar: int, target_bobot_g: float, jumlah_mati: int, tanggal_mulai: Carbon}|null
     */
    private function konteksSiklus(Kolam $kolam, Carbon $tanggal): ?array
    {
        $kandidat = SiklusKolam::query()
            ->where('kolam_id', $kolam->id)
            ->whereDate('tanggal_mulai', '<=', $tanggal->toDateString())
            ->orderByDesc('urutan')
            ->get();

        $siklus = null;
        foreach ($kandidat as $baris) {
            $selesai = $baris->tanggal_selesai;
            if ($selesai === null || Carbon::parse($selesai)->startOfDay()->gte($tanggal)) {
                $siklus = $baris;
                break;
            }
        }

        // Tanggal sampling lebih awal dari semua siklus: pakai siklus paling awal.
        $siklus ??= SiklusKolam::query()
            ->where('kolam_id', $kolam->id)
            ->orderBy('urutan')
            ->first();

        if ($siklus !== null) {
            return [
                'id' => (int) $siklus->id,
                'urutan' => (int) $siklus->urutan,
                'jumlah_tebar' => (int) $siklus->jumlah_tebar,
                'target_bobot_g' => (float) $siklus->target_bobot_g,
                'jumlah_mati' => (int) $siklus->jumlah_mati,
                'tanggal_mulai' => Carbon::parse($siklus->tanggal_mulai)->startOfDay(),
            ];
        }

        if ($kolam->waktu_mulai_sandbox === null || $kolam->bobot_target_panen_g === null) {
            return null;
        }

        return [
            'id' => null,
            'urutan' => 1,
            'jumlah_tebar' => (int) $kolam->jumlah_ikan_awal,
            'target_bobot_g' => (float) $kolam->bobot_target_panen_g,
            'jumlah_mati' => 0,
            'tanggal_mulai' => Carbon::parse($kolam->waktu_mulai_sandbox)->startOfDay(),
        ];
    }

    /**
     * Jumlah ikan mati pada interval dan secara kumulatif.
     *
     * Sumber utamanya tabel `ikans` (status mati + tanggal_mati), karena
     * begitulah data latih diturunkan. Bila kolam tidak mencatat ikan
     * individual, dipakai isian pada sampling dan siklus.
     *
     * @return array{interval: int, kumulatif: int}
     */
    private function kematian(
        int $kolamId,
        Carbon $batasBawah,
        Carbon $batasAtas,
        array $siklus,
        object $sampling,
    ): array {
        $punyaIkan = DB::table('ikans')->where('kolam_id', $kolamId)->exists();

        if (! $punyaIkan) {
            return [
                'interval' => (int) ($sampling->jumlah_mati ?? 0),
                'kumulatif' => $siklus['jumlah_mati'],
            ];
        }

        $dasar = DB::table('ikans')
            ->where('kolam_id', $kolamId)
            ->where('status', 'mati')
            ->whereNotNull('tanggal_mati');

        $interval = (clone $dasar)
            ->whereDate('tanggal_mati', '>', $batasBawah->toDateString())
            ->whereDate('tanggal_mati', '<=', $batasAtas->toDateString())
            ->count();

        $kumulatif = (clone $dasar)
            ->whereDate('tanggal_mati', '<=', $batasAtas->toDateString())
            ->count();

        return ['interval' => (int) $interval, 'kumulatif' => (int) $kumulatif];
    }

    /**
     * Total pakan dari batas bawah sampai tanggal sampling.
     *
     * Sampling pertama memakai awal siklus sebagai batas bawah, karena itulah
     * yang dipakai saat model dilatih.
     */
    private function pakanInterval(int $kolamId, Carbon $mulai, Carbon $tanggalSampling): float
    {
        return (float) DB::table('log_pakans')
            ->where('kolam_id', $kolamId)
            ->whereDate('waktu', '>=', $mulai->toDateString())
            ->whereDate('waktu', '<=', $tanggalSampling->toDateString())
            ->sum('jumlah_g');
    }

    /**
     * @return array<string, mixed>
     */
    private function tidakTersedia(string $alasan): array
    {
        return ['status' => 'tidak_tersedia', 'alasan' => $alasan];
    }
}
