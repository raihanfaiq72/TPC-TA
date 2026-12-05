<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mencatat setiap prakiraan harga yang dibuat, lalu mengisinya dengan harga
 * aktual setelah tanggal target lewat.
 *
 * Tanpa tabel ini, tidak ada cara jujur untuk mengatakan prakiraan "berhasil":
 * kita hanya punya skor backtest, bukan catatan ramalan yang benar-benar
 * dibuat dan kemudian dibandingkan dengan kenyataan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prakiraan_harga_logs', function (Blueprint $table) {
            $table->id();
            $table->date('tanggal_acuan')->comment('tanggal data terakhir yang dipakai');
            $table->unsignedSmallInteger('horizon_hari');
            $table->date('tanggal_target');
            $table->decimal('harga_ramalan_rp', 12, 2);
            $table->decimal('batas_bawah_rp', 12, 2)->nullable();
            $table->decimal('batas_atas_rp', 12, 2)->nullable();
            $table->string('model', 40)->default('rata-rata 30 hari');
            $table->decimal('harga_aktual_rp', 12, 2)->nullable();
            $table->decimal('galat_rp', 12, 2)->nullable();
            $table->decimal('ape_persen', 8, 3)->nullable()
                ->comment('absolute percentage error');
            $table->boolean('dalam_rentang')->nullable();
            $table->timestamp('dinilai_pada')->nullable();
            $table->timestamps();

            $table->unique(['tanggal_acuan', 'horizon_hari', 'model'], 'uq_prakiraan');
            $table->index(['tanggal_target', 'dinilai_pada'], 'idx_prakiraan_penilaian');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prakiraan_harga_logs');
    }
};
