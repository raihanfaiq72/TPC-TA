<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Sumber harga untuk model dan antarmuka.
 *
 * Urutan pembacaan:
 *   1. Tabel `harga_pasars` (data yang diperbarui harian lewat `harga:perbarui`)
 *   2. Berkas CSV hasil pemodelan (cadangan, agar aplikasi tetap jalan sebelum
 *      impor pertama)
 *
 * Metode yang dipakai model hanya membutuhkan N harga terakhir, sehingga
 * penambahan data baru otomatis menggeser jendela rata-rata tanpa perlu
 * melatih ulang apa pun.
 */
class HargaPasarService
{
    /** @var array<int, array{tanggal: string, harga_rp: float, diambil_pada: string|null}>|null */
    private ?array $seri = null;

    public function __construct(
        private readonly ?string $berkas,
        private readonly int $jendela = 30,
        private readonly int $segarMaksHari = 3,
    ) {}

    /**
     * Harga terakhir yang tercatat.
     *
     * @return array{tanggal: string, harga_rp: float, diambil_pada: string|null}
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
        $dipakai = array_slice($this->seri(), -$n);

        return array_map(static fn (array $baris): float => $baris['harga_rp'], $dipakai);
    }

    /**
     * Harga terakhir pada atau sebelum tanggal tertentu.
     *
     * Dipakai saat mengevaluasi tanggal sandbox: harga setelah tanggal itu
     * tidak boleh ikut, karena belum terjadi pada saat tersebut.
     *
     * @return array{tanggal: string, harga_rp: float, diambil_pada: string|null}|null
     */
    public function terakhirSampai(?string $tanggal): ?array
    {
        if ($tanggal === null) {
            return $this->terakhir();
        }

        $batas = substr($tanggal, 0, 10);
        $dipakai = null;

        foreach ($this->seri() as $baris) {
            if ($baris['tanggal'] > $batas) {
                break;
            }
            $dipakai = $baris;
        }

        return $dipakai;
    }

    /**
     * N harga terakhir pada atau sebelum tanggal tertentu.
     *
     * @return list<float>
     */
    public function nTerakhirSampai(?string $tanggal, ?int $n = null): array
    {
        $n ??= $this->jendela;

        if ($tanggal === null) {
            return $this->nTerakhir($n);
        }

        $batas = substr($tanggal, 0, 10);
        $dipakai = [];

        foreach ($this->seri() as $baris) {
            if ($baris['tanggal'] > $batas) {
                break;
            }
            $dipakai[] = $baris['harga_rp'];
        }

        return array_slice($dipakai, -$n);
    }

    /**
     * Harga paling awal yang tersedia.
     *
     * @return array{tanggal: string, harga_rp: float, diambil_pada: string|null}
     */
    public function pertama(): array
    {
        $seri = $this->seri();

        return $seri[0];
    }

    public function tanggalTerakhir(): string
    {
        return $this->terakhir()['tanggal'];
    }

    /**
     * Membuang cache dalam memori.
     *
     * Dipanggil setelah data harga diperbarui, karena service ini singleton dan
     * menyimpan seri di properti.
     */
    public function segarkanCache(): void
    {
        $this->seri = null;
    }

    public function jumlahHari(): int
    {
        return count($this->seri());
    }

    /**
     * Kapan baris terakhir diambil dari sumber luar. Null bila masih dari CSV.
     */
    public function diperbaruiPada(): ?Carbon
    {
        $terakhir = $this->terakhir();

        return $terakhir['diambil_pada'] === null
            ? null
            : Carbon::parse($terakhir['diambil_pada']);
    }

    /**
     * Umur data terakhir dalam hari dihitung dari hari ini.
     */
    public function umurHari(): int
    {
        return (int) Carbon::parse($this->tanggalTerakhir())->startOfDay()
            ->diffInDays(Carbon::today(), false);
    }

    /**
     * Data dianggap segar bila harga terakhir tidak lebih tua dari batas.
     */
    public function segar(): bool
    {
        return $this->umurHari() <= $this->segarMaksHari;
    }

    /**
     * Ringkasan singkat untuk ditampilkan di antarmuka.
     *
     * @return array<string, mixed>
     */
    public function ringkasan(): array
    {
        return [
            'tanggal_terakhir' => $this->tanggalTerakhir(),
            'harga_terakhir_rp' => $this->terakhir()['harga_rp'],
            'jumlah_hari' => $this->jumlahHari(),
            'umur_hari' => $this->umurHari(),
            'segar' => $this->segar(),
            'diperbarui_pada' => $this->diperbaruiPada()?->toDateTimeString(),
            'batas_segar_hari' => $this->segarMaksHari,
        ];
    }

    /**
     * @return array<int, array{tanggal: string, harga_rp: float, diambil_pada: string|null}>
     */
    private function seri(): array
    {
        if ($this->seri !== null) {
            return $this->seri;
        }

        $dariBasisData = $this->dariBasisData();

        return $this->seri = $dariBasisData !== [] ? $dariBasisData : $this->dariBerkas();
    }

    /**
     * @return array<int, array{tanggal: string, harga_rp: float, diambil_pada: string|null}>
     */
    private function dariBasisData(): array
    {
        if (! DB::getSchemaBuilder()->hasTable('harga_pasars')) {
            return [];
        }

        return DB::table('harga_pasars')
            ->orderBy('tanggal')
            ->get(['tanggal', 'harga_rp', 'diambil_pada'])
            ->map(fn (object $baris): array => [
                'tanggal' => substr((string) $baris->tanggal, 0, 10),
                'harga_rp' => (float) $baris->harga_rp,
                'diambil_pada' => $baris->diambil_pada === null ? null : (string) $baris->diambil_pada,
            ])
            ->all();
    }

    /**
     * @return array<int, array{tanggal: string, harga_rp: float, diambil_pada: string|null}>
     */
    private function dariBerkas(): array
    {
        if ($this->berkas === null || ! is_readable($this->berkas)) {
            throw new RuntimeException(
                'Data harga belum tersedia. Jalankan `php artisan harga:perbarui` '
                .'atau periksa MODELLING_HARGA_BERKAS.'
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
                'diambil_pada' => null,
            ];
        }
        fclose($handle);

        if ($seri === []) {
            throw new RuntimeException("Tidak ada baris harga pada {$this->berkas}");
        }

        usort($seri, static fn (array $a, array $b): int => strcmp($a['tanggal'], $b['tanggal']));

        return $seri;
    }
}
