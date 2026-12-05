<?php

namespace App\Console\Commands;

use App\Services\PerbaruiHargaService;
use App\Services\PrakiraanHargaService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Memperbarui harga pasar dari sumber daring, lalu mencatat prakiraan harian.
 *
 * Dijadwalkan setiap hari lewat routes/console.php, dan bisa dijalankan manual
 * kapan saja (idempoten).
 */
class PerbaruiHargaPasar extends Command
{
    protected $signature = 'harga:perbarui
                            {--tanpa-prakiraan : Hanya ambil harga, jangan catat prakiraan}';

    protected $description = 'Mengambil harga pasar terbaru dan mencatat prakiraan harian';

    public function handle(PerbaruiHargaService $perbarui, PrakiraanHargaService $prakiraan): int
    {
        try {
            $hasil = $perbarui->perbarui();
        } catch (Throwable $e) {
            $this->error('Gagal memperbarui harga: '.$e->getMessage());
            $this->line('Data lama tetap dipakai; tidak ada yang dihapus.');

            return self::FAILURE;
        }

        $this->info('Harga pasar diperbarui.');
        $this->line("  Jendela ambil : {$hasil['dari']} s.d. {$hasil['sampai']}");
        $this->line("  Diperiksa     : {$hasil['diperiksa']} baris");
        $this->line("  Baru          : {$hasil['ditambah']}");
        $this->line("  Diperbarui    : {$hasil['diperbarui']}");
        $this->line("  Total tersimpan: {$hasil['total']} hari");

        if ($this->option('tanpa-prakiraan')) {
            return self::SUCCESS;
        }

        $catat = $prakiraan->catatHarian();
        $this->line("  Prakiraan dicatat: {$catat['dicatat']} horizon "
            ."(acuan {$catat['tanggal_acuan']}, dilewati {$catat['dilewati']})");

        $nilai = $prakiraan->nilai();
        if ($nilai['dinilai'] > 0) {
            $this->line("  Prakiraan dinilai: {$nilai['dinilai']} (menunggu {$nilai['menunggu']})");
        }

        return self::SUCCESS;
    }
}
