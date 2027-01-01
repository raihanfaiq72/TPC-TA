<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Satu baris untuk seluruh aplikasi: kolam tidak dimiliki pengguna tertentu,
     * dan CLI serta worker harus menghasilkan status yang sama dengan layar.
     */
    public function up(): void
    {
        Schema::create('pengaturans', function (Blueprint $table) {
            $table->id();
            $table->double('target_bobot_g');
            $table->double('do_kritis');
            $table->double('do_aman');
            $table->double('ph_kritis_min');
            $table->double('ph_aman_min');
            $table->double('ph_aman_maks');
            $table->double('ph_kritis_maks');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pengaturans');
    }
};
