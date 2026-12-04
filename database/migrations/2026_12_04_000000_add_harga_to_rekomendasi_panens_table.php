<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menyimpan hasil modul harga dan keputusan panen pada baris rekomendasi.
 *
 * Kolom lama (skor_bobot, skor_air, status enum) tetap dipakai oleh alur
 * penilaian sebelumnya. Kolom baru bersifat nullable supaya baris lama tidak
 * rusak dan bisa diisi bertahap.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('rekomendasi_panens', function (Blueprint $table) {
            $table->decimal('harga_sekarang_rp', 12, 2)->nullable()->after('bobot_rata_g')
                ->comment('harga pasar terakhir yang dipakai, Rp/kg');
            $table->decimal('harga_target_rp', 12, 2)->nullable()->after('harga_sekarang_rp')
                ->comment('prakiraan harga pada tanggal target, Rp/kg');
            $table->decimal('harga_break_even_rp', 12, 2)->nullable()->after('harga_target_rp')
                ->comment('harga minimum agar menunggu tidak lebih buruk dari panen sekarang');
            $table->decimal('margin_break_even_persen', 6, 2)->nullable()->after('harga_break_even_rp');
            $table->decimal('nilai_sekarang_rp', 14, 2)->nullable()->after('margin_break_even_persen')
                ->comment('biomassa sekarang x harga sekarang');
            $table->decimal('nilai_target_bersih_rp', 14, 2)->nullable()->after('nilai_sekarang_rp')
                ->comment('biomassa target x harga target - biaya pakan');
            $table->string('keputusan', 20)->nullable()->after('status')
                ->comment('menunggu | panen_sekarang | tidak_pasti');
            $table->string('kepastian', 20)->nullable()->after('keputusan')
                ->comment('pasti | rentang | skenario');
            $table->string('sumber_harga_target', 30)->nullable()->after('kepastian')
                ->comment('prakiraan | skenario_pola_musiman');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('rekomendasi_panens', function (Blueprint $table) {
            $table->dropColumn([
                'harga_sekarang_rp',
                'harga_target_rp',
                'harga_break_even_rp',
                'margin_break_even_persen',
                'nilai_sekarang_rp',
                'nilai_target_bersih_rp',
                'keputusan',
                'kepastian',
                'sumber_harga_target',
            ]);
        });
    }
};
