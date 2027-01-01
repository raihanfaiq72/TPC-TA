<?php

namespace App\Console\Commands;

use App\Models\Kolam;
use App\Services\PanenRecommendationService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Menguji rekomendasi panen pada data basis data.
 *
 * Contoh:
 *   php artisan panen:rekomendasi 46
 *   php artisan panen:rekomendasi --semua --ringkas
 */
class RekomendasiPanen extends Command
{
    protected $signature = 'panen:rekomendasi
                            {kolam? : ID kolam yang dievaluasi}
                            {--tanggal= : Evaluasi pada tanggal sampling tertentu (YYYY-MM-DD)}
                            {--semua : Evaluasi semua kolam yang punya sampling}
                            {--ringkas : Tampilkan satu baris per kolam}';

    protected $description = 'Menjalankan model harga + keputusan panen pada data kolam di basis data';

    public function handle(PanenRecommendationService $layanan): int
    {
        $kolam = $this->tentukanKolam();

        if ($kolam->isEmpty()) {
            $this->error('Kolam tidak ditemukan.');

            return self::FAILURE;
        }

        $gagal = 0;
        $tanggal = $this->option('tanggal');
        foreach ($kolam as $k) {
            try {
                $hasil = $layanan->untukKolam($k, $tanggal);
            } catch (Throwable $e) {
                $this->error("Kolam {$k->id} ({$k->kode}): {$e->getMessage()}");
                $gagal++;

                continue;
            }

            if (! $this->option('ringkas')) {
                $this->tampilkanStatus($k, $hasil['status_panen'], $tanggal !== null);
            }

            if ($hasil['status'] !== 'ok') {
                $this->line("Kolam {$k->id} ({$k->kode}) — ".strtoupper($hasil['status_panen']['status']).': '.$hasil['alasan']);
                foreach ($hasil['peringatan'] ?? [] as $p) {
                    $this->warn("  - {$p}");
                }

                continue;
            }

            $this->option('ringkas')
                ? $this->tampilkanRingkas($hasil)
                : $this->tampilkanLengkap($hasil);
        }

        return $gagal === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @return \Illuminate\Support\Collection<int, Kolam>
     */
    private function tentukanKolam()
    {
        if ($this->option('semua')) {
            $ids = \Illuminate\Support\Facades\DB::table('sampling_pertumbuhans')
                ->distinct()
                ->pluck('kolam_id');

            return Kolam::query()->whereIn('id', $ids)->orderBy('id')->get();
        }

        $id = $this->argument('kolam');
        if ($id === null) {
            $this->error('Sebutkan ID kolam atau gunakan --semua.');

            return collect();
        }

        return Kolam::query()->whereKey((int) $id)->get();
    }

    /**
     * @param  array<string, mixed>  $s
     */
    private function tampilkanStatus(Kolam $kolam, array $s, bool $historis): void
    {
        $this->newLine();
        $this->info("Kolam {$kolam->id} — {$kolam->kode} (siklus {$s['siklus_urutan']})");
        $this->line('  Status              : '.strtoupper($s['status']));
        $this->line("  Alasan              : {$s['alasan']}");
        $this->line("  Tindakan            : {$s['tindakan']}");

        if ($historis) {
            $this->warn('  Status di atas adalah status sekarang; angka di bawah untuk tanggal yang diminta.');
        }
    }

    /**
     * @param  array<string, mixed>  $h
     */
    private function tampilkanRingkas(array $h): void
    {
        $this->line(sprintf(
            '%-3d %-16s %3d hari | %6.1f g -> target %6.1f g | %5.1f hari | BE %7s | margin %6.1f%% | %s | %s',
            $h['kolam_id'],
            mb_substr((string) $h['kolam_kode'], 0, 16),
            (int) $h['umur_hari'] ?? 0,
            (float) $h['bobot_sekarang_g'],
            (float) $h['bobot_target_g'],
            (float) $h['hari_ke_target'],
            number_format((float) $h['harga_break_even_rp'], 0, ',', '.'),
            (float) $h['margin_break_even_persen'],
            strtoupper((string) $h['status_panen']['status']),
            strtoupper((string) $h['keputusan']),
        ));
    }

    /**
     * @param  array<string, mixed>  $h
     */
    private function tampilkanLengkap(array $h): void
    {
        $rp = static fn ($n): string => 'Rp'.number_format((float) $n, 0, ',', '.');

        $this->line("  Sampling            : {$h['tanggal_sampling']} (umur {$h['umur_hari']} hari, kalender sandbox)");
        $this->line('  Bobot sekarang      : '.number_format((float) $h['bobot_sekarang_g'], 1, ',', '.').' g');
        $this->line('  Target              : '.number_format((float) $h['bobot_target_g'], 1, ',', '.').' g');
        $this->line('  Ikan hidup          : '.number_format((float) $h['ikan_hidup_ekor'], 0, ',', '.').' ekor');
        $this->line('  Harga pasar nyata   : '.$rp($h['harga_sekarang_rp']).'/kg ('.$h['harga_terakhir']['tanggal'].')');
        $this->newLine();
        $this->line('  Prediksi berikutnya : '.number_format((float) $h['bobot_berikutnya_g'], 2, ',', '.').' g');
        $this->line('  SGR harian          : '.number_format((float) $h['sgr_harian'] * 100, 3, ',', '.').' %/hari');
        $this->line('  Hari ke target      : '.number_format((float) $h['hari_ke_target'], 1, ',', '.').' hari');
        $this->line("  Tanggal target      : {$h['tanggal_target']} (kalender sandbox)");
        $this->newLine();
        $this->table(
            ['Pilihan', 'Bobot (kg)', 'Asumsi harga', 'Nilai kotor'],
            [
                ['Panen sekarang', number_format((float) $h['biomass_sekarang_kg'], 2, ',', '.'), $rp($h['harga_sekarang_rp']), $rp($h['nilai_sekarang_rp'])],
                ['Menunggu target', number_format((float) $h['biomass_target_kg'], 2, ',', '.'), $rp($h['harga_target_rp']), $rp($h['nilai_target_kotor_rp'])],
            ],
        );
        $this->line('  Sumber harga target : '.$h['sumber_harga_target']);
        if ($h['harga_target_bawah_rp'] !== null) {
            $this->line('  Rentang 90%         : '.$rp($h['harga_target_bawah_rp']).' – '.$rp($h['harga_target_atas_rp']).'/kg');
        }
        $this->line('  Biaya pakan         : '.$rp($h['biaya_pakan_rp']));
        $this->line('  Nilai bersih        : '.$rp($h['nilai_target_bersih_rp']));
        $this->line('  Harga impas         : '.$rp($h['harga_break_even_rp']).'/kg');
        $this->line('  Margin harga impas  : '.number_format((float) $h['margin_break_even_persen'], 1, ',', '.').' %');

        foreach ($h['peringatan'] ?? [] as $p) {
            $this->warn("  Catatan: {$p}");
        }

        $this->newLine();
        $this->line('  KEPUTUSAN : '.strtoupper((string) $h['keputusan']).' ('.$h['kepastian'].')');
        $this->line('  ALASAN    : '.$h['alasan']);

        if (isset($h['penjelasan']['break_even'])) {
            $be = $h['penjelasan']['break_even'];
            $this->newLine();
            $this->line('  Cara membaca harga impas:');
            $this->line('    '.$be['cara_baca']);
            $this->line('    '.$be['catatan']);
        }
        if (isset($h['penjelasan']['harga'])) {
            $harga = $h['penjelasan']['harga'];
            $this->newLine();
            $this->line('  Soal harga:');
            $this->line('    '.$harga['catatan']);
            $this->line('    '.$harga['arti']);
        }
    }
}
