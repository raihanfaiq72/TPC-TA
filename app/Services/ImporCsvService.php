<?php

namespace App\Services;

use App\Http\Controllers\Api\KolamController;
use App\Models\JenisPakan;
use App\Models\Kolam;
use App\Models\SiklusKolam;
use Generator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Impor CSV pertumbuhan dan lingkungan (format lele_sandbox_v5_cleaned).
 *
 * Berkas dibaca per baris dan disimpan per potong. Pratinjau menjalankan langkah
 * yang persis sama di dalam transaksi yang dibatalkan, sehingga hitungannya tidak
 * mungkin berbeda dari hasil simpan.
 */
class ImporCsvService
{
    private const KOLOM = [
        'pertumbuhan' => [
            'kolam_id', 'siklus_id', 'tanggal_waktu', 'umur_hari', 'jumlah_ikan_sampel_ekor', 'bobot_rata_rata_sampel_g',
            'panjang_rata_rata_sampel_cm', 'volume_kolam_liter', 'jumlah_ikan_ditebar_ekor', 'bobot_awal_rata_rata_g',
            'pakan_interval_g', 'jumlah_ikan_mati_interval_ekor', 'target_bobot_g',
        ],
        'lingkungan' => [
            'kolam_id', 'siklus_id', 'tanggal_waktu', 'umur_hari', 'posisi_pengamatan', 'suhu_c', 'do_mgl', 'ph_air', 'amonia_mgN_L',
        ],
    ];

    private const SENSOR = ['suhu' => 'suhu_c', 'do' => 'do_mgl', 'ph' => 'ph_air', 'amonia' => 'amonia_mgN_L'];

    /** @var array<string, mixed> */
    private array $hasil = [];

    /** @var array<string, Kolam|null> */
    private array $kolam = [];

    /** @var array<string, SiklusKolam|null> */
    private array $siklus = [];

    /** @var array<int, array<string, object>> perangkat per kolam, kunci zona|parameter */
    private array $perangkat = [];

    /** @var array<int, string> waktu data terbaru per kolam yang mendapat baris baru */
    private array $waktuTerakhir = [];

    public function __construct(private readonly PanenRecommendationService $panen) {}

    /**
     * @return array<string, mixed>
     */
    public function jalankan(string $berkas, bool $simpan): array
    {
        $this->kolam = $this->siklus = $this->perangkat = $this->waktuTerakhir = [];
        $baris = $this->baca($berkas);
        $jenis = $baris->current()['jenis'];
        $baris->next();
        $this->hasil = [
            'jenis' => $jenis, 'total' => 0, 'baru' => 0, 'sama' => 0, 'konflik' => 0, 'galat' => 0,
            'daftar' => [], 'contoh' => [], 'kolam' => [], 'tersimpan' => $simpan,
        ];

        DB::beginTransaction();

        try {
            $potong = [];
            for (; $baris->valid(); $baris->next()) {
                ['nomor' => $nomor, 'isi' => $isi] = $baris->current();
                $this->hasil['total']++;

                if (is_string($isi)) {
                    $this->catat('galat', $nomor, $isi);

                    continue;
                }
                if (count($this->hasil['contoh']) < 5) {
                    $this->hasil['contoh'][] = $isi;
                }
                $galat = $this->periksa($jenis, $isi);
                if ($galat !== null) {
                    $this->catat('galat', $nomor, $galat);

                    continue;
                }

                $potong[$nomor] = $isi;
                if (count($potong) >= (int) config('impor.baris_per_potong')) {
                    $this->proses($jenis, $potong);
                    $potong = [];
                }
            }
            $this->proses($jenis, $potong);

            if ($this->hasil['total'] === 0) {
                throw new InvalidArgumentException('Berkas tidak berisi data. Isi minimal satu baris di bawah judul kolom.');
            }

            $this->rapikan($jenis, $simpan);
            $simpan ? DB::commit() : DB::rollBack();
        } catch (\Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        // Galat dicatat saat membaca, konflik saat potongan diproses.
        usort($this->hasil['daftar'], fn (array $a, array $b): int => $a['baris'] <=> $b['baris']);

        return $this->hasil;
    }

    /**
     * Membaca berkas satu baris setiap kali. Nilai pertama berisi jenis berkas.
     *
     * @return Generator<int, array<string, mixed>>
     */
    private function baca(string $berkas): Generator
    {
        $f = fopen($berkas, 'r');

        try {
            $judul = fgetcsv($f, null, ',', '"', '') ?: [];
            $judul = array_map(fn (?string $k): string => trim((string) $k, " \t\u{FEFF}"), $judul);
            $jenis = in_array('posisi_pengamatan', $judul, true) ? 'lingkungan' : 'pertumbuhan';
            $kurang = array_diff(self::KOLOM[$jenis], $judul);

            if ($kurang !== []) {
                throw new InvalidArgumentException('Kolom '.implode(', ', $kurang).' tidak ditemukan. Pakai pemisah koma dan judul kolom seperti berkas pertumbuhan atau lingkungan contoh.');
            }

            yield ['jenis' => $jenis];

            $nomor = 1;
            while (($sel = fgetcsv($f, null, ',', '"', '')) !== false) {
                $nomor++;
                if ($sel === [null]) {
                    continue;
                }
                yield ['nomor' => $nomor, 'isi' => count($sel) === count($judul)
                    ? array_map(fn (?string $v): string => mb_scrub(trim((string) $v)), array_combine($judul, $sel))
                    : 'Jumlah kolom '.count($sel).', seharusnya '.count($judul).'.'];
            }
        } finally {
            fclose($f);
        }
    }

    /**
     * @param  array<string, string>  $b
     */
    private function periksa(string $jenis, array $b): ?string
    {
        foreach (self::KOLOM[$jenis] as $kolom) {
            if ($b[$kolom] === '') {
                return "Kolom {$kolom} kosong.";
            }
            if (! in_array($kolom, ['kolam_id', 'siklus_id', 'tanggal_waktu', 'posisi_pengamatan'], true) && ! is_numeric($b[$kolom])) {
                return "Kolom {$kolom} harus berupa angka dengan titik desimal, tertulis \"{$this->pendek($b[$kolom])}\".";
            }
        }
        if (! preg_match('/^[A-Za-z0-9_-]{1,10}$/', $b['kolam_id'])) {
            return 'Kolom kolam_id hanya boleh huruf, angka, dan tanda hubung, paling panjang 10.';
        }
        if (! preg_match('/^'.preg_quote($b['kolam_id'], '/').'-S0*([1-9]\d{0,3})$/', $b['siklus_id'])) {
            return "Kolom siklus_id harus seperti {$b['kolam_id']}-S01, tertulis \"{$this->pendek($b['siklus_id'])}\".";
        }
        if (! Carbon::canBeCreatedFromFormat($b['tanggal_waktu'], 'Y-m-d H:i:s')) {
            return "Kolom tanggal_waktu harus seperti 2026-01-09 08:00:00, tertulis \"{$this->pendek($b['tanggal_waktu'])}\".";
        }

        $bulat = ['umur_hari' => [1, 1000]];
        $rentang = [];

        if ($jenis === 'pertumbuhan') {
            $cfg = config('sandbox.sampling');
            $bulat += ['jumlah_ikan_ditebar_ekor' => [1, 20000], 'jumlah_ikan_sampel_ekor' => [1, 20000],
                'jumlah_ikan_mati_interval_ekor' => [0, (float) $b['jumlah_ikan_ditebar_ekor']]];
            $rentang = [
                'bobot_rata_rata_sampel_g' => [(float) $cfg['bobot_min_g'], (float) $cfg['bobot_maks_g']],
                'bobot_awal_rata_rata_g' => [(float) $cfg['bobot_min_g'], (float) $cfg['bobot_maks_g']],
                'target_bobot_g' => [1, (float) $cfg['bobot_maks_g']],
                'panjang_rata_rata_sampel_cm' => [0.1, 200],
                'volume_kolam_liter' => [100, 1_000_000],
                'pakan_interval_g' => [0, 10_000_000],
            ];
        } else {
            if (! in_array(strtoupper($b['posisi_pengamatan']), ['ATAS', 'BAWAH'], true)) {
                return 'Kolom posisi_pengamatan harus ATAS atau BAWAH.';
            }
            // Rentang alat sama dengan sensor di aplikasi (tabel jenis_perangkats).
            $rentang = ['suhu_c' => [0, 50], 'do_mgl' => [0, 20], 'ph_air' => [0, 14], 'amonia_mgN_L' => [0, 10]];
        }

        foreach ($bulat as $kolom => $batas) {
            if ((float) $b[$kolom] !== floor((float) $b[$kolom])) {
                return "Kolom {$kolom} harus bilangan bulat.";
            }
        }
        foreach ($bulat + $rentang as $kolom => [$min, $maks]) {
            if ((float) $b[$kolom] < $min || (float) $b[$kolom] > $maks) {
                return "Kolom {$kolom} harus antara {$this->angka($min)} dan {$this->angka($maks)}, tertulis {$this->angka((float) $b[$kolom])}.";
            }
        }

        return null;
    }

    /**
     * @param  array<int, array<string, string>>  $potong
     */
    private function proses(string $jenis, array $potong): void
    {
        if ($potong !== []) {
            $jenis === 'pertumbuhan' ? $this->pertumbuhan($potong) : $this->lingkungan($potong);
        }
    }

    /**
     * @param  array<int, array<string, string>>  $potong
     */
    private function pertumbuhan(array $potong): void
    {
        $siap = [];
        foreach ($potong as $nomor => $b) {
            $siklus = $this->siklusUntuk($nomor, $b, true);
            if ($siklus !== null) {
                $siap[$nomor] = [$siklus, $b];
            }
        }

        $ids = array_values(array_unique(array_map(fn (array $s): int => $s[0]->id, $siap)));
        $pakan = [];
        foreach (DB::table('log_pakans')->whereIn('siklus_id', $ids)->get(['siklus_id', 'waktu', 'jumlah_g']) as $p) {
            $pakan[$p->siklus_id.'|'.substr($p->waktu, 0, 10)] = (float) $p->jumlah_g;
        }
        $ada = [];
        foreach (DB::table('sampling_pertumbuhans')->whereIn('siklus_id', $ids)->get() as $s) {
            $kunci = $s->siklus_id.'|'.substr($s->tanggal, 0, 10);
            $ada[$kunci] = [(float) $s->bobot_total_sampel_g / $s->jumlah_sampel, (int) $s->jumlah_sampel, (float) $s->panjang_rata_cm, (int) $s->jumlah_mati, $pakan[$kunci] ?? 0.0];
        }

        $sampling = $log = [];
        $jenisPakan = JenisPakan::query()->orderBy('id')->value('id');
        foreach ($siap as $nomor => [$siklus, $b]) {
            $kunci = $siklus->id.'|'.substr($b['tanggal_waktu'], 0, 10);
            $nilai = [(float) $b['bobot_rata_rata_sampel_g'], (int) $b['jumlah_ikan_sampel_ekor'], (float) $b['panjang_rata_rata_sampel_cm'],
                (int) $b['jumlah_ikan_mati_interval_ekor'], (float) $b['pakan_interval_g']];

            if (isset($ada[$kunci])) {
                // Toleransi mengikuti pembulatan kolom basis data.
                $this->bandingkan($nomor, $ada[$kunci], $nilai, ['bobot rata-rata', 'jumlah sampel', 'panjang rata-rata', 'jumlah mati', 'pakan'], [0.0051, 0, 0.0051, 0, 0.0051]);

                continue;
            }

            $ada[$kunci] = $nilai;
            $sampling[] = [
                'kolam_id' => $siklus->kolam_id, 'siklus_id' => $siklus->id, 'tanggal' => substr($b['tanggal_waktu'], 0, 10),
                'jumlah_sampel' => $nilai[1], 'jumlah_mati' => $nilai[3],
                'bobot_total_sampel_g' => round($nilai[0] * $nilai[1], 2), 'panjang_rata_cm' => $nilai[2],
            ];
            if ($nilai[4] > 0) {
                $log[] = [
                    'kolam_id' => $siklus->kolam_id, 'siklus_id' => $siklus->id, 'jenis_pakan_id' => $jenisPakan,
                    'waktu' => $b['tanggal_waktu'], 'jumlah_g' => $nilai[4], 'pemicu' => 'manual',
                ];
            }
            $this->tambah($siklus->kolam_id, $b['tanggal_waktu']);
        }

        DB::table('sampling_pertumbuhans')->insert($sampling);
        DB::table('log_pakans')->insert($log);
    }

    /**
     * @param  array<int, array<string, string>>  $potong
     */
    private function lingkungan(array $potong): void
    {
        $siap = [];
        foreach ($potong as $nomor => $b) {
            $siklus = $this->siklusUntuk($nomor, $b, false);
            if ($siklus !== null) {
                $siap[$nomor] = [$siklus->kolam_id, $b];
            }
        }

        $ada = [];
        $lama = DB::table('pembacaan_sensors')
            ->whereIn('kolam_id', array_unique(array_map(fn (array $s): int => $s[0], $siap)))
            ->whereIn('waktu_ukur', array_values(array_unique(array_map(fn (array $s): string => $s[1]['tanggal_waktu'], $siap))))
            ->get(['perangkat_id', 'waktu_ukur', 'nilai']);
        foreach ($lama as $l) {
            $ada[$l->perangkat_id.'|'.substr($l->waktu_ukur, 0, 19)] = (float) $l->nilai;
        }

        $baru = [];
        foreach ($siap as $nomor => [$kolamId, $b]) {
            $zona = strtolower($b['posisi_pengamatan']);
            $tersimpan = $nilai = $tambahan = [];

            foreach (self::SENSOR as $parameter => $kolom) {
                $alat = $this->perangkatUntuk($kolamId)["{$zona}|{$parameter}"];
                $kunci = $alat->id.'|'.$b['tanggal_waktu'];
                $angka = round((float) $b[$kolom], 3);
                $tersimpan[] = $ada[$kunci] ?? $angka;
                $nilai[] = $angka;

                if (! isset($ada[$kunci])) {
                    $tambahan[$kunci] = [
                        'perangkat_id' => $alat->id, 'kolam_id' => $kolamId, 'zona_id' => $alat->zona_id, 'parameter' => $parameter,
                        'nilai' => $angka, 'satuan' => $alat->satuan, 'waktu_ukur' => $b['tanggal_waktu'],
                        'waktu_diterima' => $b['tanggal_waktu'], 'kualitas_data' => 'normal',
                    ];
                }
            }

            if ($tersimpan !== $nilai || $tambahan === []) {
                $this->bandingkan($nomor, $tersimpan, $nilai, ['suhu', 'oksigen', 'pH', 'amonia'], array_fill(0, 4, 0.0005));

                continue;
            }

            foreach ($tambahan as $kunci => $isi) {
                $ada[$kunci] = $isi['nilai'];
                $baru[] = $isi;
            }
            $this->tambah($kolamId, $b['tanggal_waktu']);
        }

        foreach (array_chunk($baru, 500) as $isi) {
            DB::table('pembacaan_sensors')->insert($isi);
        }
    }

    /**
     * Siklus milik sebuah baris, atau null bila baris itu galat atau konflik.
     *
     * @param  array<string, string>  $b
     */
    private function siklusUntuk(int $nomor, array $b, bool $buat): ?SiklusKolam
    {
        $kode = strtoupper($b['kolam_id']);
        $urutan = (int) substr($b['siklus_id'], strrpos($b['siklus_id'], 'S') + 1);
        $mulai = Carbon::parse($b['tanggal_waktu'])->subDays((int) $b['umur_hari'] - 1);

        if (! array_key_exists($kode, $this->kolam)) {
            $this->kolam[$kode] = Kolam::query()->where('kode', $kode)->first();
        }
        if ($this->kolam[$kode] === null && $buat) {
            $this->kolam[$kode] = $this->kolamBaru($kode, $b, $mulai);
        }

        $kolam = $this->kolam[$kode];
        if ($kolam === null) {
            return $this->catat('galat', $nomor, "Kolam {$kode} belum ada. Unggah berkas pertumbuhan lebih dulu.");
        }
        if ($this->milikSimulasi($kolam)) {
            return $this->catat('galat', $nomor, "Kode {$kode} sudah dipakai kolam simulasi \"{$kolam->nama}\". Ganti kolam_id di berkas.");
        }

        $kunci = $kolam->id.'|'.$urutan;
        if (! array_key_exists($kunci, $this->siklus)) {
            $this->siklus[$kunci] = SiklusKolam::query()->where('kolam_id', $kolam->id)->where('urutan', $urutan)->first();
        }
        if ($this->siklus[$kunci] === null && $buat) {
            $this->siklus[$kunci] = SiklusKolam::query()->create([
                'kolam_id' => $kolam->id, 'urutan' => $urutan, 'jumlah_tebar' => (int) $b['jumlah_ikan_ditebar_ekor'],
                'target_bobot_g' => round((float) $b['target_bobot_g'], 2), 'status' => 'aktif', 'tanggal_mulai' => $mulai,
            ]);
        }

        $siklus = $this->siklus[$kunci];
        if ($siklus === null) {
            return $this->catat('galat', $nomor, "Siklus {$b['siklus_id']} belum ada. Unggah berkas pertumbuhan lebih dulu.");
        }

        $beda = [];
        if (! Carbon::parse($siklus->tanggal_mulai)->isSameDay($mulai)) {
            $beda[] = 'tanggal tebar '.Carbon::parse($siklus->tanggal_mulai)->toDateString().' menjadi '.$mulai->toDateString().' (dihitung dari umur_hari)';
        }
        if ($buat) {
            foreach ([
                ['jumlah tebar', (float) $siklus->jumlah_tebar, (float) $b['jumlah_ikan_ditebar_ekor'], 0.5],
                ['target bobot', (float) $siklus->target_bobot_g, (float) $b['target_bobot_g'], 0.0051],
                ['volume liter', (float) $kolam->volume_air_m3 * 1000, (float) $b['volume_kolam_liter'], 10.1],
            ] as [$nama, $lama, $baru, $toleransi]) {
                if (abs($lama - $baru) > $toleransi) {
                    $beda[] = "{$nama} {$this->angka($lama)} menjadi {$this->angka($baru)}";
                }
            }
        }

        return $beda === [] ? $siklus : $this->catat('konflik', $nomor, 'Berbeda dari data tersimpan: '.implode(', ', $beda).'.');
    }

    /** @var array<int, bool> */
    private array $simulasi = [];

    private function milikSimulasi(Kolam $kolam): bool
    {
        return $this->simulasi[$kolam->id] ??= ! $kolam->hasilUnggahan();
    }

    /**
     * @param  array<string, string>  $b
     */
    private function kolamBaru(string $kode, array $b, Carbon $mulai): Kolam
    {
        $lebar = (float) config('impor.lebar_m');
        $tinggi = (float) config('impor.tinggi_air_m');
        $bobotAwal = (float) $b['bobot_awal_rata_rata_g'];
        // Panjang bibit tidak ada di CSV; diturunkan dari hubungan bobot dan panjang sampel.
        $koefisien = (float) $b['bobot_rata_rata_sampel_g'] / (float) $b['panjang_rata_rata_sampel_cm'] ** 3;

        $kolam = Kolam::query()->create([
            'kode' => $kode, 'nama' => "Kolam {$kode} (unggahan)", 'jenis' => 'terpal',
            'panjang_m' => round((float) $b['volume_kolam_liter'] / 1000 / $lebar / $tinggi, 2), 'lebar_m' => $lebar, 'tinggi_air_m' => $tinggi,
            'jumlah_ikan_awal' => (int) $b['jumlah_ikan_ditebar_ekor'], 'bobot_awal_rata_g' => $bobotAwal, 'bobot_awal_sd_g' => 0,
            'panjang_awal_rata_cm' => round(($bobotAwal / $koefisien) ** (1 / 3), 2), 'koef_a' => round($koefisien, 8),
            'bobot_target_panen_g' => round((float) $b['target_bobot_g'], 2),
            'waktu_mulai_sandbox' => $mulai, 'waktu_sandbox_sekarang' => $b['tanggal_waktu'], 'waktu_sandbox_sinkron' => null,
        ]);
        app(KolamController::class)->pasangPerlengkapan($kolam, $mulai);

        return $kolam->refresh();
    }

    /**
     * @return array<string, object>
     */
    private function perangkatUntuk(int $kolamId): array
    {
        return $this->perangkat[$kolamId] ??= DB::table('perangkats as p')
            ->join('zona_kolams as z', 'z.id', '=', 'p.zona_id')
            ->join('jenis_perangkats as j', 'j.id', '=', 'p.jenis_perangkat_id')
            ->where('p.kolam_id', $kolamId)
            ->get(['p.id', 'p.zona_id', 'z.nama', 'j.parameter', 'j.satuan'])
            ->keyBy(fn (object $p): string => "{$p->nama}|{$p->parameter}")
            ->all();
    }

    /**
     * @param  list<int|float>  $lama
     * @param  list<int|float>  $baru
     * @param  list<string>  $nama
     * @param  list<int|float>  $toleransi
     */
    private function bandingkan(int $nomor, array $lama, array $baru, array $nama, array $toleransi): void
    {
        $beda = [];
        foreach ($nama as $i => $n) {
            if (abs($lama[$i] - $baru[$i]) > $toleransi[$i]) {
                $beda[] = "{$n} {$this->angka($lama[$i])} menjadi {$this->angka($baru[$i])}";
            }
        }

        $beda === []
            ? $this->hasil['sama']++
            : $this->catat('konflik', $nomor, 'Berbeda dari data tersimpan: '.implode(', ', $beda).'.');
    }

    private function tambah(int $kolamId, string $waktu): void
    {
        $this->hasil['baru']++;
        $this->waktuTerakhir[$kolamId] = max($waktu, $this->waktuTerakhir[$kolamId] ?? '');
    }

    /** Selalu mengembalikan null supaya baris yang dicatat langsung dilewati. */
    private function catat(string $jenis, int $nomor, string $pesan): null
    {
        $this->hasil[$jenis]++;
        if (count($this->hasil['daftar']) < (int) config('impor.maks_daftar')) {
            $this->hasil['daftar'][] = ['baris' => $nomor, 'jenis' => $jenis, 'pesan' => $pesan];
        }

        return null;
    }

    /**
     * Menyelaraskan status siklus dan jam kolam setelah baris baru masuk.
     */
    private function rapikan(string $jenis, bool $simpan): void
    {
        foreach ($this->waktuTerakhir as $kolamId => $waktu) {
            $kolam = Kolam::query()->findOrFail($kolamId);
            $this->hasil['kolam'][] = ['id' => $simpan ? $kolamId : null, 'nama' => $kolam->nama];

            if ($jenis === 'pertumbuhan') {
                $this->tutupSiklusLama($kolam);
            }
            if ($waktu > $kolam->waktuVirtual()->toDateTimeString()) {
                $kolam->update(['waktu_sandbox_sekarang' => $waktu]);
            }
            if ($jenis === 'lingkungan') {
                DB::table('perangkats')->where('kolam_id', $kolamId)->whereNotNull('zona_id')
                    ->where(fn ($q) => $q->whereNull('terakhir_baca')->orWhere('terakhir_baca', '<', $waktu))
                    ->update(['terakhir_baca' => $waktu]);
            }
            if ($simpan) {
                $this->panen->simpan($kolam->refresh());
            }
        }
    }

    /** Siklus bernomor terbesar dianggap berjalan, sisanya sudah selesai. */
    private function tutupSiklusLama(Kolam $kolam): void
    {
        $siklus = SiklusKolam::query()->where('kolam_id', $kolam->id)->orderBy('urutan')->get();
        $sampling = DB::table('sampling_pertumbuhans')->where('kolam_id', $kolam->id)->orderBy('tanggal')->get()->groupBy('siklus_id');
        $berjalan = $siklus->pop();

        foreach ($siklus as $s) {
            $baris = $sampling->get($s->id, collect());
            $akhir = $baris->last();
            $mati = (int) $baris->sum('jumlah_mati');
            $bobot = $akhir === null ? 0.0 : (float) $akhir->bobot_rata_g;
            $s->update([
                'status' => 'selesai', 'tanggal_selesai' => $akhir?->tanggal, 'bobot_akhir_g' => round($bobot, 2), 'jumlah_mati' => $mati,
                'biomassa_akhir_g' => round($bobot * max(0, $s->jumlah_tebar - $mati), 2),
            ]);
        }

        $berjalan->update(['status' => 'aktif']);
        $kolam->update([
            'jumlah_ikan_awal' => $berjalan->jumlah_tebar,
            'bobot_target_panen_g' => $berjalan->target_bobot_g,
            'waktu_mulai_sandbox' => $berjalan->tanggal_mulai,
        ]);
    }

    private function angka(float|int $nilai): string
    {
        return rtrim(rtrim(number_format($nilai, 3, ',', '.'), '0'), ',');
    }

    private function pendek(string $teks): string
    {
        return mb_strimwidth($teks, 0, 40, '…');
    }
}
