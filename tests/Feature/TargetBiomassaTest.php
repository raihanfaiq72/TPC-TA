<?php

test('target biomassa opsional disimpan dari form dan menahan status siap panen', function () {
    $kolam = kolamUji(empatTimbang(110));
    $status = fn () => $this->getJson("/api/kolam/{$kolam->id}")->json('status_panen');
    expect($status())->toMatchArray(['status' => 'siap panen', 'target_biomassa_kg' => null]);

    $this->putJson("/api/kolam/{$kolam->id}", ['target_biomassa_kg' => 11.5])->assertOk();
    expect($status()['status'])->toBe('hampir siap')->and($status()['target_biomassa_kg'])->toEqual(11.5);

    $this->putJson("/api/kolam/{$kolam->id}", ['target_biomassa_kg' => 11])->assertOk();
    expect($status()['status'])->toBe('siap panen');

    $this->putJson("/api/kolam/{$kolam->id}", ['target_biomassa_kg' => null])->assertOk();
    expect($status()['target_biomassa_kg'])->toBeNull();
});

test('kolam baru menyimpan target biomassa pada siklusnya', function () {
    kolamUji();
    $dasar = ['nama' => 'Bio', 'panjang_m' => 3, 'lebar_m' => 2, 'tinggi_air_m' => 1, 'jumlah_ikan_awal' => 5,
        'bobot_awal_rata_g' => 1.2, 'bobot_awal_sd_g' => 0.1, 'panjang_awal_rata_cm' => 3.5];
    $baca = fn (int $id) => $this->getJson("/api/kolam/{$id}/siklus")->json('*.target_biomassa_kg');

    $a = $this->postJson('/api/kolam', $dasar + ['kode' => 'BIO1', 'target_biomassa_kg' => 9])->assertCreated()->json('id');
    $b = $this->postJson('/api/kolam', $dasar + ['kode' => 'BIO2', 'siklus' => [
        ['jumlah_tebar' => 5, 'target_bobot_g' => 100, 'target_biomassa_kg' => 8],
        ['jumlah_tebar' => 6, 'target_bobot_g' => 100],
    ]])->assertCreated()->json('id');

    expect($baca($a))->toEqual([9])->and($baca($b))->toEqual([8, null]);
});

test('target biomassa nol atau bukan angka ditolak', function (mixed $nilai) {
    $kolam = kolamUji();
    $pesan = $this->putJson("/api/kolam/{$kolam->id}", ['target_biomassa_kg' => $nilai])->assertUnprocessable()->json('errors.target_biomassa_kg.0');
    expect($pesan)->toStartWith('Target biomassa harus');
})->with([0, -2, 'banyak']);
