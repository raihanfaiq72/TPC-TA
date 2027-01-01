<?php

use App\Models\Ikan;
use App\Models\Kolam;
use App\Services\PanenRecommendationService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Instalasi baru harus langsung menampilkan rekomendasi untuk kolam demo,
 * dan angka demo tidak boleh saling bertentangan.
 */
beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->kolam = Kolam::query()->where('kode', 'C07')->firstOrFail();
});

test('kolam demo C07 langsung mendapat rekomendasi pada instalasi baru', function () {
    $hasil = app(PanenRecommendationService::class)->untukKolam($this->kolam);

    expect($hasil['status'])->toBe('ok')
        ->and($hasil['pakan_interval_g'])->toBeGreaterThan(0)
        ->and($hasil['hari_ke_target'])->toBeGreaterThan(0);
});

test('setiap interval sampling demo memiliki catatan pakan', function () {
    $batas = Carbon::parse($this->kolam->waktu_mulai_sandbox)->subDay()->toDateString();

    foreach (DB::table('sampling_pertumbuhans')->orderBy('tanggal')->pluck('tanggal') as $tanggal) {
        $tanggal = Carbon::parse($tanggal)->toDateString();
        $gram = DB::table('log_pakans')
            ->whereDate('waktu', '>', $batas)
            ->whereDate('waktu', '<=', $tanggal)
            ->sum('jumlah_g');

        expect((float) $gram)->toBeGreaterThan(0.0, "Interval sampai {$tanggal}");
        $batas = $tanggal;
    }
});

test('jarak sampling demo mematuhi aturan minimal tujuh hari', function () {
    $tanggal = DB::table('sampling_pertumbuhans')->orderBy('tanggal')->pluck('tanggal')
        ->map(fn ($nilai) => Carbon::parse($nilai));

    expect($tanggal)->toHaveCount(4);

    for ($i = 1; $i < $tanggal->count(); $i++) {
        expect($tanggal[$i - 1]->diffInDays($tanggal[$i]))->toBeGreaterThanOrEqual(7);
    }
});

test('jumlah tebar demo sama dengan ikan yang tercatat dan biomassanya cocok', function () {
    $hidup = Ikan::query()->where('kolam_id', $this->kolam->id)->where('status', 'hidup');
    $hasil = app(PanenRecommendationService::class)->untukKolam($this->kolam);

    expect(Ikan::query()->where('kolam_id', $this->kolam->id)->count())->toBe(120)
        ->and($this->kolam->jumlah_ikan_awal)->toBe(120)
        ->and((float) $hasil['ikan_hidup_ekor'])->toBe((float) $hidup->count())
        ->and($hasil['biomass_sekarang_kg'])
        ->toEqualWithDelta((float) $hidup->sum('bobot_g') / 1000, 0.2);
});

test('tidak ada catatan demo yang melewati waktu virtual kolam', function () {
    $sekarang = Carbon::parse($this->kolam->waktu_sandbox_sekarang);

    expect(Carbon::parse(DB::table('log_pakans')->max('waktu'))->lte($sekarang))->toBeTrue()
        ->and(Carbon::parse(DB::table('pembacaan_sensors')->max('waktu_ukur'))->lte($sekarang))->toBeTrue()
        ->and(DB::table('sampling_pertumbuhans')->max('tanggal') <= $sekarang->toDateTimeString())->toBeTrue();
});
