<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menyimpan seri harga pasar harian di basis data, menggantikan pembacaan
 * langsung dari CSV. CSV tetap dipakai sebagai sumber awal (seed) dan sebagai
 * artefak pemodelan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('harga_pasars', function (Blueprint $table) {
            $table->id();
            $table->date('tanggal');
            $table->decimal('harga_rp', 12, 2);
            $table->string('komoditas', 50)->default('Ikan Lele');
            $table->string('level_harga', 30)->default('eceran pasar');
            $table->string('wilayah', 50)->default('DKI Jakarta');
            $table->string('satuan', 15)->default('Rp/kg');
            $table->string('sumber', 100)->default('Info Pangan Jakarta');
            $table->timestamp('diambil_pada')->nullable()
                ->comment('kapan baris ini terakhir diambil dari sumber');
            $table->timestamps();

            $table->unique(['tanggal', 'komoditas', 'level_harga', 'wilayah'], 'uq_harga_pasar');
            $table->index(['komoditas', 'level_harga', 'wilayah', 'tanggal'], 'idx_harga_seri');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('harga_pasars');
    }
};
