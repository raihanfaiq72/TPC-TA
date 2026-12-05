<?php

namespace App\Providers;

use App\Services\HargaPasarService;
use App\Services\PerbaruiHargaService;
use App\Services\PrakiraanHargaService;
use App\Services\SumberHargaService;
use App\Support\ModelPanen;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(ModelPanen::class, fn (): ModelPanen => ModelPanen::dariBerkas(
            (string) config('modelling.parameter_path'),
        ));

        $this->app->singleton(HargaPasarService::class, fn (): HargaPasarService => new HargaPasarService(
            config('modelling.harga.berkas'),
            (int) config('modelling.harga.jendela_hari', 30),
            (int) config('modelling.harga.segar_maks_hari', 3),
        ));

        $this->app->singleton(SumberHargaService::class, fn (): SumberHargaService => new SumberHargaService(
            (string) config('modelling.sumber_harga.url'),
            (int) config('modelling.sumber_harga.commodity_id'),
            (int) config('modelling.sumber_harga.timeout_detik', 20),
        ));

        $this->app->singleton(PerbaruiHargaService::class, fn (): PerbaruiHargaService => new PerbaruiHargaService(
            $this->app->make(SumberHargaService::class),
            config('modelling.harga.berkas'),
            (int) config('modelling.sumber_harga.jendela_ambil_hari', 14),
            [
                'komoditas' => (string) config('modelling.harga_meta.komoditas'),
                'level_harga' => (string) config('modelling.harga_meta.level_harga'),
                'wilayah' => (string) config('modelling.harga_meta.wilayah'),
                'satuan' => 'Rp/kg',
                'sumber' => (string) config('modelling.harga_meta.sumber'),
            ],
        ));

        $this->app->singleton(PrakiraanHargaService::class, fn (): PrakiraanHargaService => new PrakiraanHargaService(
            $this->app->make(ModelPanen::class),
            $this->app->make(HargaPasarService::class),
            (int) config('modelling.prakiraan.horizon_maks', 45),
            (int) config('modelling.prakiraan.minimum_penilaian', 20),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
