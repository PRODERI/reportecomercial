<?php

use App\Livewire\Dashboard\Afiliacion\Afiliados;
use App\Livewire\Dashboard\Afiliacion\Asociados;
use App\Livewire\Dashboard\Cola\Index as ColaIndex;
use App\Livewire\Dashboard\Credenciales\Index as CredencialesIndex;
use App\Livewire\Dashboard\Facebook\Campanas as FacebookCampanas;
use App\Livewire\Dashboard\Facebook\Detalle as FacebookDetalle;
use App\Livewire\Dashboard\Facebook\Eventos as FacebookEventos;
use App\Livewire\Dashboard\Facebook\Pagina as FacebookPagina;
use App\Livewire\Dashboard\Facebook\Resumen as FacebookResumen;
use App\Livewire\Dashboard\Ga4\Resumen as Ga4Resumen;
use App\Livewire\Dashboard\Ga4\TopPaginas;
use App\Livewire\Dashboard\Landing;
use App\Livewire\Dashboard\Mailjet\Campana as MailjetCampana;
use App\Livewire\Dashboard\Mailjet\Campanas as MailjetCampanas;
use App\Livewire\Dashboard\Users\Index as UsersIndex;
use App\Livewire\Dashboard\Ventas\CrucePagos;
use App\Livewire\Dashboard\Ventas\PagosAcoficum;
use App\Livewire\Dashboard\Ventas\RendimientoComercial;
use App\Livewire\Dashboard\Ventas\Vendedores;
use Illuminate\Support\Facades\Route;

// La página principal es el login (registro público deshabilitado, ver
// config/fortify.php): un usuario ya autenticado que visite '/' va directo
// al dashboard en vez de ver el formulario de login de nuevo.
Route::get('/', fn () => auth()->check() ? redirect()->route('dashboard') : redirect()->route('login'))->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', Landing::class)->name('dashboard');

    Route::get('facebook/resumen', FacebookResumen::class)->name('facebook.resumen');
    Route::get('facebook/detalle', FacebookDetalle::class)->name('facebook.detalle');
    Route::get('facebook/campanas', FacebookCampanas::class)->name('facebook.campanas');
    Route::get('facebook/eventos', FacebookEventos::class)->name('facebook.eventos');
    Route::get('facebook/pagina', FacebookPagina::class)->name('facebook.pagina');

    Route::get('ga4/resumen', Ga4Resumen::class)->name('ga4.resumen');
    Route::get('ga4/top-paginas', TopPaginas::class)->name('ga4.top-paginas');

    Route::get('mailjet/campanas', MailjetCampanas::class)->name('mailjet.campanas');
    Route::get('mailjet/campanas/{campana}', MailjetCampana::class)->whereNumber('campana')->name('mailjet.campana');

    Route::get('ventas/rendimiento-comercial', RendimientoComercial::class)->name('ventas.rendimiento-comercial');
    Route::get('ventas/vendedores', Vendedores::class)->name('ventas.vendedores');
    Route::get('ventas/pagos-acoficum', PagosAcoficum::class)->name('ventas.pagos-acoficum');
    Route::get('ventas/cruce-pagos', CrucePagos::class)->name('ventas.cruce-pagos');
    // Análisis del formulario de afiliación de acoficum.org (solo agregados, sin datos personales).
    Route::get('acoficum/afiliados', Afiliados::class)->name('acoficum.afiliados');
    Route::get('acoficum/asociados', Asociados::class)->name('acoficum.asociados');
    // Proderi: mismos componentes que Acoficum; el default `source` de la ruta
    // decide qué fuente (y por tanto qué snapshots) leen.
    Route::get('proderi/facebook/resumen', FacebookResumen::class)->defaults('source', 'facebook_proderi')->name('proderi.facebook.resumen');
    Route::get('proderi/facebook/detalle', FacebookDetalle::class)->defaults('source', 'facebook_proderi')->name('proderi.facebook.detalle');
    Route::get('proderi/facebook/campanas', FacebookCampanas::class)->defaults('source', 'facebook_proderi')->name('proderi.facebook.campanas');
    Route::get('proderi/facebook/eventos', FacebookEventos::class)->defaults('source', 'facebook_proderi')->name('proderi.facebook.eventos');
    Route::get('proderi/facebook/pagina', FacebookPagina::class)->defaults('source', 'facebook_proderi')->name('proderi.facebook.pagina');
    Route::get('proderi/ga4/resumen', Ga4Resumen::class)->defaults('source', 'ga4_proderi')->name('proderi.ga4.resumen');
    Route::get('proderi/ga4/top-paginas', TopPaginas::class)->defaults('source', 'ga4_proderi')->name('proderi.ga4.top-paginas');
    Route::get('ventas/rendimiento-proderi', RendimientoComercial::class)->defaults('source', 'crm_proderi')->name('ventas.rendimiento-proderi');
    Route::get('ventas/vendedores-proderi', Vendedores::class)->defaults('source', 'crm_proderi')->name('ventas.vendedores-proderi');

    // Solo admin: gestión de usuarios (registro público deshabilitado, ver
    // config/fortify.php). El propio componente además valida
    // auth()->user()->isAdmin() por si alguien navega directo a la URL.
    Route::middleware('can:admin')->group(function () {
        Route::get('usuarios', UsersIndex::class)->name('users.index');

        // Credenciales de las fuentes (tokens que caducan, ids, service
        // account de GA4). Pisan a .env sin pasar por SSH ni config:cache.
        Route::get('configuracion/credenciales', CredencialesIndex::class)->name('credentials.index');

        // Cola de actualización: qué fuentes se están refrescando, historial y trabajos fallidos.
        Route::get('administracion/cola', ColaIndex::class)->name('queue.index');
    });
});

require __DIR__.'/settings.php';
