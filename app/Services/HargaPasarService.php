<?php

namespace App\Services;

use RuntimeException;

/**
 * Membaca seri harga pasar harian dari CSV hasil pemodelan.
 *
 * Format kolom: tanggal, harga_rp, komoditas, level_harga, wilayah, satuan, sumber
 * Harga diurutkan naik menurut tanggal; metode yang dipakai hanya butuh
 * N harga terakhir.
 *
 * Bila nanti tersedia tabel harga di basis data, buat implementasi lain dan
 * ubah pengikatan HargaPasarService di AppServiceProvider. Pemanggil tidak
 * perlu diubah.
 */
class HargaPasarService
{
    /** @var array<int, array{tanggal: string, harga_rp: float}>|null */
    private ?array $seri = null;

    public function __construct(private readonly ?string $berkas, private readonly int $jendela = 30) {}

    /**
     * Harga terakhir yang tercatat.
     *
     * @return array{tanggal: string, harga_rp: float}
     */
    public function terakhir(): array
    {
        $seri = $this->seri();

        return end($seri);
    }

    /**
     * N harga harian terakhir, terlama lebih dulu.
     *
     * @return list<float>
     */
    public function nTerakhir(?int $n = null): array
    {
        $n ??= $this->jendela;
        $seri = $this->seri();
        $dipakai = array_slice($seri, -$n);

        return array_map(static fn (array $baris): float => $baris['harga_rp'], $dipakai);
    }

    public function tanggalTerakhir(): string
    {
        return $this->terakhir()['tanggal'];
    }

    /**
     * @return array<int, array{tanggal: string, harga_rp: float}>
     */
    private function seri(): array
    {
        if ($this->seri !== null) {
            return $this->seri;
        }

        if ($this->berkas === null || ! is_readable($this->berkas)) {
            throw new RuntimeException(
                'Berkas harga tidak ditemukan: '.($this->berkas ?? '(null)')
                .'. Atur MODELLING_HARGA_BERKAS atau jalankan '
                .'Docs/Modelling/02_Notebook/Harga/_fetch_harga_lele.py.'
            );
        }

        $handle = fopen($this->berkas, 'rb');
        if ($handle === false) {
            throw new RuntimeException("Berkas harga tidak dapat dibaca: {$this->berkas}");
        }

        $header = fgetcsv($handle, 0, ',', '"', '\\');
        if ($header === false) {
            fclose($handle);
            throw new RuntimeException("Berkas harga kosong: {$this->berkas}");
        }

        $kolomTanggal = array_search('tanggal', $header, true);
        $kolomHarga = array_search('harga_rp', $header, true);
        if ($kolomTanggal === false || $kolomHarga === false) {
            fclose($handle);
            throw new RuntimeException('Kolom tanggal atau harga_rp tidak ada pada berkas harga.');
        }

        $seri = [];
        while (($baris = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
            if (! isset($baris[$kolomTanggal], $baris[$kolomHarga])) {
                continue;
            }
            $seri[] = [
                'tanggal' => substr(trim($baris[$kolomTanggal]), 0, 10),
                'harga_rp' => (float) $baris[$kolomHarga],
            ];
        }
        fclose($handle);

        if ($seri === []) {
            throw new RuntimeException("Tidak ada baris harga pada {$this->berkas}");
        }

        usort($seri, static fn (array $a, array $b): int => strcmp($a['tanggal'], $b['tanggal']));

        return $this->seri = $seri;
    }
}
