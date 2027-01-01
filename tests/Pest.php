<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

// API mewajibkan login. Tes akses dan autentikasi mengatur penggunanya sendiri.
pest()->beforeEach(fn () => $this->actingAs(User::factory()->create()))
    ->in(
        'Feature/AmbangDanTeksTest.php',
        'Feature/HargaPasarTest.php',
        'Feature/ImporCsvTest.php',
        'Feature/KolamBaruTest.php',
        'Feature/ModelPertumbuhanTest.php',
        'Feature/PanenRecommendationTest.php',
        'Feature/PengaturanTest.php',
        'Feature/PerformaTest.php',
        'Feature/RiwayatSiklusTest.php',
        'Feature/StatusPanenTest.php',
        'Feature/TargetBiomassaTest.php',
        'Feature/ValidasiSamplingTest.php',
        'Feature/Api/AnalisisApiTest.php',
        'Feature/Api/ExportApiTest.php',
        'Feature/Api/IkanApiTest.php',
        'Feature/Api/LingkunganApiTest.php',
        'Feature/Api/SamplingApiTest.php',
        'Feature/Api/SandboxApiTest.php',
        'Feature/Api/SensorApiTest.php',
        'Feature/Api/SimulasiApiTest.php',
    );

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}
