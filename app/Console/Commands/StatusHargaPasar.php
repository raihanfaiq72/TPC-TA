<?php

namespace App\Console\Commands;

use App\Services\HargaPasarService;
use App\Services\PrakiraanHargaService;
use Illuminate\Console\Command;

/**
 * Menampilkan kondisi data harga dan akurasi prakiraan yang sudah dinilai.
 */
class StatusHargaPasar extends Command
{
    protected $signature = 'harga:status';

    protected $description = 'Menampilkan kesegaran data harga dan akurasi prakiraan';

    public function handle(HargaPasarService $harga, PrakiraanHargaService $prakiraan): int
    {
        $ringkasan = $harga->ringkasan();
        $akurasi = $prakiraan->ringkasanAkurasi();

        $this->info('Data harga pasar');
        $this->line('  Harga terakhir : Rp'.number_format($ringkasan['harga_terakhir_rp'], 0, ',', '.')
            .'/kg pada '.$ringkasan['tanggal_terakhir']);
        $this->line('  Umur data      : '.$ringkasan['umur_hari'].' hari'
            .' (batas segar '.$ringkasan['batas_segar_hari'].' hari)');
        $this->line('  Status         : '.($ringkasan['segar'] ? 'segar' : 'perlu diperbarui'));
        $this->line('  Diambil pada   : '.($ringkasan['diperbarui_pada'] ?? 'belum pernah (masih dari CSV)'));
        $this->line('  Jumlah hari    : '.$ringkasan['jumlah_hari']);

        $this->newLine();
        $this->info('Akurasi prakiraan');

        if ($akurasi['jumlah_dinilai'] === 0) {
            $this->line('  Belum ada prakiraan yang bisa dinilai.');
            $this->line('  Jalankan `php artisan harga:perbarui` beberapa hari agar penilaian terkumpul.');

            return self::SUCCESS;
        }

        $this->line("  Sudah dinilai  : {$akurasi['jumlah_dinilai']} prakiraan");
        $this->line('  MAPE           : '.($akurasi['mape_persen'] ?? '-').' %');
        $this->line('  Cakupan rentang: '.($akurasi['cakupan_rentang_persen'] ?? '-').' % (target 90%)');
        $this->line('  Bias           : Rp'.number_format((float) $akurasi['bias_rp'], 0, ',', '.'));

        if (! $akurasi['layak_dilaporkan']) {
            $this->warn('  Catatan: minimal '.$akurasi['minimum_penilaian']
                .' penilaian sebelum angka akurasi layak disimpulkan.');
        }

        $perHorizon = $akurasi['per_horizon'];
        if ($perHorizon !== []) {
            $this->newLine();
            $this->table(
                ['Horizon (hari)', 'Jumlah', 'MAPE (%)'],
                array_map(static fn (array $baris): array => [
                    $baris['horizon_hari'],
                    $baris['jumlah'],
                    $baris['mape_persen'],
                ], $perHorizon),
            );
        }

        return self::SUCCESS;
    }
}
