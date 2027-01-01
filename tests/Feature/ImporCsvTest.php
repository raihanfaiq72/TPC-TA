<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

const KEPALA_TUMBUH = 'record_id,kolam_id,siklus_id,tanggal_waktu,umur_hari,jumlah_ikan_sampel_ekor,bobot_rata_rata_sampel_g,sd_bobot_sampel_g,panjang_rata_rata_sampel_cm,volume_kolam_liter,jumlah_ikan_ditebar_ekor,bobot_awal_rata_rata_g,pakan_interval_g,jumlah_ikan_mati_interval_ekor,target_bobot_g';
const TUMBUH_1 = 'G1,K04,K04-S01,2026-01-09 08:00:00,8,25,2.570,0.226,4.51,12000,120,1.20,88.54,0,133.50';
const TUMBUH_2 = 'G2,K04,K04-S01,2026-01-16 08:00:00,15,25,4.818,0.646,5.55,12000,120,1.20,159.86,1,133.50';
const KEPALA_AIR = 'record_id,kolam_id,siklus_id,tanggal_waktu,umur_hari,posisi_pengamatan,suhu_c,do_mgl,ph_air,amonia_mgN_L';
const AIR_1 = 'E1,K04,K04-S01,2026-01-02 08:00:00,1,ATAS,28.288,7.128,7.182,0.062';

beforeEach(fn () => $this->seed());

function unggah(string $isi, bool $simpan = true)
{
    return test()->post('/api/impor', [
        'berkas' => UploadedFile::fake()->createWithContent('data.csv', $isi),
        'simpan' => $simpan ? '1' : '0',
    ], ['Accept' => 'application/json']);
}

function csv(string ...$baris): string
{
    return implode("\n", $baris)."\n";
}

function jumlahBaris(): array
{
    return array_map(fn (string $t): int => DB::table($t)->count(), [
        'kolams', 'siklus_kolams', 'sampling_pertumbuhans', 'log_pakans', 'pembacaan_sensors', 'perangkats',
    ]);
}

test('pratinjau menghitung hasil tanpa menyimpan apa pun', function () {
    $awal = jumlahBaris();
    $r = unggah(csv(KEPALA_TUMBUH, TUMBUH_1, TUMBUH_2), false)->assertOk();

    expect($r->json())->toMatchArray(['jenis' => 'pertumbuhan', 'total' => 2, 'baru' => 2, 'sama' => 0, 'konflik' => 0, 'galat' => 0, 'tersimpan' => false])
        ->and($r->json('contoh.0.kolam_id'))->toBe('K04')
        ->and(jumlahBaris())->toBe($awal);
});

test('berkas pertumbuhan menjadi kolam, siklus, timbangan, dan pakan yang dipakai model', function () {
    unggah(csv(KEPALA_TUMBUH, TUMBUH_1, TUMBUH_2))->assertOk()->assertJsonPath('tersimpan', true);
    $id = DB::table('kolams')->where('kode', 'K04')->value('id');
    $kolam = $this->getJson("/api/kolam/{$id}")->assertOk();

    expect($kolam->json('kolam.volume_air_m3'))->toEqual(12)
        ->and($kolam->json('status_panen.bobot_g'))->toEqualWithDelta(4.818, 0.0015)
        ->and($kolam->json('status_panen.target_g'))->toEqual(133.5)
        ->and($kolam->json('status_panen.ikan_hidup'))->toBe(119)
        ->and(DB::table('siklus_kolams')->where('kolam_id', $id)->value('tanggal_mulai'))->toStartWith('2026-01-02')
        ->and((float) DB::table('log_pakans')->where('kolam_id', $id)->sum('jumlah_g'))->toEqualWithDelta(248.4, 0.001);
});

test('unggah ulang berkas yang sama tidak membuat data ganda', function () {
    $tumbuh = csv(KEPALA_TUMBUH, TUMBUH_1, TUMBUH_2);
    $air = csv(KEPALA_AIR, AIR_1, str_replace('ATAS', 'BAWAH', AIR_1));
    unggah($tumbuh)->assertOk();
    unggah($air)->assertOk()->assertJsonPath('baru', 2);
    $awal = jumlahBaris();

    expect(unggah($tumbuh)->json())->toMatchArray(['baru' => 0, 'sama' => 2, 'konflik' => 0])
        ->and(unggah($air)->json())->toMatchArray(['baru' => 0, 'sama' => 2, 'konflik' => 0])
        ->and(jumlahBaris())->toBe($awal);
});

test('nilai berbeda pada kunci yang sama menjadi konflik dan nilai lama dipertahankan', function () {
    unggah(csv(KEPALA_TUMBUH, TUMBUH_1))->assertOk();
    unggah(csv(KEPALA_AIR, AIR_1))->assertOk();
    $awal = jumlahBaris();

    $t = unggah(csv(KEPALA_TUMBUH, str_replace('2.570', '3.100', TUMBUH_1), str_replace('133.50', '140', TUMBUH_2)));
    $a = unggah(csv(KEPALA_AIR, str_replace('7.128', '2.000', AIR_1)));

    expect($t->json())->toMatchArray(['baru' => 0, 'konflik' => 2])
        ->and($t->json('daftar.0'))->toMatchArray(['baris' => 2, 'jenis' => 'konflik'])
        ->and($t->json('daftar.0.pesan'))->toContain('bobot rata-rata')->toContain('2,57')->toContain('3,1')
        ->and($t->json('daftar.1.pesan'))->toContain('target')
        ->and($a->json())->toMatchArray(['baru' => 0, 'konflik' => 1])
        ->and(jumlahBaris())->toBe($awal)
        ->and((float) DB::table('pembacaan_sensors')->where('parameter', 'do')->orderByDesc('id')->value('nilai'))->toBe(7.128);
});

test('kunci ganda di dalam satu berkas dikenali', function () {
    $r = unggah(csv(KEPALA_TUMBUH, TUMBUH_1, TUMBUH_1, str_replace('2.570', '9', TUMBUH_1)));
    expect($r->json())->toMatchArray(['baru' => 1, 'sama' => 1, 'konflik' => 1]);
});

test('galat ditulis per baris dan baris yang benar tetap disimpan', function () {
    $r = unggah(csv(
        KEPALA_TUMBUH, TUMBUH_1,
        str_replace('4.818', 'berat', TUMBUH_2),
        str_replace('2026-01-16 08:00:00', '16/01/2026', TUMBUH_2),
        str_replace(',1,133.50', ',500,133.50', TUMBUH_2),
        'G9,K04',
    ))->assertOk();

    expect($r->json())->toMatchArray(['total' => 5, 'baru' => 1, 'galat' => 4])
        ->and(array_column($r->json('daftar'), 'baris'))->toBe([3, 4, 5, 6])
        ->and($r->json('daftar.0.pesan'))->toContain('bobot_rata_rata_sampel_g')->toContain('angka')
        ->and($r->json('daftar.1.pesan'))->toContain('tanggal_waktu')
        ->and($r->json('daftar.2.pesan'))->toContain('120');
});

test('berkas lingkungan meminta berkas pertumbuhan lebih dulu', function () {
    $r = unggah(csv(KEPALA_AIR, AIR_1))->assertOk();
    expect($r->json('galat'))->toBe(1)->and($r->json('daftar.0.pesan'))->toContain('berkas pertumbuhan');
});

test('kolom yang kurang dan berkas kosong ditolak dengan pesan jelas', function () {
    expect(unggah("kolam_id,tanggal\nK04,x\n")->assertUnprocessable()->json('message'))->toContain('Kolom');
    expect(unggah(csv(KEPALA_TUMBUH))->assertUnprocessable()->json('message'))->toContain('tidak berisi data');
    $this->postJson('/api/impor')->assertUnprocessable()->assertJsonPath('errors.berkas.0', 'Pilih berkas CSV lebih dulu.');
});

test('kode milik kolam simulasi tidak ditimpa', function () {
    $r = unggah(csv(KEPALA_TUMBUH, str_replace('K04', 'C07', TUMBUH_1)));
    expect($r->json('galat'))->toBe(1)->and($r->json('daftar.0.pesan'))->toContain('kolam simulasi');
});

test('kolam hasil unggahan tidak bisa disimulasikan agar datanya tidak tertimpa', function () {
    unggah(csv(KEPALA_TUMBUH, TUMBUH_1));
    $id = DB::table('kolams')->where('kode', 'K04')->value('id');
    $awal = jumlahBaris();

    foreach (['simulasi/tick', 'simulasi/auto-pilot/start', 'reset', 'siklus/next'] as $aksi) {
        expect($this->postJson("/api/kolam/{$id}/{$aksi}")->assertUnprocessable()->json('message'))->toContain('unggahan');
    }
    expect(jumlahBaris())->toBe($awal)
        ->and($this->getJson("/api/kolam/{$id}")->json('kolam.hasil_unggahan'))->toBeTrue()
        ->and(collect($this->getJson('/api/kolam')->json())->pluck('hasil_unggahan', 'kode')->all())->toBe(['K04' => true, 'C07' => false]);
});

test('kedua berkas kelompok masuk utuh dan jumlah query tidak mengikuti jumlah baris', function () {
    $folder = base_path('Docs/Modelling/01_Data/bersih/');
    DB::enableQueryLog();
    $t = unggah(file_get_contents($folder.'growth_management_lele_sandbox_v5_cleaned.csv'));
    $a = unggah(file_get_contents($folder.'environment_lele_sandbox_v5_cleaned.csv'));
    $query = count(DB::getQueryLog());
    DB::disableQueryLog();

    // Empat baris K04-S15 tanggal 2029-11-28 memakai umur 85 hari, tidak cocok dengan tanggal tebar siklusnya.
    expect($t->json())->toMatchArray(['total' => 350, 'baru' => 350, 'galat' => 0, 'konflik' => 0])
        ->and($a->json())->toMatchArray(['total' => 8520, 'baru' => 8516, 'galat' => 0, 'konflik' => 4])
        ->and(array_column($a->json('daftar'), 'baris'))->toBe([4106, 4107, 4108, 4109])
        ->and(DB::table('siklus_kolams')->where('status', 'aktif')->whereIn('kolam_id', DB::table('kolams')->whereIn('kode', ['K04', 'K05'])->pluck('id'))->count())->toBe(2)
        ->and($query)->toBeLessThan(700);
});
