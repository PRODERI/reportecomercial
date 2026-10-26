# NúcleoBI — Dashboard comercial multi-fuente

Aplicación web Laravel que consolida en un solo dashboard los datos de **CRM (Krayin)**, **Google Analytics 4** y **Facebook (Marketing API + Page Insights)**, para las empresas **Acoficum** y **Proderi**. Cada fuente se reporta de forma independiente (no hay atribución cruzada ni ROAS/CAC).

## Stack

- PHP 8.3+, Laravel 13, MySQL (base `infocomercial`)
- Livewire 4 + Flux UI + Tailwind CSS (Vite) + Chart.js
- Autenticación: Laravel Fortify (2FA y passkeys) — registro público deshabilitado
- Roles: Spatie `laravel-permission` (`admin`, `lector`)
- Colas: driver `database` (worker con Supervisor) · Scheduler: refresco diario a las 06:00
- Tests: Pest/PHPUnit sobre SQLite en memoria (intencional, no cambiar a MySQL)

## Fuentes de datos

Definidas en [config/sources.php](config/sources.php); cada una es una clase que implementa `DataSourceInterface`:

| Fuente | Servicio | Empresa |
|---|---|---|
| `crm_acoficum` | `CrmAcoficumService` | Acoficum |
| `crm_proderi` | `CrmProderiService` | Proderi |
| `ga4` / `ga4_proderi` | `GoogleAnalyticsService` / `GoogleAnalyticsProderiService` | Acoficum / Proderi |
| `facebook_ads` / `facebook_proderi` | `FacebookAdsService` / `FacebookProderiService` | Acoficum / Proderi |

Cada refresh guarda una fila nueva en `data_snapshots` (histórico). Una fuente que falla no afecta a las demás. Las fuentes de Proderi con `skip_if_unconfigured` se omiten si no tienen credenciales.

## Vistas

- **Facebook:** Resumen, Detalle de campañas, Página (orgánico)
- **GA4:** Resumen, Top páginas
- **Ventas:** Rendimiento comercial (con metas mensuales configurables)
- **Administración** (solo `admin`): Usuarios (`/usuarios`) y Credenciales (`/configuracion/credenciales`)

Todas las vistas de Proderi reutilizan los mismos componentes Livewire, cambiando la fuente por defecto en la ruta.

## Instalación local

```bash
git clone <repo> && cd reportcomercial
composer install
npm ci && npm run build
cp .env.example .env
php artisan key:generate
# configurar DB_* (MySQL) y credenciales en .env
php artisan migrate --seed
php artisan serve
```

Para desarrollo con recarga: `npm run dev`.

## Configuración (`.env`)

Ver [.env.example](.env.example). Variables principales:

- **CRM:** `CRM_ACOFICUM_BASE_URL`, `CRM_ACOFICUM_API_TOKEN`, `CRM_ACOFICUM_CURRENCY` (y su equivalente `CRM_PRODERI_*`). El token se emite en Krayin con `php artisan crm:api-token <email>`.
- **GA4:** `GA4_PROPERTY_ID`, `GA4_SERVICE_ACCOUNT_PATH` (y `GA4_PRODERI_*`)
- **Facebook:** `FB_SYSTEM_USER_TOKEN`, `FB_AD_ACCOUNT_ID`, `FB_PAGE_ID` (y `FB_PRODERI_*`)
- **Activar/desactivar fuentes:** `SOURCE_<FUENTE>_ENABLED=true|false`

Las credenciales también se pueden editar desde el dashboard (**Administración → Credenciales**). Se guardan cifradas en `source_credentials` y tienen prioridad sobre `.env`, que queda como respaldo. Así rotar un token no requiere SSH, `config:cache` ni `queue:restart`.

Los Services deben leer credenciales con `SourceCredentials::get('<fuente>.<campo>')`, nunca con `config()` directo.

## Refresco de datos

- Manual: botón **Actualizar** del sidebar (throttle: 1 cada 5 min por usuario) o `php artisan sources:refresh [--from= --to=]`
- Automático: `Schedule::command('sources:refresh')->dailyAt('06:00')`

## Despliegue (VPS)

1. Nginx/Apache + PHP-FPM, HTTPS, `APP_ENV=production`, `APP_DEBUG=false`
2. `composer install --no-dev -o`, `npm ci && npm run build`, `php artisan migrate --force`
3. Supervisor manteniendo `php artisan queue:work`
4. Cron único: `* * * * * php artisan schedule:run >> /dev/null 2>&1`
5. Backup periódico de MySQL (`mysqldump`)

Tras cada deploy: `composer dump-autoload`, limpiar cachés (`php artisan optimize:clear`) y `php artisan queue:restart`.

## Agregar una fuente nueva

1. Crear `app/Services/DataSources/NuevaFuenteService.php` implementando `DataSourceInterface`.
2. Registrarla en `config/sources.php` con su flag `enabled`.
3. Añadir sus variables a `.env`, `config/services.php` y (si son editables desde la UI) a `SourceCredentials::FIELDS`.
4. Crear su componente Livewire, su vista Blade y su ruta en `routes/web.php`.

No hay que tocar el registry, los jobs ni el sidebar de las demás fuentes.

## Tests

```bash
php artisan test
```

## Notas de arquitectura

- **Nunca** guardar arrays históricos grandes en propiedades públicas de Livewire (supera el límite de payload de 1 MB). Usar métodos privados memoizados y dejar público solo el modelo `DataSnapshot`.
- Con `wire:ignore` en los `<canvas>`, los gráficos Chart.js se reconstruyen con un evento explícito (`$this->dispatch(...)`) al cambiar filtros o tras `data-refreshed`.

Documentación detallada de fases y decisiones: [CLAUDE.md](CLAUDE.md).
