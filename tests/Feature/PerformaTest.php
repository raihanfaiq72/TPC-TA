<?php

use App\Http\Controllers\Api\PakanController;
use App\Models\Ikan;
use App\Models\IkanLogHarian;
use App\Models\Kolam;
use App\Models\LogPakan;
use App\Services\HargaPasarService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(fn () => $this->seed(DatabaseSeeder::class));

function hitungQuery(Closure $aksi): int
{
    $jumlah = 0;
    $aktif = true;
    DB::listen(function () use (&$jumlah, &$aktif): void {
        $jumlah += $aktif ? 1 : 0;
    });
    $aksi();
    $aktif = false;

    return $jumlah;
}

function buatKolam(string $kode, int $jumlah): int
{
    return test()->postJson('/api/kolam', [
        'kode' => $kode, 'nama' => $kode, 'panjang_m' => 4, 'lebar_m' => 3, 'tinggi_air_m' => 1.2,
        'jumlah_ikan_awal' => $jumlah, 'bobot_awal_rata_g' => 5, 'bobot_awal_sd_g' => 0.1, 'panjang_awal_rata_cm' => 5,
        'bobot_target_panen_g' => 5000, 'waktu_mulai' => '2026-09-01 06:00:00', 'kecepatan_waktu' => 0.0001,
    ])->assertCreated()->json('id');
}

test('jumlah query simulasi satu hari tidak bertambah menurut jumlah ikan', function () {
    config(['sandbox.ikan.peluang_mati_dasar' => 0.0]);
    $jalankan = function (int $id): int {
        mt_srand(5);

        return hitungQuery(fn () => $this->postJson("/api/kolam/{$id}/simulasi/tick", ['menit' => 1440])
            ->assertOk()->assertJsonPath('menit_dijalankan', 1440));
    };

    $kecil = $jalankan(buatKolam('Q1', 200));
    $besar = $jalankan(buatKolam('Q2', 800));

    // Yang boleh berbeda hanya perpindahan zona yang acak dan potongan 500 baris.
    // Satu query per ikan per hari saja sudah menambah 600.
    expect(abs($besar - $kecil))->toBeLessThan(30)
        ->and($besar)->toBeLessThan(144 * 32);
});

test('jumlah query ringkasan beranda tetap berapa pun jumlah kolamnya', function () {
    $hitung = fn (): int => hitungQuery(fn () => $this->getJson('/api/kolam/ringkasan')->assertOk());
    $sedikit = $hitung();
    foreach (range(1, 8) as $i) {
        kolamUji([], ['kode' => "R{$i}"]);
    }

    expect($hitung())->toBe($sedikit)->and($sedikit)->toBeLessThanOrEqual(12);
});

test('ringkasan beranda memuat status yang sama dengan detail dan peringatan baru', function () {
    $kolam = Kolam::query()->where('kode', 'C07')->firstOrFail();
    $status = $this->getJson("/api/kolam/{$kolam->id}")->json('status_panen');
    $baris = collect($this->getJson('/api/kolam/ringkasan')->json('kolam'))->firstWhere('id', $kolam->id);

    expect($baris['status_panen']['status'])->toBe($status['status'])
        ->and($baris['status_panen']['alasan'])->toBe($status['alasan'])
        ->and($baris)->toHaveKeys(['nama', 'kode', 'foto_url', 'alert_baru']);
});

test('satu UPDATE pakan memberi hasil sama dengan rumus per ikan', function () {
    $id = buatKolam('P1', 30);
    $acak = Ikan::query()->where('kolam_id', $id)->orderBy('id')->get();
    foreach ($acak as $i => $ikan) {
        $ikan->update(['bobot_g' => 3 + $i * 2.7, 'isi_lambung_persen' => ($i * 37) % 101, 'hari_pakan_g' => $i * 0.1]);
    }
    $ikan = Ikan::query()->where('kolam_id', $id)->orderBy('id')->get();
    $kolam = Kolam::query()->findOrFail($id);
    $biomassa = $ikan->sum('bobot_g');
    $jumlah = $biomassa * $kolam->dosis_harian_persen / 100 * 33.33 / 100;
    $k = (float) config('sandbox.ikan.kapasitas_lambung_bobot');
    $dimakan = 0.0;
    $harapan = $ikan->map(function (Ikan $x) use ($jumlah, $biomassa, $k, &$dimakan): array {
        $kapasitas = $k * $x->bobot_g;
        $isi = $x->isi_lambung_persen / 100 * $kapasitas;
        $masuk = min($jumlah * $x->bobot_g / $biomassa, max(0, $kapasitas - $isi));
        $dimakan += $masuk;

        return [min(100, ($isi + $masuk) / $kapasitas * 100), $x->hari_pakan_g + $masuk];
    });

    app(PakanController::class)->jalankanJadwal($id, '2026-09-01 07:00:00');

    Ikan::query()->where('kolam_id', $id)->orderBy('id')->get()->each(function (Ikan $x, int $i) use ($harapan): void {
        expect($x->isi_lambung_persen)->toEqualWithDelta($harapan[$i][0], 0.01)
            ->and($x->hari_pakan_g)->toEqualWithDelta($harapan[$i][1], 0.001);
    });
    $sisa = DB::table('keadaan_zonas')->where('kolam_id', $id)->sum('sisa_pakan_g');
    expect((float) $sisa)->toEqualWithDelta($jumlah - $dimakan, 0.001)
        ->and(LogPakan::query()->where('kolam_id', $id)->value('jumlah_g'))->toEqualWithDelta($jumlah, 0.01);
});

test('proses harian menulis log dan ikan dengan nilai sama, dan bangkai menambah amonia', function () {
    $id = buatKolam('H1', 40);
    config(['sandbox.ikan.peluang_mati_dasar' => 0.5]);
    mt_srand(3);
    $this->postJson("/api/kolam/{$id}/simulasi/tick", ['menit' => 18 * 60])->assertOk();

    $beda = DB::table('ikans as i')->join('ikan_log_harians as l', 'l.ikan_id', '=', 'i.id')
        ->where('i.kolam_id', $id)
        ->selectRaw('COUNT(*) AS n, MAX(ABS(i.bobot_g - l.bobot_g)) AS bobot, MAX(ABS(i.stres - l.stres)) AS stres')->first();
    $mati = Ikan::query()->where('kolam_id', $id)->where('status', 'mati');
    $volume = Kolam::query()->findOrFail($id)->volume_air_m3;
    $tambahan = config('sandbox.lingkungan.amonia_dari_bangkai') * $mati->sum('bobot_g') / $volume;

    expect((int) $beda->n)->toBe(40)
        ->and((float) $beda->bobot)->toBeLessThan(0.001)
        ->and((float) $beda->stres)->toBeLessThan(0.01)
        ->and($mati->count())->toBeGreaterThan(5)
        ->and((float) DB::table('keadaan_zonas')->where('kolam_id', $id)->min('amonia_asli'))->toBeGreaterThan($tambahan * 0.9);
});

test('riwayat ikan dihitung di basis data dengan bentuk JSON yang sama', function () {
    $id = buatKolam('W1', 4);
    $ikan = Ikan::query()->where('kolam_id', $id)->orderBy('id')->get();
    foreach ($ikan as $i => $x) {
        foreach ([0, 1] as $h) {
            IkanLogHarian::query()->create(['ikan_id' => $x->id, 'tanggal_sandbox' => $h === 0 ? '2026-09-01' : '2026-09-02',
                'bobot_g' => 10 + $i + $h, 'panjang_cm' => 5, 'sgr_hari_persen' => 1, 'jam_di_atas' => 12, 'jam_di_bawah' => 12, 'suhu_terpapar' => 28,
                'ph_terpapar' => 7, 'do_terpapar' => 5, 'amonia_terpapar' => 0, 'pakan_dimakan_g' => 1, 'faktor_ransum' => 1, 'stres' => $i]);
        }
    }
    $ikan[3]->update(['status' => 'mati', 'tanggal_mati' => '2026-09-02', 'penyebab_mati' => 'kanibalisme']);

    $this->getJson("/api/kolam/{$id}/ikan/riwayat")->assertExactJson([
        'riwayat' => [
            ['tanggal' => '2026-09-01', 'bobot_rata_g' => 11.5, 'biomassa_g' => 46, 'stres_rata' => 1.5, 'jumlah_mati' => 0, 'penyebab_mati' => []],
            ['tanggal' => '2026-09-02', 'bobot_rata_g' => 12.5, 'biomassa_g' => 50, 'stres_rata' => 1.5, 'jumlah_mati' => 1, 'penyebab_mati' => [['penyebab' => 'kanibalisme', 'jumlah' => 1]]],
        ],
        'kematian' => [['penyebab' => 'kanibalisme', 'jumlah' => 1]],
    ]);
});

test('daftar ikan untuk layar dibatasi 60 ekor, ringkasan dari seluruh populasi, sisanya lewat halaman', function () {
    $id = buatKolam('D1', 130);
    Ikan::query()->where('kolam_id', $id)->orderByDesc('id')->limit(10)->get()->each->update(['bobot_g' => 500]);
    $r = $this->getJson("/api/kolam/{$id}/ikan")->assertOk()->assertJsonCount(60, 'ikan')->assertJsonPath('ringkasan.jumlah_hidup', 130);

    expect($r->json('ringkasan.bobot_rata_hidup_g'))->toEqualWithDelta((120 * 5 + 10 * 500) / 130, 0.01)
        ->and(array_keys($r->json('ikan.0')))->not->toContain('hari_sum_suhu', 'faktor_genetik');
    $this->getJson("/api/kolam/{$id}/ikan/daftar?halaman=3")->assertOk()->assertJsonPath('total', 130)->assertJsonCount(30, 'data');
    $this->getJson("/api/kolam/{$id}/ikan/daftar?status=mati")->assertOk()->assertJsonPath('total', 0);
});

test('harga diambil dengan limit, bukan seluruh seri', function () {
    foreach (range(0, 99) as $i) {
        DB::table('harga_pasars')->insert(['tanggal' => date('Y-m-d', strtotime("2026-01-01 +{$i} day")), 'komoditas' => 'Ikan Lele',
            'level_harga' => 'eceran pasar', 'wilayah' => 'DKI Jakarta', 'harga_rp' => 30000 + $i, 'sumber' => 'uji', 'diambil_pada' => now()]);
    }
    $harga = app(HargaPasarService::class);
    $harga->segarkanCache();
    $sql = [];
    DB::listen(function ($q) use (&$sql): void {
        $sql[] = $q->sql;
    });

    expect($harga->nTerakhirSampai('2026-02-10', 3))->toBe([30038.0, 30039.0, 30040.0])
        ->and($harga->terakhirSampai('2025-01-01'))->toBeNull()
        ->and($harga->terakhir()['harga_rp'])->toBe(30099.0)
        ->and($harga->pertama()['tanggal'])->toBe('2026-01-01')
        ->and(collect($sql)->filter(fn ($s) => str_starts_with($s, 'select "tanggal"'))->every(fn ($s) => str_contains($s, 'limit')))->toBeTrue();
});
