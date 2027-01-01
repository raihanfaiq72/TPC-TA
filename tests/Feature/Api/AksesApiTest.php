<?php

use App\Models\Kolam;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;

test('tamu hanya boleh membuka ping', function () {
    $this->getJson('/api/ping')->assertOk();

    $diperiksa = 0;
    foreach (Route::getRoutes() as $rute) {
        if (! str_starts_with($rute->uri(), 'api/') || $rute->uri() === 'api/ping') {
            continue;
        }

        $url = '/'.preg_replace('/\{\w+\}/', '1', $rute->uri());
        foreach (array_diff($rute->methods(), ['HEAD']) as $metode) {
            expect($this->json($metode, $url)->status())->toBe(401, "{$metode} {$url}");
            $diperiksa++;
        }
    }

    expect($diperiksa)->toBeGreaterThan(35);
});

test('tamu tidak bisa menghapus kolam, pengguna yang masuk bisa', function () {
    $this->actingAs(User::factory()->create());
    $kolam = kolamUji();

    auth()->logout();
    $this->deleteJson("/api/kolam/{$kolam->id}")->assertUnauthorized();
    expect(Kolam::query()->whereKey($kolam->id)->exists())->toBeTrue();

    $this->actingAs(User::factory()->create())->deleteJson("/api/kolam/{$kolam->id}")->assertOk();
});

test('semua rute api selain ping memakai sesi dan pemeriksaan CSRF', function () {
    $this->getJson('/api/ping')->assertOk(); // memuat kelompok middleware

    foreach (Route::getRoutes() as $rute) {
        if (str_starts_with($rute->uri(), 'api/') && $rute->uri() !== 'api/ping') {
            expect(app('router')->gatherRouteMiddleware($rute))->toContain(StartSession::class, PreventRequestForgery::class);
        }
    }
});
