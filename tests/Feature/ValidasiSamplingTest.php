<?php

use App\Models\Kolam;
use App\Models\SamplingPertumbuhan;

function kirimTimbang(Kolam $kolam, array $isi = [])
{
    return test()->postJson("/api/kolam/{$kolam->id}/sampling", $isi + [
        'tanggal' => '2026-10-22', 'jumlah_sampel' => 10, 'jumlah_mati' => 0,
        'bobot_total_sampel_g' => 800, 'panjang_rata_cm' => 18,
    ]);
}

beforeEach(function () {
    $this->kolam = kolamUji(array_slice(empatTimbang(80), 0, 3), ['sekarang' => '2026-10-22 12:00:00']);
});

test('bobot 50 kg per ekor ditolak dengan batas yang disebutkan', function () {
    kirimTimbang($this->kolam, ['bobot_total_sampel_g' => 500000])
        ->assertStatus(422)
        ->assertJsonPath('errors.bobot_total_sampel_g.0', fn (string $p): bool => str_contains($p, '1.000 g'));

    expect(SamplingPertumbuhan::query()->count())->toBe(3);
});

test('batas bobot dibaca dari config', function () {
    config(['sandbox.sampling.bobot_maks_g' => 70]);

    kirimTimbang($this->kolam)->assertStatus(422)
        ->assertJsonPath('errors.bobot_total_sampel_g.0', fn (string $p): bool => str_contains($p, '70 g'));
});

test('kematian melebihi ikan hidup ditolak pada simpan dan ubah', function () {
    kirimTimbang($this->kolam, ['jumlah_mati' => 9999])
        ->assertStatus(422)
        ->assertJsonPath('errors.jumlah_mati.0', fn (string $p): bool => str_contains($p, '100'));

    $id = SamplingPertumbuhan::query()->orderByDesc('tanggal')->value('id');
    $this->putJson("/api/kolam/{$this->kolam->id}/sampling/{$id}", ['jumlah_mati' => 9999])
        ->assertStatus(422)->assertJsonStructure(['message', 'errors' => ['jumlah_mati']]);
});

test('bobot turun atau melonjak meminta konfirmasi lalu bisa disimpan', function (float $total) {
    $tanya = kirimTimbang($this->kolam, ['bobot_total_sampel_g' => $total])->assertStatus(409);

    expect($tanya->json('perlu_konfirmasi'))->toBeTrue()
        ->and($tanya->json('message'))->toContain('64 g')
        ->and(SamplingPertumbuhan::query()->count())->toBe(3);

    kirimTimbang($this->kolam, ['bobot_total_sampel_g' => $total, 'konfirmasi' => true])->assertOk();
    expect(SamplingPertumbuhan::query()->count())->toBe(4);
})->with(['turun' => 500.0, 'melonjak' => 2000.0]);

test('mengubah bobot menjadi tidak wajar juga meminta konfirmasi', function () {
    $id = SamplingPertumbuhan::query()->orderByDesc('tanggal')->value('id');
    $url = "/api/kolam/{$this->kolam->id}/sampling/{$id}";

    $this->putJson($url, ['bobot_total_sampel_g' => 200])->assertStatus(409)->assertJsonPath('perlu_konfirmasi', true);
    $this->putJson($url, ['bobot_total_sampel_g' => 200, 'konfirmasi' => true])->assertOk();
    $this->putJson($url, ['bobot_total_sampel_g' => 9000000])->assertStatus(422);
});

test('pertumbuhan wajar tersimpan tanpa konfirmasi', function () {
    kirimTimbang($this->kolam)->assertOk();
});

test('pesan validasi berbahasa Indonesia dan menyebut nilai yang diharapkan', function () {
    $galat = kirimTimbang($this->kolam, [
        'tanggal' => '', 'jumlah_sampel' => 0, 'jumlah_mati' => -1, 'bobot_total_sampel_g' => 'abc', 'panjang_rata_cm' => 0,
    ])->assertStatus(422)->json('errors');

    expect($galat['tanggal'][0])->toBe('Tanggal timbang wajib diisi.')
        ->and($galat['jumlah_sampel'][0])->toBe('Jumlah ikan ditimbang minimal 1 ekor.')
        ->and($galat['jumlah_mati'][0])->toBe('Jumlah ikan mati minimal 0 ekor.')
        ->and($galat['bobot_total_sampel_g'][0])->toBe('Bobot total sampel harus berupa angka dalam gram.')
        ->and($galat['panjang_rata_cm'][0])->toBe('Panjang rata-rata harus lebih dari 0 cm.');
});

test('setelah simulasi selesai, timbangan panen boleh dicatat tanpa menunggu 7 hari', function () {
    // Jam kolam berhenti saat ikan simulasi mencapai target, jadi tanggal
    // timbang berikutnya tidak akan pernah datang bila jarak 7 hari dipaksakan.
    $kolam = kolamUji(empatTimbang(90), ['sekarang' => '2026-10-25 00:00:00']);
    $isi = ['tanggal' => '2026-10-25', 'jumlah_sampel' => 20, 'bobot_total_sampel_g' => 2020, 'panjang_rata_cm' => 20];
    $this->postJson("/api/kolam/{$kolam->id}/sampling", $isi)->assertUnprocessable();

    $kolam->update(['status' => 'selesai']);
    $this->getJson("/api/kolam/{$kolam->id}")
        ->assertJsonPath('status_panen.timbang_berikutnya', '2026-10-23')
        ->assertJsonPath('status_panen.tindakan', 'Timbang lagi hari ini.');
    $this->postJson("/api/kolam/{$kolam->id}/sampling", $isi)
        ->assertSuccessful()->assertJsonPath('rekomendasi.status', 'siap panen');
    $this->postJson("/api/kolam/{$kolam->id}/sampling", $isi)->assertUnprocessable();
});
