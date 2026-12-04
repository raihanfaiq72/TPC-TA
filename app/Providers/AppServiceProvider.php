<?php

namespace App\Providers;

use App\Services\HargaPasarService;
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
