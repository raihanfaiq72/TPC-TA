<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Evaluasi peringatan dan skor air membaca pembacaan sebuah kolam menurut
 * waktu. Tanpa indeks ini, tiap tick memindai semua pembacaan kolam.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pembacaan_sensors', function (Blueprint $table): void {
            $table->index(['kolam_id', 'waktu_ukur'], 'idx_baca_kolam_waktu');
        });
    }

    public function down(): void
    {
        Schema::table('pembacaan_sensors', function (Blueprint $table): void {
            $table->dropIndex('idx_baca_kolam_waktu');
        });
    }
};
