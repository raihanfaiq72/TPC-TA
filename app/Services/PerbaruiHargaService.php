<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Menjaga tabel `harga_pasars` tetap terisi dan mutakhir.
 *
 * Dua jalur:
 *   - `imporBerkas()` untuk mengisi awal dari CSV hasil pemodelan
 *   - `perbarui()` untuk mengambil harga baru dari sumber daring
 *
 * Keduanya idempoten: baris dengan tanggal yang sama diperbarui, bukan
 * diduplikasi, sehingga aman dijalankan berulang.
 */
class PerbaruiHargaService
{
    /**
     * @param  array{komoditas: string, level_harga: string, wilayah: string, satuan: string, sumber: string}  $meta
     */
    public function __construct(
        private readonly SumberHargaService $sumber,
        private readonly ?string $berkasCsv,
        private readonly int $jendelaAmbilHari,
        private readonly array $meta,
    ) {}

    /**
     * Mengisi tabel dari CSV bila masih kosong atau belum lengkap.
     *
     * @return array{diperiksa: int, ditambah: int, diperbarui: int, total: int}
     */
    public function imporBerkas(): array
    {
        $baris = $this->bacaBerkas();

        return $this->simpan($baris, Carbon::now(), 'impor');
    }

    /**
     * Mengambil harga baru dari sumber daring, lalu menyimpannya.
     *
     * Jendela pengambilan sengaja tumpang tindih beberapa hari ke belakang
     * agar koreksi data dari sumber ikut tertangkap.
     *
     * @return array{dari: string, sampai: string, diperiksa: int, ditambah: int, diperbarui: int, total: int}
     */
    public function perbarui(): array
    {
        if ($this->kosong()) {
            $this->imporBerkas();
        }

        $sampai = Carbon::today();
        $terakhir = $this->tanggalTerakhir();
        $mulai = $terakhir === null
            ? $sampai->copy()->subDays($this->jendelaAmbilHari)
            : Carbon::parse($terakhir)->subDays(3);

        // Minimal ambil beberapa hari terakhir agar koreksi sumber ikut masuk.
        $batasBawah = $sampai->copy()->subDays($this->jendelaAmbilHari);
        if ($mulai->lessThan($batasBawah)) {
            $mulai = $batasBawah;
        }

        $baris = $this->sumber->ambil($mulai, $sampai);
        $hasil = $this->simpan($baris, Carbon::now(), 'sumber');

        return [
            'dari' => $mulai->toDateString(),
            'sampai' => $sampai->toDateString(),
            ...$hasil,
        ];
    }

    public function kosong(): bool
    {
        return DB::table('harga_pasars')->count() === 0;
    }

    public function tanggalTerakhir(): ?string
    {
        $nilai = DB::table('harga_pasars')->max('tanggal');

        return $nilai === null ? null : substr((string) $nilai, 0, 10);
    }

    /**
     * @param  list<array{tanggal: string, harga_rp: float}>  $baris
     * @return array{diperiksa: int, ditambah: int, diperbarui: int, total: int}
     */
    private function simpan(array $baris, Carbon $diambilPada, string $asal): array
    {
        if ($baris === []) {
            return ['diperiksa' => 0, 'ditambah' => 0, 'diperbarui' => 0, 'total' => $this->hitungTotal()];
        }

        $tanggal = array_map(static fn (array $item): string => $item['tanggal'], $baris);

        $sudahAda = DB::table('harga_pasars')
            ->whereIn('tanggal', $tanggal)
            ->pluck('tanggal')
            ->map(static fn ($nilai): string => substr((string) $nilai, 0, 10))
            ->all();
        $sudahAda = array_flip($sudahAda);

        $sekarang = Carbon::now();
        $siap = [];
        foreach ($baris as $item) {
            $siap[] = [
                'tanggal' => $item['tanggal'],
                'harga_rp' => $item['harga_rp'],
                'komoditas' => $this->meta['komoditas'],
                'level_harga' => $this->meta['level_harga'],
                'wilayah' => $this->meta['wilayah'],
                'satuan' => $this->meta['satuan'],
                'sumber' => $this->meta['sumber'],
                'diambil_pada' => $diambilPada->toDateTimeString(),
                'created_at' => $sekarang,
                'updated_at' => $sekarang,
            ];
        }

        DB::table('harga_pasars')->upsert(
            $siap,
            ['tanggal', 'komoditas', 'level_harga', 'wilayah'],
            ['harga_rp', 'diambil_pada', 'updated_at'],
        );

        $ditambah = 0;
        $diperbarui = 0;
        foreach ($baris as $item) {
            if (isset($sudahAda[$item['tanggal']])) {
                $diperbarui++;
            } else {
                $ditambah++;
            }
        }

        unset($asal);

        return [
            'diperiksa' => count($baris),
            'ditambah' => $ditambah,
            'diperbarui' => $diperbarui,
            'total' => $this->hitungTotal(),
        ];
    }

    /**
     * @return list<array{tanggal: string, harga_rp: float}>
     */
    private function bacaBerkas(): array
    {
        if ($this->berkasCsv === null || ! is_readable($this->berkasCsv)) {
            throw new RuntimeException(
                'Berkas CSV harga tidak ditemukan: '.($this->berkasCsv ?? '(null)')
            );
        }

        $handle = fopen($this->berkasCsv, 'rb');
        if ($handle === false) {
            throw new RuntimeException("Berkas CSV tidak dapat dibaca: {$this->berkasCsv}");
        }

        $header = fgetcsv($handle, 0, ',', '"', '\\');
        if ($header === false) {
            fclose($handle);
            throw new RuntimeException("Berkas CSV kosong: {$this->berkasCsv}");
        }

        $kolomTanggal = array_search('tanggal', $header, true);
        $kolomHarga = array_search('harga_rp', $header, true);
        if ($kolomTanggal === false || $kolomHarga === false) {
            fclose($handle);
            throw new RuntimeException('Kolom tanggal atau harga_rp tidak ada pada CSV.');
        }

        $baris = [];
        while (($data = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
            if (! isset($data[$kolomTanggal], $data[$kolomHarga])) {
                continue;
            }
            $baris[] = [
                'tanggal' => substr(trim($data[$kolomTanggal]), 0, 10),
                'harga_rp' => (float) $data[$kolomHarga],
            ];
        }
        fclose($handle);

        return $baris;
    }

    private function hitungTotal(): int
    {
        return DB::table('harga_pasars')->count();
    }
}
