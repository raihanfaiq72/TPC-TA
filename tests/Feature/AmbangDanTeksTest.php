<?php

test('status tiap parameter air dikirim backend sesuai aturan_ambangs', function () {
    $kolam = kolamUji(empatTimbang(90));
    catatSensor($kolam, 'amonia', 0.3, '2026-10-22 10:00:00');
    catatSensor($kolam, 'do', 4.5, '2026-10-22 10:00:00');
    catatSensor($kolam, 'ph', 7.2, '2026-10-22 10:00:00');

    $air = collect($this->getJson("/api/kolam/{$kolam->id}/panen")->json('status_panen.air.parameter'))->keyBy('parameter');
    $terbaru = collect($this->getJson("/api/kolam/{$kolam->id}/sensor/terbaru")->json())->keyBy('parameter');

    // 0,3 ppm aman menurut aturan (< 0,5) walau antarmuka lama menyebutnya bahaya.
    expect($air['amonia']['tingkat'])->toBe('aman')
        ->and($air['do']['tingkat'])->toBe('waspada')
        ->and($air['do']['saran'])->not->toBeEmpty()
        ->and($air['ph']['tingkat'])->toBe('aman')
        ->and($air['suhu']['tingkat'])->toBeNull()
        ->and($terbaru['do']['tingkat'])->toBe('waspada')
        ->and($air['amonia']['satuan'])->toBe(DB::table('jenis_perangkats')->where('parameter', 'amonia')->value('satuan'));
});

test('tidak ada klaim persentase harga pengepul tanpa sumber', function () {
    $kolam = kolamUji(empatTimbang(90), ['pakan_harian_g' => 400]);
    $isi = $this->getJson("/api/kolam/{$kolam->id}/panen")->assertOk()->assertJsonPath('status', 'ok');

    expect($isi->getContent())->not->toContain('20–30')->not->toContain('20\u201330')
        ->and($isi->json('penjelasan.harga.arti'))->toContain('harga di tingkat pembudidaya biasanya berbeda');
});

test('ambang air dan status tidak ditulis ulang di Svelte', function () {
    $kode = '';
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('js'))) as $berkas) {
        if ($berkas->isFile() && $berkas->getExtension() === 'svelte') {
            $kode .= file_get_contents($berkas->getPathname());
        }
    }

    expect(is_file(resource_path('js/components/HarvestPlanMockup.svelte')))->toBeFalse()
        ->and(is_file(resource_path('js/components/RencanaPanen.svelte')))->toBeTrue()
        ->and($kode)->not->toMatch('/mockup/i')
        ->and($kode)->not->toMatch('/(amonia|nh3|oksigen|suhu|\bdo|\bph)\w*\s*(<=?|>=?)\s*[\d.]+/i');
});
