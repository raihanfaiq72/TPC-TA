<?php

use App\Models\Kolam;
use App\Models\PembacaanSensor;
use Database\Seeders\AturanAmbangSeeder;
use Database\Seeders\JenisPakanSeeder;
use Database\Seeders\JenisPerangkatSeeder;

/**
 * Kolam dengan siklus aktif, perangkat, dan riwayat timbang. Dibuat lewat API
 * supaya keadaannya sama dengan kolam milik pengguna.
 *
 * @param  array<string, float>  $sampling  tanggal => bobot rata-rata (g)
 * @param  array<string, mixed>  $opsi
 */
function kolamUji(array $sampling = [], array $opsi = []): Kolam
{
    test()->seed([JenisPerangkatSeeder::class, JenisPakanSeeder::class, AturanAmbangSeeder::class]);

    $jumlah = $opsi['jumlah'] ?? 100;
    $target = $opsi['target'] ?? 100;

    $id = test()->postJson('/api/kolam', [
        'kode' => $opsi['kode'] ?? 'UJI-'.fake()->unique()->numberBetween(1, 99999),
        'nama' => 'Kolam uji',
        'panjang_m' => 3,
        'lebar_m' => 2,
        'tinggi_air_m' => 1,
        'jumlah_ikan_awal' => $jumlah,
        'bobot_awal_rata_g' => 1.2,
        'bobot_awal_sd_g' => 0.15,
        'panjang_awal_rata_cm' => 3.5,
        'bobot_target_panen_g' => $target,
        'waktu_mulai' => $opsi['mulai'] ?? '2026-09-01 06:00:00',
    ])->assertCreated()->json('id');

    $kolam = Kolam::query()->findOrFail($id);
    $siklusId = DB::table('siklus_kolams')->where('kolam_id', $id)->value('id');

    if (isset($opsi['target_biomassa_kg'])) {
        DB::table('siklus_kolams')->where('id', $siklusId)
            ->update(['target_biomassa_kg' => $opsi['target_biomassa_kg']]);
    }

    foreach ($sampling as $tanggal => $bobot) {
        DB::table('sampling_pertumbuhans')->insert([
            'kolam_id' => $id,
            'siklus_id' => $siklusId,
            'tanggal' => $tanggal,
            'jumlah_sampel' => 20,
            'jumlah_mati' => 0,
            'bobot_total_sampel_g' => $bobot * 20,
            'panjang_rata_cm' => 12,
        ]);
    }

    // Waktu virtual dibekukan agar tes tidak bergantung pada jam nyata.
    $sekarang = $opsi['sekarang'] ?? ((array_key_last($sampling) ?? '2026-09-02').' 12:00:00');
    $kolam->update(['waktu_sandbox_sekarang' => $sekarang, 'waktu_sandbox_sinkron' => null]);

    if (isset($opsi['pakan_harian_g'])) {
        pakanHarian($kolam, $opsi['mulai'] ?? '2026-09-01', substr($sekarang, 0, 10), $opsi['pakan_harian_g']);
    }

    return $kolam->refresh();
}

/** Empat kali timbang mingguan yang berakhir pada bobot tertentu. */
function empatTimbang(float $bobotTerakhir, string $terakhir = '2026-10-22'): array
{
    $hasil = [];
    foreach ([21 => 0.4, 14 => 0.6, 7 => 0.8, 0 => 1.0] as $mundur => $rasio) {
        $hasil[date('Y-m-d', strtotime("{$terakhir} -{$mundur} days"))] = $bobotTerakhir * $rasio;
    }

    return $hasil;
}

function pakanHarian(Kolam $kolam, string $dari, string $sampai, float $gram): void
{
    $baris = [];
    for ($t = strtotime(substr($dari, 0, 10)); $t <= strtotime($sampai); $t += 86400) {
        $baris[] = [
            'kolam_id' => $kolam->id,
            'siklus_id' => DB::table('siklus_kolams')->where('kolam_id', $kolam->id)->where('status', 'aktif')->value('id'),
            'jenis_pakan_id' => DB::table('jenis_pakans')->value('id'),
            'waktu' => date('Y-m-d', $t).' 07:00:00',
            'jumlah_g' => $gram,
            'pemicu' => 'jadwal',
        ];
    }
    DB::table('log_pakans')->insert($baris);
}

function catatSensor(Kolam $kolam, string $parameter, ?float $nilai, string $waktu, string $zona = 'bawah', string $kualitas = 'normal'): void
{
    $alat = DB::table('perangkats as p')
        ->join('jenis_perangkats as j', 'j.id', '=', 'p.jenis_perangkat_id')
        ->join('zona_kolams as z', 'z.id', '=', 'p.zona_id')
        ->where('p.kolam_id', $kolam->id)->where('j.parameter', $parameter)->where('z.nama', $zona)
        ->first(['p.id', 'p.zona_id', 'j.satuan']);

    PembacaanSensor::query()->create([
        'perangkat_id' => $alat->id, 'kolam_id' => $kolam->id, 'zona_id' => $alat->zona_id,
        'parameter' => $parameter, 'nilai' => $nilai, 'satuan' => $alat->satuan,
        'waktu_ukur' => $waktu, 'waktu_diterima' => $waktu, 'kualitas_data' => $kualitas,
    ]);
}
