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
    /**
     * Isi CSV cadangan; hanya dimuat bila tabel harga masih kosong.
     *
     * @var list<array{tanggal: string, harga_rp: float, diambil_pada: string|null}>|null
     */
    private ?array $cadangan = null;

    private ?bool $adaDiBasisData = null;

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
        return $this->ambil(null, 1)[0];
    }

    /**
     * N harga harian terakhir, terlama lebih dulu.
     *
     * @return list<float>
     */
    public function nTerakhir(?int $n = null): array
    {
        return $this->nTerakhirSampai(null, $n);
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
        return $this->ambil($tanggal, 1)[0] ?? null;
    }

    /**
     * N harga terakhir pada atau sebelum tanggal tertentu.
     *
     * @return list<float>
     */
    public function nTerakhirSampai(?string $tanggal, ?int $n = null): array
    {
        return array_column($this->ambil($tanggal, $n ?? $this->jendela), 'harga_rp');
    }

    /**
     * Harga paling awal yang tersedia.
     *
     * @return array{tanggal: string, harga_rp: float, diambil_pada: string|null}
     */
    public function pertama(): array
    {
        return $this->ambil(null, 1, 'asc')[0];
    }

    public function tanggalTerakhir(): string
    {
        return $this->terakhir()['tanggal'];
    }

    /**
     * Membuang cache dalam memori.
     *
     * Dipanggil setelah data harga diperbarui, karena service ini singleton dan
     * mengingat apakah tabel harga sudah berisi.
     */
    public function segarkanCache(): void
    {
        $this->cadangan = null;
        $this->adaDiBasisData = null;
    }

    public function jumlahHari(): int
    {
        return $this->adaDiBasisData()
            ? DB::table('harga_pasars')->count()
            : count($this->dariBerkas());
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
     * Paling banyak $n baris harga, terlama lebih dulu. Urutan `desc` berarti
     * diambil dari yang terbaru pada atau sebelum $sampai.
     *
     * @return list<array{tanggal: string, harga_rp: float, diambil_pada: string|null}>
     */
    private function ambil(?string $sampai, int $n, string $urut = 'desc'): array
    {
        $batas = $sampai === null ? null : substr($sampai, 0, 10);

        if (! $this->adaDiBasisData()) {
            $seri = $this->dariBerkas();
            if ($batas !== null) {
                $seri = array_values(array_filter($seri, static fn (array $b): bool => $b['tanggal'] <= $batas));
            }

            return $urut === 'asc' ? array_slice($seri, 0, $n) : array_slice($seri, -$n);
        }

        $baris = DB::table('harga_pasars')
            ->when($batas !== null, fn ($q) => $q->where('tanggal', '<=', $batas.' 23:59:59'))
            ->orderBy('tanggal', $urut)
            ->limit($n)
            ->get(['tanggal', 'harga_rp', 'diambil_pada'])
            ->map(fn (object $b): array => [
                'tanggal' => substr((string) $b->tanggal, 0, 10),
                'harga_rp' => (float) $b->harga_rp,
                'diambil_pada' => $b->diambil_pada === null ? null : (string) $b->diambil_pada,
            ])
            ->all();

        return $urut === 'asc' ? $baris : array_reverse($baris);
    }

    private function adaDiBasisData(): bool
    {
        return $this->adaDiBasisData ??= DB::getSchemaBuilder()->hasTable('harga_pasars')
            && DB::table('harga_pasars')->exists();
    }

    /**
     * @return array<int, array{tanggal: string, harga_rp: float, diambil_pada: string|null}>
     */
    private function dariBerkas(): array
    {
        if ($this->cadangan !== null) {
            return $this->cadangan;
        }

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

        return $this->cadangan = $seri;
    }
}
