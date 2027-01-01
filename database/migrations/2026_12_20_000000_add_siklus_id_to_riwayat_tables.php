<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tabel riwayat dan kolom tanggalnya. */
    private const TABEL = [
        'sampling_pertumbuhans' => 'tanggal',
        'log_pakans' => 'waktu',
        'rekomendasi_panens' => 'tanggal_evaluasi',
    ];

    public function up(): void
    {
        foreach (array_keys(self::TABEL) as $tabel) {
            Schema::table($tabel, function (Blueprint $table) use ($tabel): void {
                $table->unsignedInteger('siklus_id')->nullable()->after('kolam_id');
                $table->index('siklus_id', "idx_{$tabel}_siklus");
            });
        }

        // Status baru (perlu evaluasi, data belum lengkap) tidak muat di enum lama.
        Schema::table('rekomendasi_panens', function (Blueprint $table): void {
            $table->string('status', 30)->change();
        });

        Schema::table('siklus_kolams', function (Blueprint $table): void {
            $table->decimal('target_biomassa_kg', 10, 2)->nullable()->after('target_bobot_g');
        });

        $this->isiDataLama();

        Schema::table('sampling_pertumbuhans', function (Blueprint $table): void {
            $table->unique(['kolam_id', 'siklus_id', 'tanggal'], 'uniq_sampling_siklus');
        });
    }

    public function down(): void
    {
        Schema::table('sampling_pertumbuhans', function (Blueprint $table): void {
            $table->dropUnique('uniq_sampling_siklus');
        });
        Schema::table('siklus_kolams', function (Blueprint $table): void {
            $table->dropColumn('target_biomassa_kg');
        });

        // Kolom status dibiarkan string: mengembalikannya ke enum akan merusak
        // baris yang sudah memakai status baru.
        foreach (array_keys(self::TABEL) as $tabel) {
            Schema::table($tabel, function (Blueprint $table) use ($tabel): void {
                $table->dropIndex("idx_{$tabel}_siklus");
                $table->dropColumn('siklus_id');
            });
        }
    }

    /**
     * Mengaitkan baris lama ke siklus menurut tanggal. Tidak ada baris dihapus.
     */
    public function isiDataLama(): void
    {
        foreach (DB::table('kolams')->orderBy('id')->get() as $kolam) {
            $siklus = $this->siklusKolam($kolam);

            foreach (self::TABEL as $tabel => $kolom) {
                $this->kaitkan($tabel, $kolom, (int) $kolam->id, $siklus);
            }
        }
    }

    /**
     * @return list<object> siklus yang sudah dimulai, terlama lebih dulu
     */
    private function siklusKolam(object $kolam): array
    {
        $ambil = fn () => DB::table('siklus_kolams')
            ->where('kolam_id', $kolam->id)
            ->whereNotNull('tanggal_mulai')
            ->orderBy('urutan')
            ->get(['id', 'tanggal_mulai'])
            ->all();

        $siklus = $ambil();

        if ($siklus === [] && ! DB::table('siklus_kolams')->where('kolam_id', $kolam->id)->exists()) {
            DB::table('siklus_kolams')->insert([
                'kolam_id' => $kolam->id,
                'urutan' => 1,
                'jumlah_tebar' => max(1, (int) $kolam->jumlah_ikan_awal),
                'target_bobot_g' => (float) $kolam->bobot_target_panen_g,
                'status' => 'aktif',
                'tanggal_mulai' => $kolam->waktu_mulai_sandbox,
            ]);
            $siklus = $ambil();
        }

        return $siklus;
    }

    /** @param list<object> $siklus */
    private function kaitkan(string $tabel, string $kolom, int $kolamId, array $siklus): void
    {
        foreach ($siklus as $i => $item) {
            $baris = DB::table($tabel)->where('kolam_id', $kolamId)->whereNull('siklus_id');

            // Data yang lebih tua dari siklus pertama tetap milik siklus pertama.
            if ($i > 0) {
                $baris->where($kolom, '>=', $tabel === 'sampling_pertumbuhans'
                    ? substr((string) $item->tanggal_mulai, 0, 10)
                    : $item->tanggal_mulai);
            }
            if (isset($siklus[$i + 1])) {
                $batas = (string) $siklus[$i + 1]->tanggal_mulai;
                $baris->where($kolom, '<', $tabel === 'sampling_pertumbuhans' ? substr($batas, 0, 10) : $batas);
            }

            if ($tabel !== 'sampling_pertumbuhans') {
                $baris->update(['siklus_id' => $item->id]);

                continue;
            }

            // Tanggal ganda: hanya yang terbaru dikaitkan, sisanya tetap ada
            // dengan siklus_id NULL supaya indeks unik bisa dipasang.
            $terpakai = [];
            foreach ((clone $baris)->orderByDesc('id')->get(['id', 'tanggal']) as $sampling) {
                $tanggal = substr((string) $sampling->tanggal, 0, 10);
                if (isset($terpakai[$tanggal])) {
                    continue;
                }
                $terpakai[$tanggal] = true;
                DB::table($tabel)->where('id', $sampling->id)->update(['siklus_id' => $item->id]);
            }
        }
    }
};
