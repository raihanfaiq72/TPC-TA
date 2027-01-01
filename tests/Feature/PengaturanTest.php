<?php

use App\Http\Controllers\Api\AnalisisController;
use Illuminate\Support\Facades\DB;

function aturanBaru(array $ubah = []): array
{
    return $ubah + [
        'target_bobot_g' => 100, 'do_kritis' => 3, 'do_aman' => 5,
        'ph_kritis_min' => 5, 'ph_aman_min' => 6.5, 'ph_aman_maks' => 8.5, 'ph_kritis_maks' => 9,
    ];
}

test('nilai awal pengaturan berasal dari aturan ambang, bukan angka kedua', function () {
    kolamUji();
    $r = $this->getJson('/api/pengaturan')->assertOk();

    expect($r->json('nilai'))->toEqual(aturanBaru())
        ->and($r->json('bawaan'))->toEqual(aturanBaru());
});

test('ambang oksigen dari pengaturan dipakai di status, kualitas air, sensor, dan peringatan', function () {
    $kolam = kolamUji(empatTimbang(100), ['sekarang' => '2026-10-22 12:00:00']);
    catatSensor($kolam, 'do', 3.5, '2026-10-22 11:00:00');
    $status = fn () => $this->getJson("/api/kolam/{$kolam->id}")->json('status_panen');
    expect($status()['status'])->toBe('siap panen')->and($status()['air']['tingkat'])->toBe('waspada');

    $this->putJson('/api/pengaturan', aturanBaru(['do_kritis' => 4, 'do_aman' => 6]))->assertOk()->assertJsonPath('nilai.do_kritis', 4);

    expect($status()['status'])->toBe('perlu evaluasi')
        ->and(collect($this->getJson("/api/kolam/{$kolam->id}/sensor/terbaru")->json())->firstWhere('parameter', 'do')['tingkat'])->toBe('kritis')
        ->and(app(AnalisisController::class)->evaluasiAlert($kolam->id, '2026-10-22 11:00:00'))->toBe(1)
        ->and(DB::table('alerts')->where('kolam_id', $kolam->id)->value('tingkat'))->toBe('kritis');
});

test('batas pH dari pengaturan menggeser pita aman dan waspada', function () {
    $kolam = kolamUji(empatTimbang(100), ['sekarang' => '2026-10-22 12:00:00']);
    catatSensor($kolam, 'ph', 8.2, '2026-10-22 11:00:00');
    $tingkat = fn () => collect($this->getJson("/api/kolam/{$kolam->id}")->json('status_panen.air.parameter'))->firstWhere('parameter', 'ph')['tingkat'];

    expect($tingkat())->toBe('aman');
    $this->putJson('/api/pengaturan', aturanBaru(['ph_aman_maks' => 8]))->assertOk();
    expect($tingkat())->toBe('waspada');
    $this->putJson('/api/pengaturan', aturanBaru(['ph_aman_maks' => 7.5, 'ph_kritis_maks' => 8]))->assertOk();
    expect($tingkat())->toBe('kritis');
});

test('target bawaan dipakai kolam baru yang tidak mengisi target', function () {
    kolamUji();
    $this->putJson('/api/pengaturan', aturanBaru(['target_bobot_g' => 150]))->assertOk();
    $id = $this->postJson('/api/kolam', [
        'kode' => 'BAWAAN', 'nama' => 'Bawaan', 'panjang_m' => 3, 'lebar_m' => 2, 'tinggi_air_m' => 1, 'jumlah_ikan_awal' => 5,
        'bobot_awal_rata_g' => 1.2, 'bobot_awal_sd_g' => 0.1, 'panjang_awal_rata_cm' => 3.5,
    ])->assertCreated()->json('id');

    expect($this->getJson("/api/kolam/{$id}")->json('status_panen.target_g'))->toEqual(150);
});

test('pengaturan yang tidak masuk akal ditolak dengan pesan Indonesia', function (array $ubah, string $kolom, string $pesan) {
    kolamUji();
    $r = $this->putJson('/api/pengaturan', aturanBaru($ubah))->assertUnprocessable();
    expect($r->json("errors.{$kolom}.0"))->toContain($pesan);
})->with([
    'target nol' => [['target_bobot_g' => 0], 'target_bobot_g', '20'],
    'oksigen terbalik' => [['do_kritis' => 6], 'do_aman', 'lebih besar'],
    'pH terbalik' => [['ph_aman_min' => 9], 'ph_aman_maks', 'lebih besar'],
    'pH bukan angka' => [['ph_kritis_min' => 'asam'], 'ph_kritis_min', 'angka'],
]);

test('form kolam menolak isian salah dengan pesan Indonesia', function () {
    $kolam = kolamUji();
    $baru = $this->postJson('/api/kolam', ['nama' => '', 'jumlah_ikan_awal' => 30000, 'panjang_m' => 0])->assertUnprocessable()->json('errors');
    $ubah = $this->putJson("/api/kolam/{$kolam->id}", ['siklus' => [['jumlah_tebar' => 1.5, 'target_bobot_g' => 'berat']]])->assertUnprocessable()->json('errors');

    expect($baru['nama'][0])->toBe('Nama kolam wajib diisi.')
        ->and($baru['jumlah_ikan_awal'][0])->toBe('Jumlah ikan paling banyak 20000.')
        ->and($baru['panjang_m'][0])->toBe('Panjang kolam harus lebih dari 0.')
        ->and($ubah['siklus.0.jumlah_tebar'][0])->toBe('Jumlah ikan siklus harus bilangan bulat.')
        ->and($ubah['siklus.0.target_bobot_g'][0])->toBe('Target bobot siklus harus berupa angka.');
});
