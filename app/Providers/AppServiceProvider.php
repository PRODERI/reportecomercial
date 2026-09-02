<?php

namespace App\Providers;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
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

        // Único gate de autorización del proyecto (2 roles: admin/lector,
        // ver CLAUDE.md sección 0): protege la ruta de gestión de usuarios,
        // la única funcionalidad restringida — el resto del dashboard lo ve
        // cualquier usuario autenticado por igual.
        Gate::define('admin', fn (User $user) => $user->isAdmin());

        // HTTPS obligatorio en producción (Fase 4, sección "Seguridad" del
        // CLAUDE.md): fuerza que todas las URLs generadas (rutas, assets)
        // usen https, como respaldo por si el VPS/hosting no lo hace ya a
        // nivel de servidor (ej. redirect en Nginx).
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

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
