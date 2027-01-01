<?php

declare(strict_types=1);

namespace App\Support;

/**
 * ModelPanen — implementasi murni PHP dari model pertumbuhan, model harga,
 * dan lapisan keputusan panen.
 *
 * Tidak membutuhkan ekstensi khusus, tidak memanggil Python, dan tidak
 * memakai basis data. Seluruh parameter dibaca dari parameter_model.json yang
 * dihasilkan oleh ekspor_parameter.py.
 *
 * Angka yang dihasilkan identik dengan referensi_python.py (diuji oleh
 * uji_paritas.php).
 *
 * Contoh:
 *   $model = ModelPanen::dariBerkas(__DIR__ . '/parameter_model.json');
 *   $hasil = $model->rekomendasi([...]);
 */
final class ModelPanen
{
    /** @var array<string, mixed> */
    private array $parameter;

    /** @var list<string> */
    private array $fitur;

    /** @var list<float> */
    private array $median;

    /** @var list<float> */
    private array $koefisienLangsung;

    private float $intersepLangsung;
    private float $intervalSampling;
    private \DateTimeImmutable $tanggalTerakhir;
    private float $levelAcuan;

    /** @var array<int, float> */
    private array $indeksMusiman;

    /** @var array<int, array{0: float, 1: float}> */
    private array $kuantil;

    /** @var array<string, array{min: float, max: float}> */
    private array $rentangLatih;

    private int $jendelaMa;
    private float $hargaPakan;
    private int $batasHari;
    private int $horizonMaks;

    /**
     * @param array<string, mixed> $parameter
     */
    public function __construct(array $parameter)
    {
        $this->parameter = $parameter;

        $tumbuh = $parameter['pertumbuhan'];
        $this->fitur = array_values($tumbuh['fitur']);
        $this->median = array_map('floatval', $tumbuh['median_imputasi']);
        $this->koefisienLangsung = array_map('floatval', $tumbuh['koefisien_langsung']);
        $this->intersepLangsung = (float) $tumbuh['intersep_langsung'];
        $this->intervalSampling = (float) $tumbuh['interval_sampling_hari'];

        $this->rentangLatih = [];
        foreach ($tumbuh['rentang_latih'] as $nama => $batas) {
            $this->rentangLatih[$nama] = [
                'min' => (float) $batas['min'],
                'max' => (float) $batas['max'],
            ];
        }

        $harga = $parameter['harga'];
        $this->tanggalTerakhir = new \DateTimeImmutable($harga['tanggal_terakhir_data']);
        $this->levelAcuan = (float) $harga['level_acuan_2026_rp'];
        $this->jendelaMa = (int) $harga['jendela_ma_hari'];

        $this->indeksMusiman = [];
        foreach ($harga['indeks_musiman_harian'] as $hari => $nilai) {
            $this->indeksMusiman[(int) $hari] = (float) $nilai;
        }

        $this->kuantil = [];
        foreach ($harga['kuantil_log_return'] as $horizon => $pasangan) {
            $this->kuantil[(int) $horizon] = [(float) $pasangan[0], (float) $pasangan[1]];
        }

        $keputusan = $parameter['keputusan'];
        $this->hargaPakan = (float) $keputusan['harga_pakan_rp_per_kg'];
        $this->batasHari = (int) $keputusan['batas_hari_target'];
        $this->horizonMaks = (int) $keputusan['horizon_band_maks_hari'];
    }

    public static function dariBerkas(string $lokasi): self
    {
        $isi = file_get_contents($lokasi);
        if ($isi === false) {
            throw new \RuntimeException("Tidak dapat membaca parameter: {$lokasi}");
        }

        return new self(json_decode($isi, true, 512, JSON_THROW_ON_ERROR));
    }

    /** @return array<string, mixed> */
    public function parameter(): array
    {
        return $this->parameter;
    }

    // ------------------------------------------------------------- pertumbuhan

    /**
     * Menyiapkan nilai fitur: mengisi yang kosong dan menahan ke rentang latih.
     *
     * Model linear hanya sahih di dalam rentang data latih. Nilai di luar
     * rentang dipotong ke batas, dan namanya dikembalikan agar pemanggil bisa
     * memperingatkan pengguna bahwa hasilnya ekstrapolasi.
     *
     * @param array<string, float|int|null> $fitur
     * @return array{0: list<float>, 1: list<string>}
     */
    private function siapkanFitur(array $fitur): array
    {
        if (!isset($fitur['hari_ke_sampling_sebelumnya'])) {
            $fitur['hari_ke_sampling_sebelumnya'] = $this->intervalSampling;
        }

        $nilai = [];
        $diLuar = [];
        foreach ($this->fitur as $i => $nama) {
            $v = $fitur[$nama] ?? null;
            if ($v === null) {
                $v = $this->median[$i];
            }
            $v = (float) $v;
            $batas = $this->rentangLatih[$nama];
            if ($v < $batas['min'] || $v > $batas['max']) {
                $diLuar[] = $nama;
                $v = min(max($v, $batas['min']), $batas['max']);
            }
            $nilai[] = $v;
        }

        return [$nilai, $diLuar];
    }

    /**
     * Prediksi bobot rata-rata sampel pada sampling berikutnya (gram).
     *
     * Rumus: W = intersep + Σ (koefisien[i] × fitur[i])
     * Nilai kosong diisi median latih; fitur di luar rentang latih dipotong.
     *
     * @param array<string, float|int|null> $fitur
     */
    public function prediksiBobot(array $fitur): float
    {
        [$nilai] = $this->siapkanFitur($fitur);

        $hasil = $this->intersepLangsung;
        foreach ($nilai as $i => $v) {
            $hasil += $this->koefisienLangsung[$i] * $v;
        }

        return $hasil;
    }

    /**
     * Nama fitur yang nilainya berada di luar rentang pelatihan.
     *
     * @param array<string, float|int|null> $fitur
     * @return list<string>
     */
    public function fiturDiLuarRentang(array $fitur): array
    {
        return $this->siapkanFitur($fitur)[1];
    }

    /**
     * Perkiraan hari sampai bobot menyentuh target.
     *
     * Horizon laju selalu interval sampling baku (7 hari): model memprediksi
     * sampling *berikutnya*, jadi jeda ke sampling sebelumnya tidak dipakai.
     *
     * @param array<string, float|int|null> $fitur
     * @return array<string, mixed>|null null bila model memperkirakan bobot tidak bertambah
     */
    public function estimasiHariKeTarget(
        float $bobotSekarangG,
        float $targetG,
        array $fitur
    ): ?array {
        if ($bobotSekarangG <= 0) {
            return null;
        }
        if ($targetG <= $bobotSekarangG) {
            return [
                'hari_ke_target' => 0.0,
                'sgr_harian' => null,
                'bobot_berikutnya_g' => $bobotSekarangG,
                'sgr_dari' => 'sudah_mencapai_target',
                'terpotong_batas' => false,
            ];
        }

        $bobotBerikutnya = $this->prediksiBobot($fitur);
        if ($bobotBerikutnya <= $bobotSekarangG) {
            return null;
        }

        $sgr = log($bobotBerikutnya / $bobotSekarangG) / $this->intervalSampling;
        $hari = log($targetG / $bobotSekarangG) / $sgr;

        return [
            'hari_ke_target' => min($hari, (float) $this->batasHari),
            'sgr_harian' => $sgr,
            'bobot_berikutnya_g' => $bobotBerikutnya,
            'sgr_dari' => 'model',
            'terpotong_batas' => $hari > $this->batasHari,
        ];
    }

    /**
     * Pakan dan kematian interval relatif terhadap populasi, seperti data latih.
     *
     * Total per kolam hanya benar untuk kolam seukuran data latih, jadi fitur
     * model selalu dinyatakan per ekor hidup.
     *
     * @return array{pakan_per_ekor_g: float|null, kematian_interval_persen: float|null}
     */
    public static function fiturPopulasi(?float $pakanIntervalG, ?float $matiInterval, float $hidup): array
    {
        $awal = $hidup + ($matiInterval ?? 0.0);

        return [
            'pakan_per_ekor_g' => $pakanIntervalG === null || $hidup <= 0
                ? null : $pakanIntervalG / $hidup,
            'kematian_interval_persen' => $matiInterval === null || $awal <= 0
                ? null : $matiInterval / $awal * 100,
        ];
    }

    public function bobotPadaHari(float $bobotSekarangG, float $sgrHarian, float $hari): float
    {
        return $bobotSekarangG * exp($sgrHarian * $hari);
    }

    // ------------------------------------------------------------------- harga

    /** @param list<float|int> $hargaHarian */
    public function rataBergerak(array $hargaHarian, ?int $jendela = null): float
    {
        if ($hargaHarian === []) {
            throw new \InvalidArgumentException('Riwayat harga kosong');
        }
        $jendela ??= $this->jendelaMa;
        $dipakai = array_slice(array_values($hargaHarian), -$jendela);

        return array_sum($dipakai) / count($dipakai);
    }

    /**
     * Prakiraan harga pada tanggal acuan + horizon.
     *
     * Tiga kemungkinan:
     *   1. Target masih di dalam data → rata-rata bergerak + rentang 90%.
     *   2. Target sudah lewat data, tetapi jaraknya masih di dalam horizon yang
     *      kalibrasi kuantilnya tersedia (≤ 45 hari) → prakiraan maju dengan
     *      rata-rata bergerak + rentang 90%. Inilah jalur yang dipakai untuk
     *      harga besok/lusa setelah data diperbarui harian.
     *   3. Target terlalu jauh melewati data → skenario pola musiman, tanpa
     *      rentang, karena tidak ada dasar untuk menyempitkan ketidakpastian.
     *
     * @param list<float|int> $hargaHarian
     * @param \DateTimeInterface|string $tanggalAcuan
     * @param string|null $tanggalDataTerakhir tanggal data harga nyata terakhir; bila null
     *        dipakai nilai dari parameter model (untuk pengujian dan kompatibilitas)
     * @return array<string, mixed>
     */
    public function prakiraanHarga(
        array $hargaHarian,
        $tanggalAcuan,
        int $horizonHari,
        ?string $tanggalDataTerakhir = null
    ): array {
        $acuan = self::keTanggal($tanggalAcuan);
        $target = $acuan->modify('+' . (int) floor($horizonHari) . ' days');

        $batasData = $tanggalDataTerakhir === null
            ? $this->tanggalTerakhir
            : self::keTanggal($tanggalDataTerakhir);

        // Jarak dihitung dari data harga terakhir, bukan dari tanggal acuan.
        // Tanggal acuan bisa berasal dari kalender sandbox yang berjalan lebih
        // cepat, sehingga jarak sebenarnya ke data nyata bisa jauh lebih besar.
        $jarakDariData = (int) $batasData->diff($target)->format('%r%a');

        if ($jarakDariData > $this->horizonMaks) {
            $hariKe = (int) $target->format('z') + 1;
            $indeks = $this->indeksMusiman[$hariKe] ?? 1.0;

            return [
                'tanggal' => $target->format('Y-m-d'),
                'harga_rp' => $this->levelAcuan * $indeks,
                'sumber' => 'skenario_pola_musiman',
                'batas_bawah_rp' => null,
                'batas_atas_rp' => null,
                'kepastian' => 'skenario',
                'jarak_dari_data_hari' => $jarakDariData,
            ];
        }

        $titik = $this->rataBergerak($hargaHarian);
        // Lebar rentang mengikuti jarak nyata ke data, bukan horizon sandbox.
        $h = min(max($jarakDariData, 1), $this->horizonMaks);
        [$bawah, $atas] = $this->kuantil[$h];

        return [
            'tanggal' => $target->format('Y-m-d'),
            'harga_rp' => $titik,
            'sumber' => 'prakiraan',
            'batas_bawah_rp' => $titik * exp($bawah),
            'batas_atas_rp' => $titik * exp($atas),
            'kepastian' => 'rentang_90',
            'jarak_dari_data_hari' => $jarakDariData,
        ];
    }

    // --------------------------------------------------------------- keputusan

    /**
     * Rekomendasi panen untuk satu kolam pada satu waktu evaluasi.
     *
     * Kunci masukan:
     *   tanggal_evaluasi, bobot_sekarang_g, target_bobot_g, umur_hari,
     *   pakan_interval_g, jumlah_ikan_mati_interval_ekor,
     *   hari_ke_sampling_sebelumnya (opsional), interval_hari (opsional),
     *   jumlah_ikan_ditebar, jumlah_ikan_mati_kumulatif,
     *   harga_sekarang_rp, harga_harian_terakhir
     *
     * @param array<string, mixed> $masukan
     * @return array<string, mixed>
     */
    public function rekomendasi(array $masukan): array
    {
        $bobot = (float) $masukan['bobot_sekarang_g'];
        $targetG = (float) $masukan['target_bobot_g'];
        $tanggal = self::keTanggal($masukan['tanggal_evaluasi']);
        $ditebar = (float) $masukan['jumlah_ikan_ditebar'];
        $matiKumulatif = (float) ($masukan['jumlah_ikan_mati_kumulatif'] ?? 0);
        $hidup = max($ditebar - $matiKumulatif, 0.0);
        $hargaSekarang = (float) $masukan['harga_sekarang_rp'];
        $interval = (float) ($masukan['interval_hari'] ?? $this->intervalSampling);

        $fitur = [
            'bobot_rata_rata_sampel_g' => $bobot,
            'umur_hari' => $masukan['umur_hari'] ?? null,
            'hari_ke_sampling_sebelumnya' => $masukan['hari_ke_sampling_sebelumnya'] ?? null,
        ] + self::fiturPopulasi(
            isset($masukan['pakan_interval_g']) ? (float) $masukan['pakan_interval_g'] : null,
            isset($masukan['jumlah_ikan_mati_interval_ekor'])
                ? (float) $masukan['jumlah_ikan_mati_interval_ekor'] : null,
            $hidup,
        );
        $estimasi = $this->estimasiHariKeTarget($bobot, $targetG, $fitur);

        $biomassSekarang = $bobot * $hidup / 1000.0;
        $nilaiSekarang = $biomassSekarang * $hargaSekarang;

        if ($estimasi === null) {
            return [
                'status' => 'tidak_dapat_diestimasi',
                'alasan' => 'Model pertumbuhan memperkirakan bobot tidak bertambah; '
                    . 'periksa pakan dan kondisi air.',
                'nilai_sekarang_rp' => self::bulat($nilaiSekarang, 2),
                'biomass_sekarang_kg' => self::bulat($biomassSekarang, 4),
            ];
        }

        $hari = $estimasi['hari_ke_target'];
        $tanggalTarget = $tanggal->modify('+' . (int) floor($hari) . ' days');
        // Bila bobot sudah melewati target, patokan memakai bobot sebenarnya.
        $bobotPatokan = max($bobot, $targetG);
        $biomassTarget = $bobotPatokan * $hidup / 1000.0;

        $prakiraan = $this->prakiraanHarga(
            $masukan['harga_harian_terakhir'],
            $tanggal,
            (int) floor($hari),
            isset($masukan['tanggal_data_terakhir']) ? (string) $masukan['tanggal_data_terakhir'] : null,
        );
        $hargaTarget = $prakiraan['harga_rp'];

        $pakanPerHari = (float) ($masukan['pakan_interval_g'] ?? 0) / $interval;
        $biayaPakan = $pakanPerHari * $hari / 1000.0 * $this->hargaPakan;

        $nilaiTargetKotor = $biomassTarget * $hargaTarget;
        $nilaiTargetBersih = $nilaiTargetKotor - $biayaPakan;
        $breakEven = $biomassTarget > 0 ? ($nilaiSekarang + $biayaPakan) / $biomassTarget : 0.0;
        $margin = $hargaSekarang > 0 ? (1 - $breakEven / $hargaSekarang) * 100 : 0.0;

        if ($hari <= 0) {
            $keputusan = 'panen_sekarang';
            $kepastian = 'pasti';
            $alasan = 'Bobot sudah mencapai target.';
        } elseif ($prakiraan['batas_bawah_rp'] !== null) {
            if ($prakiraan['batas_bawah_rp'] > $breakEven) {
                $keputusan = 'menunggu';
                $kepastian = 'pasti';
                $alasan = sprintf(
                    'Bahkan batas bawah prakiraan (Rp%s/kg) masih di atas harga break-even Rp%s/kg.',
                    self::rupiah($prakiraan['batas_bawah_rp']),
                    self::rupiah($breakEven)
                );
            } elseif ($prakiraan['batas_atas_rp'] < $breakEven) {
                $keputusan = 'panen_sekarang';
                $kepastian = 'pasti';
                $alasan = sprintf(
                    'Bahkan batas atas prakiraan (Rp%s/kg) di bawah harga break-even Rp%s/kg.',
                    self::rupiah($prakiraan['batas_atas_rp']),
                    self::rupiah($breakEven)
                );
            } else {
                $keputusan = 'tidak_pasti';
                $kepastian = 'rentang';
                $alasan = sprintf(
                    'Harga break-even Rp%s/kg berada di dalam rentang prakiraan Rp%s–Rp%s/kg.',
                    self::rupiah($breakEven),
                    self::rupiah($prakiraan['batas_bawah_rp']),
                    self::rupiah($prakiraan['batas_atas_rp'])
                );
            }
        } else {
            $keputusan = $hargaTarget > $breakEven ? 'menunggu' : 'panen_sekarang';
            $kepastian = 'skenario';
            $alasan = 'Belum ada harga pasar nyata untuk tanggal target pada kalender sandbox. '
                . 'Angka menunggu memakai pola musiman 2024–2026, bukan prakiraan.';
        }

        return [
            'status' => 'ok',
            'hari_ke_target' => self::bulat($hari, 2),
            'hari_terpotong_batas' => $estimasi['terpotong_batas'],
            'tanggal_target' => $tanggalTarget->format('Y-m-d'),
            'sgr_harian' => $estimasi['sgr_harian'] === null
                ? null : self::bulat($estimasi['sgr_harian'], 6),
            'bobot_berikutnya_g' => self::bulat($estimasi['bobot_berikutnya_g'], 4),
            'bobot_target_g' => $targetG,
            'ikan_hidup_ekor' => $hidup,
            'biomass_sekarang_kg' => self::bulat($biomassSekarang, 4),
            'biomass_target_kg' => self::bulat($biomassTarget, 4),
            'harga_sekarang_rp' => self::bulat($hargaSekarang, 2),
            'harga_target_rp' => self::bulat($hargaTarget, 2),
            'sumber_harga_target' => $prakiraan['sumber'],
            'harga_target_bawah_rp' => $prakiraan['batas_bawah_rp'] === null
                ? null : self::bulat($prakiraan['batas_bawah_rp'], 2),
            'harga_target_atas_rp' => $prakiraan['batas_atas_rp'] === null
                ? null : self::bulat($prakiraan['batas_atas_rp'], 2),
            'nilai_sekarang_rp' => self::bulat($nilaiSekarang, 2),
            'nilai_target_kotor_rp' => self::bulat($nilaiTargetKotor, 2),
            'biaya_pakan_rp' => self::bulat($biayaPakan, 2),
            'nilai_target_bersih_rp' => self::bulat($nilaiTargetBersih, 2),
            'harga_break_even_rp' => self::bulat($breakEven, 2),
            'margin_break_even_persen' => self::bulat($margin, 2),
            'keputusan' => $keputusan,
            'kepastian' => $kepastian,
            'fitur_di_luar_rentang' => $this->fiturDiLuarRentang($fitur),
            'alasan' => $alasan,
        ];
    }

    // ------------------------------------------------------------------ bantuan

    public static function keTanggal($nilai): \DateTimeImmutable
    {
        if ($nilai instanceof \DateTimeImmutable) {
            return $nilai->setTime(0, 0);
        }
        if ($nilai instanceof \DateTimeInterface) {
            return \DateTimeImmutable::createFromInterface($nilai)->setTime(0, 0);
        }

        return new \DateTimeImmutable(substr((string) $nilai, 0, 10));
    }

    public static function bulat(float $nilai, int $digit = 2): float
    {
        return round($nilai, $digit);
    }

    private static function rupiah(float $nilai): string
    {
        return number_format($nilai, 0, ',', '.');
    }
}
