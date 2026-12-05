<?php

use App\Services\HargaPasarService;
use App\Services\PrakiraanHargaService;
use App\Support\ModelPanen;

/**
 * Menguji alur refresh harga: penyimpanan, pemakaian data baru oleh model,
 * pencatatan prakiraan, dan penilaiannya.
 */
function isiHarga(array $baris): void
{
    foreach ($baris as $tanggal => $harga) {
        DB::table('harga_pasars')->insert([
            'tanggal' => $tanggal,
            'harga_rp' => $harga,
            'komoditas' => 'Ikan Lele',
            'level_harga' => 'eceran pasar',
            'wilayah' => 'DKI Jakarta',
            'satuan' => 'Rp/kg',
            'sumber' => 'Info Pangan Jakarta',
            'diambil_pada' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}

function seriHarga(int $jumlah = 30, float $harga = 30000.0, string $sampai = '2026-12-05'): array
{
    $akhir = Illuminate\Support\Carbon::parse($sampai);
    $baris = [];
    for ($i = $jumlah - 1; $i >= 0; $i--) {
        $baris[$akhir->copy()->subDays($i)->toDateString()] = $harga;
    }

    return $baris;
}

beforeEach(function () {
    $this->model = ModelPanen::dariBerkas(
        dirname(__DIR__, 2).'/storage/app/modelling/parameter_model.json'
    );
});

test('harga dibaca dari basis data, bukan dari CSV', function () {
    isiHarga(seriHarga(30, 32000.0, '2026-12-05'));

    $harga = new HargaPasarService(null, 30, 3);

    expect($harga->tanggalTerakhir())->toBe('2026-12-05')
        ->and($harga->terakhir()['harga_rp'])->toBe(32000.0)
        ->and($harga->nTerakhir())->toHaveCount(30)
        ->and($harga->jumlahHari())->toBe(30);
});

test('data baru otomatis menggeser rata-rata bergerak', function () {
    isiHarga(seriHarga(30, 30000.0, '2026-12-04'));

    $sebelum = new HargaPasarService(null, 30, 3);
    $rataSebelum = array_sum($sebelum->nTerakhir()) / 30;

    // Harga baru jauh lebih tinggi.
    isiHarga(['2026-12-05' => 40000.0]);

    $sesudah = new HargaPasarService(null, 30, 3);
    $rataSesudah = array_sum($sesudah->nTerakhir()) / 30;

    expect($rataSesudah)->toBeGreaterThan($rataSebelum)
        ->and($sesudah->tanggalTerakhir())->toBe('2026-12-05');
});

test('kesegaran data dihitung dari tanggal terakhir', function () {
    isiHarga(seriHarga(30, 30000.0, now()->toDateString()));

    $harga = new HargaPasarService(null, 30, 3);

    expect($harga->segar())->toBeTrue()
        ->and($harga->umurHari())->toBe(0)
        ->and($harga->ringkasan()['segar'])->toBeTrue();
});

test('data lama ditandai tidak segar', function () {
    isiHarga(seriHarga(30, 30000.0, now()->subDays(10)->toDateString()));

    $harga = new HargaPasarService(null, 30, 3);

    expect($harga->segar())->toBeFalse()
        ->and($harga->umurHari())->toBe(10);
});

test('model memakai batas data terakhir yang diberikan, bukan yang dibekukan', function () {
    $seri = array_fill(0, 30, 31000.0);

    // Data terakhir 2026-12-05, target 7 hari ke depan masih dalam horizon 45.
    $hasil = $this->model->prakiraanHarga($seri, '2026-12-05', 7, '2026-12-05');

    expect($hasil['sumber'])->toBe('prakiraan')
        ->and($hasil['batas_bawah_rp'])->not->toBeNull()
        ->and($hasil['batas_atas_rp'])->not->toBeNull();
});

test('target terlalu jauh melewati data memakai skenario musiman', function () {
    $seri = array_fill(0, 30, 31000.0);

    // 60 hari setelah data terakhir: di luar horizon kalibrasi 45 hari.
    $hasil = $this->model->prakiraanHarga($seri, '2026-12-05', 60, '2026-12-05');

    expect($hasil['sumber'])->toBe('skenario_pola_musiman')
        ->and($hasil['batas_bawah_rp'])->toBeNull();
});

test('prakiraan harian dicatat untuk setiap horizon', function () {
    isiHarga(seriHarga(30, 31000.0, '2026-12-05'));

    $harga = new HargaPasarService(null, 30, 3);
    $layanan = new PrakiraanHargaService($this->model, $harga, 45, 20);

    $hasil = $layanan->catatHarian();

    expect($hasil['dicatat'])->toBe(45)
        ->and($hasil['dilewati'])->toBe(0)
        ->and(DB::table('prakiraan_harga_logs')->count())->toBe(45);
});

test('pencatatan bersifat idempoten', function () {
    isiHarga(seriHarga(30, 31000.0, '2026-12-05'));

    $harga = new HargaPasarService(null, 30, 3);
    $layanan = new PrakiraanHargaService($this->model, $harga, 45, 20);

    $layanan->catatHarian();
    $layanan->catatHarian();

    expect(DB::table('prakiraan_harga_logs')->count())->toBe(45);
});

test('prakiraan dinilai setelah harga aktual tersedia', function () {
    isiHarga(seriHarga(30, 31000.0, '2026-12-05'));

    $harga = new HargaPasarService(null, 30, 3);
    $layanan = new PrakiraanHargaService($this->model, $harga, 45, 20);
    $layanan->catatHarian();

    // Harga aktual untuk tanggal target tersedia, tetapi masa depannya belum lewat.
    // Penilaian hanya mengisi yang tanggal targetnya <= hari ini.
    $dinilai = $layanan->nilai();

    expect($dinilai['dinilai'])->toBe(0)
        ->and($dinilai['menunggu'])->toBe(45);
});

test('penilaian mengisi galat dan status rentang', function () {
    // Data acuan historis, lalu harga aktual yang sudah terjadi.
    $seri = seriHarga(30, 31000.0, '2026-11-01');
    isiHarga($seri);

    // Harga aktual untuk 1-5 hari setelah acuan.
    foreach (['2026-11-02' => 31200.0, '2026-11-03' => 30900.0,
        '2026-11-04' => 31100.0, '2026-11-05' => 31300.0,
        '2026-11-06' => 31050.0] as $tanggal => $harga) {
        isiHarga([$tanggal => $harga]);
    }

    $layanan = new PrakiraanHargaService(
        $this->model,
        new HargaPasarService(null, 30, 3),
        5,
        3,
    );
    $layanan->catatHarian('2026-11-01');
    $dinilai = $layanan->nilai();

    expect($dinilai['dinilai'])->toBe(5);

    $baris = DB::table('prakiraan_harga_logs')->where('horizon_hari', 1)->first();

    expect($baris->harga_aktual_rp)->not->toBeNull()
        ->and((float) $baris->ape_persen)->toBeGreaterThan(0)
        ->and($baris->dalam_rentang)->not->toBeNull();
});

test('ringkasan akurasi menyebut jumlah penilaian dan kelayakan', function () {
    $seri = seriHarga(30, 31000.0, '2026-11-01');
    isiHarga($seri);

    foreach (range(1, 10) as $i) {
        isiHarga([Illuminate\Support\Carbon::parse('2026-11-01')->addDays($i)->toDateString() => 31100.0]);
    }

    $layanan = new PrakiraanHargaService(
        $this->model,
        new HargaPasarService(null, 30, 3),
        10,
        20,
    );
    $layanan->catatHarian('2026-11-01');
    $layanan->nilai();

    $ringkas = $layanan->ringkasanAkurasi();

    expect($ringkas['jumlah_dinilai'])->toBe(10)
        ->and($ringkas['layak_dilaporkan'])->toBeFalse()  // di bawah minimum 20
        ->and($ringkas['mape_persen'])->toBeFloat()
        ->and($ringkas['per_horizon'])->toHaveCount(10);
});

test('endpoint status harga mengembalikan kesegaran dan akurasi', function () {
    isiHarga(seriHarga(30, 31000.0, now()->toDateString()));

    $this->getJson('/api/harga/status')
        ->assertOk()
        ->assertJsonPath('harga.segar', true)
        ->assertJsonStructure([
            'harga' => ['tanggal_terakhir', 'harga_terakhir_rp', 'jumlah_hari', 'umur_hari', 'segar', 'batas_segar_hari'],
            'akurasi' => ['jumlah_dinilai', 'layak_dilaporkan', 'mape_persen'],
        ]);
});
