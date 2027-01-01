<?php

namespace App\Services;

use App\Models\Kolam;
use App\Models\RekomendasiPanen;
use App\Models\SiklusKolam;
use App\Support\ModelPanen;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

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
        private readonly StatusPanenService $status,
    ) {}

    private const NAMA_FITUR = [
        'bobot_rata_rata_sampel_g' => 'bobot sampel',
        'umur_hari' => 'umur ikan',
        'hari_ke_sampling_sebelumnya' => 'jarak antar-timbang',
        'pakan_per_ekor_g' => 'pakan per ekor',
        'kematian_interval_persen' => 'persentase kematian',
    ];

    private const KOLOM_EKONOMI = [
        'harga_sekarang_rp',
        'harga_target_rp',
        'harga_break_even_rp',
        'margin_break_even_persen',
        'nilai_sekarang_rp',
        'nilai_target_bersih_rp',
        'keputusan',
        'kepastian',
        'sumber_harga_target',
    ];

    /**
     * Rekomendasi untuk satu kolam.
     *
     * $tanggalSampling boleh diisi untuk mengevaluasi sampling historis;
     * bila null dipakai sampling terakhir pada siklus berjalan, dan hasilnya
     * tunduk pada status dari StatusPanenService.
     *
     * @return array<string, mixed>
     */
    public function untukKolam(Kolam $kolam, ?string $tanggalSampling = null, ?Carbon $waktu = null): array
    {
        $status = $this->status->evaluasi($kolam, $waktu);
        $masukan = $this->masukan($kolam, $tanggalSampling);

        if (($masukan['status'] ?? null) === 'tidak_tersedia') {
            return $masukan + ['status_panen' => $status];
        }

        $meta = $masukan['meta'] + ['status_panen' => $status];
        $tahan = $this->alasanDitahan($status, $masukan, $tanggalSampling !== null);

        if ($tahan !== null) {
            return $tahan + ['bobot_target_g' => $masukan['nilai']['target_bobot_g']] + $meta;
        }

        $hasil = $this->model->rekomendasi($masukan['nilai']);
        $luar = array_map(fn (string $f): string => self::NAMA_FITUR[$f] ?? $f, $hasil['fitur_di_luar_rentang'] ?? []);

        if ($luar !== []) {
            $meta['peringatan'][] = ucfirst(implode(', ', $luar)).' di luar jangkauan data latih, jadi perkiraan kurang bisa diandalkan.';
        }

        $hasil += $meta;

        if ($hasil['status'] === 'ok') {
            $hasil = $this->tandaiFase($hasil);
            $hasil['penjelasan'] = $this->penjelasan($hasil);
        }

        return $hasil;
    }

    /**
     * Menyimpan evaluasi. Hanya dipanggil saat sampling dicatat atau diubah,
     * dan saat hari virtual berganti; membuka halaman tidak menyimpan apa pun.
     *
     * @return array<string, mixed>|null status terbaru, null bila belum ada sampling
     */
    public function simpan(Kolam $kolam, ?Carbon $waktu = null): ?array
    {
        $waktu ??= $kolam->waktuVirtual();
        $status = $this->status->evaluasi($kolam, $waktu);

        if ($status['bobot_g'] === null) {
            return null;
        }

        try {
            $hasil = $this->untukKolam($kolam, null, $waktu);
        } catch (Throwable $e) {
            // Harga yang belum tersedia tidak boleh menggagalkan pencatatan timbang.
            report($e);
            $hasil = [];
        }

        $ekonomi = ($hasil['status'] ?? null) === 'ok' ? $hasil : [];
        $hari = isset($ekonomi['hari_ke_target'])
            ? max(0.0, round($ekonomi['hari_ke_target'] - $status['umur_sampling_hari'], 1))
            : null;

        RekomendasiPanen::query()->updateOrCreate(
            ['kolam_id' => $kolam->id, 'siklus_id' => $status['siklus_id'], 'tanggal_evaluasi' => $waktu],
            [
                'bobot_rata_g' => round($status['bobot_g'], 3),
                'skor_bobot' => $status['skor_bobot'],
                'skor_air' => $status['skor_air'],
                'skor_kesiapan' => $status['skor_kesiapan'],
                'estimasi_hari_ke_target' => $hari,
                'status' => $status['status'],
                'alasan' => $status['alasan'],
            ] + array_map(fn (string $k) => $ekonomi[$k] ?? null, array_combine(self::KOLOM_EKONOMI, self::KOLOM_EKONOMI)),
        );

        return $status + ['estimasi_hari_ke_target' => $hari];
    }

    /**
     * Alasan menahan perkiraan dan keputusan ekonomi, atau null bila boleh.
     *
     * @param  array<string, mixed>  $status
     * @param  array<string, mixed>  $masukan
     * @return array<string, mixed>|null
     */
    private function alasanDitahan(array $status, array $masukan, bool $historis): ?array
    {
        $nilai = $masukan['nilai'];
        $tercapai = $nilai['bobot_sekarang_g'] >= $nilai['target_bobot_g'];
        $minimal = (int) config('sandbox.rekomendasi.minimal_sampling_estimasi');
        $jumlah = $masukan['meta']['jumlah_sampling'];

        if (! $historis && in_array($status['status'], [StatusPanenService::PERLU_EVALUASI, StatusPanenService::BELUM_LENGKAP], true)) {
            return ['status' => 'ditahan', 'alasan' => $status['alasan'].' '.$status['tindakan']];
        }

        // Tanpa catatan pakan biaya dianggap nol, sehingga harga impas jatuh ke
        // angka yang menyesatkan.
        if (! $tercapai && $nilai['pakan_interval_g'] <= 0 && $nilai['umur_hari'] > 3) {
            return [
                'status' => 'tidak_dapat_diestimasi',
                'alasan' => 'Catatan pakan sejak timbangan sebelumnya belum ada, sehingga biaya pakan dan perkiraan '
                    .'pertumbuhan tidak bisa dihitung. Lengkapi data pakan, lalu muat ulang.',
            ];
        }

        if (! $tercapai && $jumlah < $minimal) {
            return [
                'status' => 'ditahan',
                'alasan' => "Perkiraan hari panen butuh minimal {$minimal} kali timbang pada siklus ini; baru ada {$jumlah} kali timbang.",
            ];
        }

        if (! $historis && $tercapai && $status['status'] !== StatusPanenService::SIAP_PANEN) {
            return ['status' => 'ditahan', 'alasan' => $status['alasan'].' '.$status['tindakan']];
        }

        return null;
    }

    /**
     * Menandai fase awal: kenaikan bobot masih sangat besar sehingga margin
     * harga impas bisa di atas 50%. Angkanya benar secara aritmetika, tetapi
     * belum berguna sebagai saran jual.
     *
     * @param  array<string, mixed>  $hasil
     * @return array<string, mixed>
     */
    private function tandaiFase(array $hasil): array
    {
        $margin = (float) $hasil['margin_break_even_persen'];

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
                    .'Harga ini harga eceran; harga di tingkat pembudidaya biasanya berbeda.',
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
        $siklus = $this->konteksSiklus($kolam, $tanggalSampling);
        $sampling = $siklus === null ? null : $this->sampling($kolam->id, $siklus['id'], $tanggalSampling);

        if ($sampling === null) {
            return $this->tidakTersedia(
                'Belum ada sampling pertumbuhan. Rekomendasi panen memerlukan minimal satu data sampling.'
            );
        }

        $tanggalSampling = Carbon::parse($sampling->tanggal)->startOfDay();
        $sebelumnya = $this->samplingSebelum($kolam->id, $siklus['id'], $tanggalSampling);
        $tanggalMulai = $siklus['tanggal_mulai'];

        // Konvensi data latih: umur hari pertama = 1, bukan 0.
        $umurHari = max(1, $tanggalMulai->diffInDays($tanggalSampling) + 1);
        $intervalHari = $sebelumnya === null
            ? null
            : max(1, Carbon::parse($sebelumnya->tanggal)->startOfDay()->diffInDays($tanggalSampling));

        $pakanInterval = $this->pakanInterval(
            $kolam->id,
            $siklus['id'],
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
            'jumlah_ikan_ditebar' => $kematian['tebar'],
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
                'jumlah_sampling' => $this->hitungSampling($kolam->id, $siklus['id'], $tanggalSampling),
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

    private function kueriSampling(int $kolamId, ?int $siklusId): Builder
    {
        return DB::table('sampling_pertumbuhans')->where('kolam_id', $kolamId)->where('siklus_id', $siklusId);
    }

    private function sampling(int $kolamId, ?int $siklusId, ?string $tanggal): ?object
    {
        return $this->kueriSampling($kolamId, $siklusId)
            ->when($tanggal !== null, fn ($q) => $q->whereDate('tanggal', $tanggal))
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->first();
    }

    private function samplingSebelum(int $kolamId, ?int $siklusId, Carbon $tanggal): ?object
    {
        return $this->kueriSampling($kolamId, $siklusId)
            ->whereDate('tanggal', '<', $tanggal->toDateString())
            ->orderByDesc('tanggal')
            ->first();
    }

    private function hitungSampling(int $kolamId, ?int $siklusId, Carbon $sampai): int
    {
        return $this->kueriSampling($kolamId, $siklusId)->whereDate('tanggal', '<=', $sampai->toDateString())->count();
    }

    /**
     * Siklus yang dinilai: siklus berjalan, atau siklus pemilik sampling bila
     * tanggal historis diminta.
     *
     * @return array{id: int|null, urutan: int, jumlah_tebar: int, target_bobot_g: float, jumlah_mati: int, tanggal_mulai: Carbon, berjalan: bool}|null
     */
    private function konteksSiklus(Kolam $kolam, ?string $tanggal): ?array
    {
        $siklus = $berjalan = $kolam->siklusBerjalan();

        if ($tanggal !== null) {
            $pemilik = DB::table('sampling_pertumbuhans')
                ->where('kolam_id', $kolam->id)
                ->whereDate('tanggal', $tanggal)
                ->whereNotNull('siklus_id')
                ->orderByDesc('siklus_id')
                ->value('siklus_id');
            $siklus = $pemilik === null ? $berjalan : SiklusKolam::query()->find($pemilik);
        }

        $mulai = $siklus->tanggal_mulai ?? $kolam->waktu_mulai_sandbox;

        if ($mulai === null) {
            return null;
        }

        return [
            'id' => $siklus?->id,
            'urutan' => (int) ($siklus->urutan ?? 1),
            'jumlah_tebar' => (int) ($siklus->jumlah_tebar ?? $kolam->jumlah_ikan_awal),
            'target_bobot_g' => (float) ($siklus->target_bobot_g ?? $kolam->bobot_target_panen_g),
            // Total kematian akhir siklus hanya berlaku untuk sampling terakhir.
            'jumlah_mati' => $tanggal === null ? (int) ($siklus->jumlah_mati ?? 0) : 0,
            'tanggal_mulai' => Carbon::parse($mulai)->startOfDay(),
            'berjalan' => $siklus === null || ($siklus->id === $berjalan?->id && $siklus->status === 'aktif'),
        ];
    }

    /**
     * Jumlah tebar dan ikan mati pada interval serta secara kumulatif.
     *
     * Tabel `ikans` hanya memuat populasi siklus berjalan, jadi siklus lama dan
     * kolam tanpa catatan per ekor memakai isian saat timbang.
     *
     * @param  array<string, mixed>  $siklus
     * @return array{tebar: int, interval: int, kumulatif: int}
     */
    private function kematian(
        int $kolamId,
        Carbon $batasBawah,
        Carbon $batasAtas,
        array $siklus,
        object $sampling,
    ): array {
        $mati = "CASE WHEN status = 'mati' AND tanggal_mati IS NOT NULL AND DATE(tanggal_mati) <= ?";
        $ikan = $siklus['berjalan'] ? DB::table('ikans')
            ->where('kolam_id', $kolamId)
            ->selectRaw("COUNT(*) AS tebar, SUM({$mati} THEN 1 ELSE 0 END) AS kumulatif, SUM({$mati} AND DATE(tanggal_mati) > ? THEN 1 ELSE 0 END) AS mati_interval", [
                $batasAtas->toDateString(), $batasAtas->toDateString(), $batasBawah->toDateString(),
            ])
            ->first() : null;

        if ($ikan === null || (int) $ikan->tebar === 0) {
            return [
                'tebar' => $siklus['jumlah_tebar'],
                'interval' => (int) ($sampling->jumlah_mati ?? 0),
                'kumulatif' => max($siklus['jumlah_mati'], (int) $this->kueriSampling($kolamId, $siklus['id'])
                    ->whereDate('tanggal', '<=', $batasAtas->toDateString())
                    ->sum('jumlah_mati')),
            ];
        }

        return [
            'tebar' => (int) $ikan->tebar,
            'interval' => (int) $ikan->mati_interval,
            'kumulatif' => (int) $ikan->kumulatif,
        ];
    }

    /**
     * Total pakan siklus ini dari batas bawah sampai tanggal sampling.
     *
     * Sampling pertama memakai awal siklus sebagai batas bawah, karena itulah
     * yang dipakai saat model dilatih.
     */
    private function pakanInterval(int $kolamId, ?int $siklusId, Carbon $mulai, Carbon $tanggalSampling): float
    {
        return (float) DB::table('log_pakans')
            ->where('kolam_id', $kolamId)
            ->where('siklus_id', $siklusId)
            ->where('waktu', '>=', $mulai->toDateString())
            ->where('waktu', '<', $tanggalSampling->copy()->addDay()->toDateString())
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
