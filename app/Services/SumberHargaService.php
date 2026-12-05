<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Mengambil seri harga harian dari API publik Info Pangan Jakarta.
 *
 * Kelas ini hanya berbicara dengan sumber luar dan mengembalikan baris
 * ternormalisasi. Penyimpanan dan penilaian ditangani kelas lain.
 */
class SumberHargaService
{
    public function __construct(
        private readonly string $url,
        private readonly int $commodityId,
        private readonly int $timeout = 20,
    ) {}

    /**
     * Mengambil harga untuk rentang tanggal tertentu.
     *
     * @return list<array{tanggal: string, harga_rp: float}>
     *
     * @throws RuntimeException bila sumber tidak dapat dihubungi atau balasannya tidak dikenali
     */
    public function ambil(Carbon $mulai, Carbon $sampai): array
    {
        $balasan = Http::withHeaders([
            'Accept' => 'application/json',
            'Referer' => 'https://infopangan.jakarta.go.id/',
        ])
            ->timeout($this->timeout)
            ->retry(2, 500)
            ->get($this->url, [
                'commodityId' => $this->commodityId,
                'startDate' => $mulai->toDateString(),
                'endDate' => $sampai->toDateString(),
            ]);

        if (! $balasan->successful()) {
            throw new RuntimeException(
                "Sumber harga menolak permintaan (HTTP {$balasan->status()})."
            );
        }

        $data = $balasan->json('data.data');

        if (! is_array($data)) {
            throw new RuntimeException('Balasan sumber harga tidak memuat data.data.');
        }

        $baris = [];
        foreach ($data as $item) {
            if (! isset($item['time'], $item['value']) || $item['value'] === null) {
                continue;
            }

            $baris[] = [
                'tanggal' => substr((string) $item['time'], 0, 10),
                'harga_rp' => (float) $item['value'],
            ];
        }

        usort($baris, static fn (array $a, array $b): int => strcmp($a['tanggal'], $b['tanggal']));

        return $baris;
    }
}
