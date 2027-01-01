<?php

use App\Http\Controllers\Api\SimulasiController;
use App\Models\Kolam;
use App\Models\RekomendasiPanen;
use App\Services\StatusPanenService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;

function statusPanen(Kolam $kolam): array
{
    return app(StatusPanenService::class)->evaluasi($kolam->refresh());
}

test('tanpa sampling atau target tidak valid berstatus data belum lengkap', function () {
    $kosong = kolamUji();
    $tanpaTarget = kolamUji(empatTimbang(90));
    DB::table('siklus_kolams')->where('kolam_id', $tanpaTarget->id)->update(['target_bobot_g' => 0]);

    expect(statusPanen($kosong)['status'])->toBe('data belum lengkap')
        ->and(statusPanen($kosong)['tindakan'])->toContain('8 September')
        ->and(statusPanen($tanpaTarget)['status'])->toBe('data belum lengkap')
        ->and(statusPanen($tanpaTarget)['alasan'])->toContain('arget');
});

test('batas status mengikuti config tanpa tumpang tindih', function (float $bobot, string $status) {
    expect(statusPanen(kolamUji(empatTimbang($bobot)))['status'])->toBe($status);
})->with([
    'jauh di bawah' => [78.0, 'belum siap'],
    'tepat di bawah 85%' => [84.9, 'belum siap'],
    'tepat 85%' => [85.0, 'hampir siap'],
    'tepat di bawah target' => [99.9, 'hampir siap'],
    'tepat di target' => [100.0, 'siap panen'],
    'lewat target' => [112.0, 'siap panen'],
]);

test('ambang hampir siap dibaca dari config', function () {
    config(['sandbox.rekomendasi.hampir_siap' => 0.7]);

    expect(statusPanen(kolamUji(empatTimbang(78)))['status'])->toBe('hampir siap');
});

test('target biomassa aktif yang belum terpenuhi menahan siap panen', function () {
    // 100 ekor x 110 g = 11 kg.
    expect(statusPanen(kolamUji(empatTimbang(110), ['target_biomassa_kg' => 11.5])))
        ->status->toBe('hampir siap')
        ->alasan->toContain('11,5 kg')
        ->and(statusPanen(kolamUji(empatTimbang(110), ['target_biomassa_kg' => 11.0]))['status'])->toBe('siap panen');
});

test('sampling lebih dari 10 hari virtual perlu evaluasi', function () {
    $tepat = kolamUji(empatTimbang(110), ['sekarang' => '2026-11-01 23:00:00']);
    $lewat = kolamUji(empatTimbang(110), ['sekarang' => '2026-11-02 00:30:00']);

    expect(statusPanen($tepat)['status'])->toBe('siap panen')
        ->and(statusPanen($lewat)['status'])->toBe('perlu evaluasi')
        ->and(statusPanen($lewat)['alasan'])->toContain('11 hari');
});

test('oksigen kritis menahan siap panen dan keputusan ekonomi', function () {
    $kolam = kolamUji(empatTimbang(110), ['pakan_harian_g' => 400]);
    catatSensor($kolam, 'do', 6.0, '2026-10-22 10:00:00');

    expect(statusPanen($kolam)['status'])->toBe('siap panen');

    catatSensor($kolam, 'do', 1.0, '2026-10-22 11:00:00');
    $status = statusPanen($kolam);

    expect($status['status'])->toBe('perlu evaluasi')
        ->and($status['alasan'])->toContain('1 mg/L');

    $panen = $this->getJson("/api/kolam/{$kolam->id}/panen")->assertOk();

    expect($panen->json('status'))->toBe('ditahan')
        ->and($panen->json('status_panen.status'))->toBe('perlu evaluasi')
        ->and($panen->json('keputusan'))->toBeNull()
        ->and($panen->getContent())->not->toContain('pasti');
});

test('pembacaan gagal dan outlier tidak dipakai untuk menilai air', function () {
    $kolam = kolamUji(empatTimbang(110));
    catatSensor($kolam, 'do', 6.0, '2026-10-22 10:00:00');
    catatSensor($kolam, 'do', 1.0, '2026-10-22 11:00:00', kualitas: 'outlier');
    catatSensor($kolam, 'do', null, '2026-10-22 11:30:00', kualitas: 'gagal');

    expect(statusPanen($kolam)['status'])->toBe('siap panen');
});

test('air kritis di salah satu zona saja sudah menahan status', function () {
    $kolam = kolamUji(empatTimbang(110));
    catatSensor($kolam, 'do', 2.0, '2026-10-22 10:00:00', 'bawah');
    catatSensor($kolam, 'do', 7.0, '2026-10-22 11:00:00', 'atas');

    expect(statusPanen($kolam)['status'])->toBe('perlu evaluasi');
});

test('membuka halaman tidak mengubah data apa pun', function () {
    $kolam = kolamUji(empatTimbang(78), ['pakan_harian_g' => 400]);
    $kolam->update(['waktu_sandbox_sinkron' => Carbon::now()->subHour()]);

    $tabel = ['kolams', 'siklus_kolams', 'sampling_pertumbuhans', 'log_pakans', 'rekomendasi_panens', 'alerts', 'ikans'];
    $potret = fn (): array => array_map(fn (string $t) => DB::table($t)->get()->toArray(), $tabel);
    $sebelum = $potret();

    foreach (['', '/panen', '/rekomendasi', '/simulasi', '/sampling', '/ikan', '/ikan/riwayat', '/alert',
        '/validasi', '/siklus', '/sensor/terbaru', '/sensor/grafik', '/sampel', '/lingkungan'] as $jalur) {
        $this->getJson("/api/kolam/{$kolam->id}{$jalur}")->assertOk();
    }
    $this->getJson('/api/kolam')->assertOk();

    expect($potret())->toEqual($sebelum);
});

test('waktu virtual pada GET simulasi tetap berjalan walau tidak disimpan', function () {
    $kolam = kolamUji();
    Carbon::setTestNow('2026-12-10 08:00:00');
    $kolam->update(['waktu_sandbox_sekarang' => '2026-09-02 12:00:00', 'waktu_sandbox_sinkron' => Carbon::now()]);
    Carbon::setTestNow('2026-12-10 09:30:00');

    $waktu = $this->getJson("/api/kolam/{$kolam->id}/simulasi")->assertOk()->json('kolam.waktu_sandbox_sekarang');

    expect(Carbon::parse($waktu)->format('Y-m-d H:i'))->toBe('2026-09-02 13:30')
        ->and(Kolam::query()->find($kolam->id)->waktu_sandbox_sekarang->format('H:i'))->toBe('12:00');
});

test('status sama persis di daftar, detail, rekomendasi, panen, sampling, dan CLI', function (float $bobot, ?float $do, string $status) {
    $kolam = kolamUji(empatTimbang($bobot), ['pakan_harian_g' => 400]);
    if ($do !== null) {
        catatSensor($kolam, 'do', $do, '2026-10-22 11:00:00');
    }
    $url = "/api/kolam/{$kolam->id}";

    $daftar = collect($this->getJson('/api/kolam')->json())->firstWhere('id', $kolam->id);
    Artisan::call('panen:rekomendasi', ['kolam' => $kolam->id]);

    expect($daftar['status_panen']['status'])->toBe($status)
        ->and($this->getJson($url)->json('status_panen.status'))->toBe($status)
        ->and($this->getJson("{$url}/rekomendasi")->json('status'))->toBe($status)
        ->and($this->getJson("{$url}/panen")->json('status_panen.status'))->toBe($status)
        ->and(Artisan::output())->toContain('Status              : '.strtoupper($status))
        ->and($daftar['status_panen']['alasan'])
        ->toBe($this->getJson("{$url}/panen")->json('status_panen.alasan'));
})->with([
    [78.0, null, 'belum siap'],
    [90.0, 6.0, 'hampir siap'],
    [110.0, 6.0, 'siap panen'],
    [110.0, 1.0, 'perlu evaluasi'],
]);

test('kolam 78 dari 100 g tetap belum siap setelah halaman detail dibuka', function () {
    $kolam = kolamUji(empatTimbang(78), ['pakan_harian_g' => 400]);
    $url = "/api/kolam/{$kolam->id}";
    $sebelum = $this->getJson("{$url}/rekomendasi")->json();

    $this->getJson("{$url}/panen")->assertOk();

    expect($this->getJson("{$url}/rekomendasi")->json())->toEqual($sebelum)
        ->and($sebelum['status'])->toBe('belum siap');
});

test('rekomendasi disimpan saat sampling dicatat dan saat hari virtual berganti', function () {
    $kolam = kolamUji(array_slice(empatTimbang(80), 0, 3), ['pakan_harian_g' => 400, 'sekarang' => '2026-10-22 23:50:00']);
    expect(RekomendasiPanen::query()->count())->toBe(0);

    $this->postJson("/api/kolam/{$kolam->id}/sampling", [
        'tanggal' => '2026-10-22', 'jumlah_sampel' => 10,
        'bobot_total_sampel_g' => 800, 'panjang_rata_cm' => 18,
    ])->assertOk()->assertJsonPath('rekomendasi.status', 'belum siap');
    expect(RekomendasiPanen::query()->count())->toBe(1);

    $this->postJson("/api/kolam/{$kolam->id}/simulasi/tick", ['menit' => 10])->assertOk();
    $baris = RekomendasiPanen::query()->orderByDesc('id')->first();

    expect(RekomendasiPanen::query()->count())->toBe(2)
        ->and($baris->tanggal_evaluasi->toDateString())->toBe('2026-10-23')
        ->and($baris->siklus_id)->not->toBeNull()
        ->and($baris->estimasi_hari_ke_target)->not->toBeNull();

    $this->postJson("/api/kolam/{$kolam->id}/simulasi/tick", ['menit' => 10])->assertOk();
    expect(RekomendasiPanen::query()->count())->toBe(2);
});

test('jumlah query status tidak bertambah menurut jumlah kolam', function () {
    $hitung = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        app(StatusPanenService::class)->evaluasiBanyak(Kolam::query()->get());
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    kolamUji(empatTimbang(90));
    $satu = $hitung();
    foreach (range(1, 4) as $_) {
        kolamUji(empatTimbang(90));
    }

    expect($hitung())->toBe($satu)->and($satu)->toBeLessThanOrEqual(8);
});
