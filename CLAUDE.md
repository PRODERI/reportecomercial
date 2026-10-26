# CLAUDE.md — Dashboard Modular Multi-Fuente (GA4 + CRM Acoficum + Facebook Ads)
## Versión Laravel + MySQL (reemplaza la versión Python/Flask; migrado de SQLite a MySQL el 2026-09-03)

> Documento de handoff para Claude Code. Ejecutar fase por fase, en orden. Cada fase termina con un criterio de aceptación verificable.

---

## 0. CONTEXTO DEL PROYECTO

**Cambio de arquitectura respecto a la versión anterior:** este proyecto se construye ahora en **Laravel + MySQL**, y se **despliega en un servidor en línea** (no es una app de escritorio local). Esto elimina la restricción de empaquetado tipo `.exe`/PyInstaller/NativePHP que aplicaba a la versión anterior — el usuario accede al dashboard vía navegador a una URL, como cualquier aplicación web Laravel estándar.

**Migración de base de datos (2026-09-03):** el proyecto arrancó sobre SQLite (Fases 0-6) y se migró a **MySQL** a pedido del usuario, ya con datos reales en producción (snapshots de Bitrix24/GA4/Facebook Ads, usuario admin, metas de ventas). Migración ejecutada preservando IDs vía conexión secundaria `sqlite_old` apuntando al `database/database.sqlite` original, en orden FK-safe (`roles` → `users` → `model_has_roles` → `data_snapshots` → `sales_goals`), con `FOREIGN_KEY_CHECKS=0` durante la carga. Verificado post-migración: conteos de filas coinciden, payload JSON de `data_snapshots` legible vía Eloquent, usuario admin conserva su rol, login/dashboard responden 200 contra la app ya apuntando a MySQL. **Nota importante:** `phpunit.xml` mantiene `DB_CONNECTION=sqlite` con `DB_DATABASE=:memory:` para los tests — esto es intencional (SQLite en memoria es rápido y aislado para testing) y NO debe cambiarse a MySQL; la suite de tests es independiente de la base de datos real de la aplicación.

**Objetivo:** aplicación web Laravel que consolida datos de Google Analytics 4, CRM Acoficum (Krayin) y Facebook Marketing API en un dashboard con sidebar, alojada en servidor propio, con botón de actualización manual + refresco programado diario.

**Cambio de CRM (2026-09-21 / 2026-09-22):** ACOFICUM dejó de usar **Bitrix24** y migró a **Krayin CRM** (self-hosted, proyecto `laravel-crm`), expuesto en este proyecto como la fuente `crm_acoficum` vía `CrmAcoficumService`. El conector de Bitrix24 se mantuvo temporalmente deshabilitado y el **2026-09-22 se eliminó por completo del proyecto** a pedido del usuario: la cuenta de Bitrix24 quedó inoperante ("Cuota del disco excedida", HTTP 403) y su tarjeta en el panel de inicio generaba una alerta de error permanente. Se borraron `Bitrix24Service`, su test, y las entradas de `config/sources.php`, `config/services.php`, `.env` y `.env.example`. **Toda referencia a Bitrix24 en el resto de este documento es histórica** — describe cómo se construyó el conector original, no el estado actual del código. Los snapshots históricos con `source = 'bitrix24'` siguen en `data_snapshots` (ver sección 2.1); no se muestran en ninguna vista porque el dashboard solo recorre las fuentes activas de `config/sources.php`.

**Restricciones y decisiones confirmadas:**
- Stack: **Laravel (última LTS estable) + MySQL** como base de datos (migrado de SQLite el 2026-09-03, ver nota arriba).
- Despliegue: **VPS propio** (confirmado) — configuración manual de Nginx/Apache + PHP-FPM + Supervisor (colas) + cron único (scheduler). Ver Fase 5.
- Como la app ahora es accesible por URL (no un ejecutable local), **se requiere autenticación**. El proyecto ya trae instalado el starter kit de **Laravel Fortify + Flux UI** (no Breeze) con 2FA y passkeys — se mantiene este stack en vez de migrar a Breeze, ya que está funcional y es más completo. Toda referencia a "Breeze" en este documento debe leerse como "Fortify + Flux" salvo que se indique lo contrario.
- **Roles de acceso (revisado 2026-09-02 — reemplaza la decisión original de "sin roles"):** 2 roles vía **Spatie `laravel-permission`** (a pedido explícito del usuario): `admin` y `lector`. Todos los usuarios autenticados —sin importar el rol— ven las 3 fuentes de datos completas (esa parte de la decisión original se mantiene: no hay restricciones por fuente). La única diferencia entre roles es **administrativa, no de datos**: solo `admin` puede crear usuarios nuevos (`/usuarios`, protegida con `Gate::define('admin', ...)` + middleware `can:admin`, y doblemente validada dentro del propio componente Livewire). El **registro público está deshabilitado** (`Features::registration()` removido de `config/fortify.php`) — la única forma de crear cuentas es que un admin lo haga desde `/usuarios`. La **página raíz `/` es el login**: un usuario ya autenticado que la visite es redirigido a `/dashboard`. El primer usuario `admin` lo crea `database/seeders/DatabaseSeeder.php` (credenciales fijadas directamente en el seeder desde 2026-09-03 — ya no dependen de `.env`, para que siempre cree el mismo usuario admin real del proyecto).
- Arquitectura de **fuentes de datos plug-in**: agregar o quitar una fuente debe requerir crear una clase de servicio + una línea de configuración, nunca tocar el núcleo (Controllers, Jobs, Views).
- Credenciales nunca hardcodeadas — `.env` + `config/services.php`.
- Cada fuente debe poder fallar de forma aislada sin tumbar el dashboard completo.
- **Fuera de alcance (decisión explícita del stakeholder, no técnica):** no hay atribución cruzada entre fuentes, no hay cálculo de ROAS/CAC, no hay página de "impacto en ventas" combinando marketing + CRM. Cada fuente se reporta de forma individual e independiente.

**Stack técnico:**
- Backend: Laravel 11+, PHP 8.3+
- Base de datos: MySQL (migrado de SQLite el 2026-09-03; base `infocomercial`)
- Colas/Jobs: Laravel Queue (driver `database`, sobre la misma base MySQL, para no depender de Redis si el servidor es modesto)
- Scheduler: Laravel Task Scheduling (`routes/console.php` en Laravel 11) + entrada de cron único en el servidor (`* * * * * php artisan schedule:run`)
- Autenticación: **Laravel Fortify + Flux UI** (ya instalado en el proyecto, incluye 2FA y passkeys)
- Frontend: **Livewire 3** (componentes reactivos) + Blade + Tailwind CSS (vía Vite) + Chart.js (integrado en Livewire vía eventos JS / `wire:ignore` para el canvas, ya que Chart.js no es reactivo por naturaleza)
- HTTP Client: `Illuminate\Support\Facades\Http` (built-in de Laravel) para todas las llamadas a APIs externas

---

## 1. ALCANCE DE DATOS POR FUENTE (sin cambios respecto al plan original)

### 1.1 CRM Acoficum — Krayin CRM (fuente `crm_acoficum`, reemplazó a Bitrix24 el 2026-09-21)

Krayin no trae una API REST propia para Leads (solo `api/user`) ni expone los custom fields en su `LeadResource` interno, así que el consumo **no** es contra la API de fábrica, sino contra un **endpoint de solo lectura construido a medida dentro de la instalación de Krayin**: `GET /api/reports/leads`, autenticado con Sanctum (ver `app/Http/Controllers/Api/LeadReportController.php` y `App\Console\Commands\IssueApiToken` en el repo de Krayin; el token se emite con `php artisan crm:api-token <email>`, nunca a mano).

| Parámetro de `GET /api/reports/leads` | Valor que envía `CrmAcoficumService` |
|---|---|
| `from` / `to` | Rango de fechas del refresh |
| `date_field` | `closed_at` — el criterio de negocio es "cerradas dentro del rango" |
| `stage_code` | `won` — código reservado de Krayin, estable frente a renombrar la etiqueta de la etapa en Settings > Pipelines |
| `per_page` / `page` | `200` (máximo que valida el controller) + paginación hasta agotar `meta.last_page` |

**Reglas de negocio:**
- "Ganada" = `stage_code = won`. Se filtra en el servidor de Krayin, no en PHP.
- Vendedor = `owner.id` / `owner.name` del lead.
- **Origen**: Krayin no expone un id numérico para el origen en esta API (solo el nombre), así que se usa el propio nombre como identificador — igual de estable para agrupar y ya legible para mostrar.
- **`fecha_venta` (custom field) es la fecha de negocio, no `closed_at`.** `closed_at` es cuándo cambió la etapa en el CRM, que puede no coincidir con cuándo se cobró/facturó. `Ventas/RendimientoComercial` filtra y suma por `fecha_venta`, con `fecha_cierre` como respaldo para negociaciones viejas migradas del CRM anterior que nunca la tuvieron diligenciada (así ninguna negociación ganada desaparece del reporte, solo cae al dato menos preciso disponible). Excepción deliberada: `tiempoPromedioCierre()` sí usa `fecha_cierre`, porque mide velocidad de pipeline.
- Credenciales: `CRM_ACOFICUM_BASE_URL`, `CRM_ACOFICUM_API_TOKEN`, `CRM_ACOFICUM_CURRENCY` (default `COP`).

### 1.2 Google Analytics 4 (GA4 Data API)
- Autenticación: Service Account (JSON key), acceso de lectura otorgado en Admin → Property Access Management del property GA4.
- Cliente: no existe SDK oficial de Google Analytics Data API en PHP tan maduro como el de Python — usar `google/analytics-data` (paquete PHP oficial de Google Cloud, sí existe vía `google/apiclient` o el paquete específico `google/analytics-data`) o llamar directamente al endpoint REST (`https://analyticsdata.googleapis.com/v1beta/properties/{propertyId}:runReport`) vía `Http::withToken()` con un token OAuth2 generado desde el JSON de service account (usar `google/auth` para generar el JWT/access token).
- Métricas base: `sessions`, `activeUsers`, `conversions`, `totalRevenue` (si ecommerce activo).
- Dimensiones base: `date`, `sessionDefaultChannelGroup`, `sessionSourceMedium`.

### 1.3 Facebook Marketing API (pauta) + Facebook Page Insights (orgánico)

**Importante:** esta fuente no es solo pauta publicitaria — cubre **dos APIs distintas de Facebook bajo un mismo `FacebookAdsService`** (mismo token, misma fuente en `data_snapshots`, pero lógica interna separada e independiente entre sí — si una falla, no debe tumbar la otra):

**(a) Marketing API — campañas pagadas:**
- Autenticación: **System User token** (no token de usuario personal, para evitar expiración de 60 días).
- Cliente: `facebook/php-business-sdk` (SDK oficial) o llamadas REST directas vía `Http::withToken()` a `https://graph.facebook.com/v21.0/act_{AD_ACCOUNT_ID}/insights`.
- Métricas base: `spend`, `impressions`, `clicks`, `ctr`, `cpc`, `actions` (conversiones).
- Breakdown por campaña (`campaign_name`) como mínimo.

**(b) Page Insights API — métricas orgánicas de la página (no pautadas):**
- Mismo token (System User con permiso `read_insights` sobre la página), endpoint distinto: `https://graph.facebook.com/v21.0/{FB_PAGE_ID}` (para `followers_count`) y `https://graph.facebook.com/v21.0/{FB_PAGE_ID}/insights` (para series diarias).
- Métricas base: `page_fans` (seguidores totales, serie diaria), `page_views_total` (vistas de contenido), `page_post_engagements` (interacciones: likes + comentarios + compartidos, sin pauta).
- Alimenta la vista "Facebook — Página (orgánico)" (ver `Facebook/Pagina.php` en sección 3): seguidores actuales, % de crecimiento en el rango, vistas de contenido, interacciones, tendencia de seguidores, vistas vs. interacciones por día, y detalle mensual (agregación mensual calculada en la vista, no en el Service).
- Requiere `FB_PAGE_ID` en `.env` (ya definido junto a `FB_SYSTEM_USER_TOKEN` y `FB_AD_ACCOUNT_ID`).

### 1.4 Esquema común de salida (normalizado, todas las fuentes deben mapear a esto)

Estructura equivalente al JSON anterior, ahora persistida como fila en la tabla `data_snapshots` (ver sección 2):

```json
{
  "source": "crm_acoficum | ga4 | facebook_ads",
  "extracted_at": "ISO 8601 timestamp",
  "period": {"start": "YYYY-MM-DD", "end": "YYYY-MM-DD"},
  "status": "ok | error | partial",
  "error_message": null,
  "data": { }
}
```

---

## 2. MODELO DE DATOS (MySQL / Eloquent — migrado de SQLite el 2026-09-03)

### 2.1 Migración: `data_snapshots`

Tabla única que almacena el último snapshot de cada fuente (y opcionalmente histórico si se decide conservarlo — MVP: solo el último por fuente, con `upsert`).

```php
Schema::create('data_snapshots', function (Blueprint $table) {
    $table->id();
    $table->string('source'); // 'crm_acoficum' | 'ga4' | 'facebook_ads'
    $table->timestamp('extracted_at');
    $table->string('status'); // 'ok' | 'error' | 'partial'
    $table->text('error_message')->nullable();
    $table->json('payload'); // estructura normalizada de la sección 1.4 -> "data"
    $table->timestamps();

    $table->index(['source', 'extracted_at']); // consulta rápida del último snapshot por fuente
});
```

**Nota de diseño (histórico confirmado, ver sección 6):** a diferencia del MVP original de "solo último snapshot", se conserva **una fila por cada refresh** — cada ejecución de `RefreshDataSourceJob` hace `DataSnapshot::create(...)` en vez de `updateOrCreate()`. El dashboard siempre consulta el más reciente por fuente con `DataSnapshot::where('source', $source)->latest('extracted_at')->first()`. Esto habilita análisis de tendencia futuro sin rediseñar el esquema. Monitorear el crecimiento de la tabla en MySQL (backup + posible poda de snapshots antiguos si crece demasiado — no implementado en el MVP, dejar como nota operativa).

### 2.2 Modelo `DataSnapshot`
```php
class DataSnapshot extends Model
{
    protected $fillable = ['source', 'extracted_at', 'status', 'error_message', 'payload'];
    protected $casts = [
        'extracted_at' => 'datetime',
        'payload' => 'array',
    ];

    public function scopeLatestForSource($query, string $source)
    {
        return $query->where('source', $source)->latest('extracted_at');
    }
}
```

### 2.3 Tabla de autenticación y roles
Generada automáticamente por el starter kit **Fortify + Flux** ya instalado (`users`, `sessions`, `passkeys`, columnas de 2FA). Roles vía **Spatie `laravel-permission`** (`roles`, `model_has_roles`, etc. — migración publicada `create_permission_tables`): 2 roles fijos, `admin` y `lector` (ver sección 0). `User` usa el trait `HasRoles` y expone `isAdmin(): bool`. No hay tabla de permisos granulares — solo el gate `admin` protegiendo `/usuarios`.

---

## 3. ESTRUCTURA DE CARPETAS (Laravel estándar + módulo de fuentes)

```
app/
├── Contracts/
│   └── DataSourceInterface.php      # equivalente a base_source.py
├── Services/
│   └── DataSources/
│       ├── CrmAcoficumService.php
│       ├── GoogleAnalyticsService.php
│       └── FacebookAdsService.php
├── Support/
│   └── DataSourceRegistry.php       # equivalente a registry.py — resuelve fuentes activas desde config
├── Jobs/
│   └── RefreshDataSourceJob.php     # job por fuente, para poder correr en paralelo/cola
├── Console/
│   └── Commands/
│       └── RefreshAllSources.php    # artisan command, usado por el scheduler y por el botón
├── Livewire/
│   └── Dashboard/
│       ├── Landing.php               # componente full-page, ruta '/'
│       ├── Sidebar.php               # componente persistente incluido en el layout
│       ├── RefreshButton.php         # botón + polling de estado, vive en el Sidebar
│       ├── Facebook/
│       │   ├── Resumen.php
│       │   ├── Detalle.php
│       │   └── Pagina.php
│       ├── Ga4/
│       │   ├── Resumen.php
│       │   └── TopPaginas.php
│       └── Ventas/
│           └── RendimientoComercial.php
├── Models/
│   └── DataSnapshot.php
config/
└── sources.php                       # activar/desactivar fuentes, credenciales referenciadas desde .env
database/
├── database.sqlite                   # legado, ya no usado por la app (ver migración a MySQL en sección 0); conservado como backup del histórico pre-migración
└── migrations/
routes/
├── web.php                           # rutas de los componentes Livewire full-page + auth de Fortify
└── console.php                       # Schedule::command('sources:refresh')->dailyAt('06:00')
resources/
├── views/
│   ├── components/
│   │   └── layouts/
│   │       └── dashboard.blade.php   # shell compartido: <livewire:dashboard.sidebar /> + slot de contenido
│   ├── livewire/
│   │   └── dashboard/
│   │       ├── landing.blade.php
│   │       ├── sidebar.blade.php
│   │       ├── refresh-button.blade.php
│   │       ├── facebook/
│   │       │   ├── resumen.blade.php
│   │       │   ├── detalle.blade.php
│   │       │   └── pagina.blade.php
│   │       ├── ga4/
│   │       │   ├── resumen.blade.php
│   │       │   └── top-paginas.blade.php
│   │       └── ventas/
│   │           └── rendimiento-comercial.blade.php
│   └── auth/                          # generado por Fortify + Flux (ya existente)
├── js/
│   └── charts/
│       └── chart-factory.js
tests/
├── Feature/
│   └── DataSources/
└── Unit/
```

---

## 4. FASES DE DESARROLLO

### **FASE 0 — Fundaciones**
**Tareas:**
1. ~~`composer create-project laravel/laravel dashboard-app`~~ **Ya hecho** — proyecto Laravel scaffolded con SQLite (`database/database.sqlite`), migraciones base corridas.
2. ~~Instalar Laravel Breeze~~ **Ya hecho, con starter kit distinto** — el proyecto trae instalado **Fortify + Flux UI** (2FA, passkeys, Livewire 3 + Tailwind de fábrica). Se mantiene este stack (ver sección 0). No instalar Breeze.
3. Instalar dependencias de fuentes: `composer require facebook/php-business-sdk`, evaluar `google/apiclient` o `google/analytics-data` para GA4 (validar compatibilidad con la versión de PHP del proyecto antes de fijarla).
4. `config/sources.php`:
```php
return [
    'crm_acoficum' => [
        'enabled' => env('SOURCE_CRM_ACOFICUM_ENABLED', true),
        'service' => \App\Services\DataSources\CrmAcoficumService::class,
        'refresh_schedule' => '06:00',
    ],
    'ga4' => [
        'enabled' => env('SOURCE_GA4_ENABLED', true),
        'service' => \App\Services\DataSources\GoogleAnalyticsService::class,
        'refresh_schedule' => '06:00',
    ],
    'facebook_ads' => [
        'enabled' => env('SOURCE_FACEBOOK_ADS_ENABLED', true),
        'service' => \App\Services\DataSources\FacebookAdsService::class,
        'refresh_schedule' => '06:00',
    ],
];
```
5. `.env.example` con placeholders: `CRM_ACOFICUM_BASE_URL`, `CRM_ACOFICUM_API_TOKEN`, `GA4_PROPERTY_ID`, `GA4_SERVICE_ACCOUNT_PATH`, `FB_SYSTEM_USER_TOKEN`, `FB_AD_ACCOUNT_ID`.
6. Migración de `data_snapshots` (sección 2.1).

**Criterio de aceptación:** `php artisan migrate` corre sin error, `php artisan serve` levanta la app, login (Fortify) funcional, tabla `data_snapshots` existe. Pendiente de esta fase: pasos 3-6 (dependencias de fuentes, `config/sources.php`, `.env.example`, migración `data_snapshots`) — el resto ya está completo.

**Skills/herramientas Claude Code:** `laravel-architecture-senior` (para validar la estructura de carpetas y el patrón Service Layer desde el inicio).

---

### **FASE 1 — Núcleo modular**
**Tareas:**
1. `app/Contracts/DataSourceInterface.php`:
```php
interface DataSourceInterface
{
    public function extract(string $startDate, string $endDate): array; // esquema común, sección 1.4
    public function validateConfig(): bool;
    public function sourceName(): string;
}
```
2. `app/Support/DataSourceRegistry.php`: lee `config('sources')`, filtra `enabled === true`, resuelve cada clase de servicio vía el Service Container de Laravel (`app()->make($config['service'])`), expone `getActiveSources(): Collection<DataSourceInterface>`.
3. `app/Models/DataSnapshot.php` (sección 2.2) — reemplaza `storage.py`. Usar `DataSnapshot::create([...])` (histórico: cada refresh es una fila nueva, ver sección 2.1) y el scope `latestForSource` para lecturas.
4. `routes/console.php`: `Schedule::command('sources:refresh')->dailyAt('06:00')` — reemplaza `scheduler.py`. Documentar que requiere la entrada de cron única en el servidor (`* * * * * php artisan schedule:run >> /dev/null 2>&1`), a configurar en Fase 5 según el hosting real.

**Criterio de aceptación:** con un servicio dummy que implemente `DataSourceInterface` y devuelva datos falsos, el registry lo resuelve dinámicamente, `DataSnapshot::create` persiste y `latestForSource` recupera correctamente el más reciente, y desactivar una fuente en `config/sources.php` (vía `.env`) hace que `getActiveSources()` la excluya sin tocar código.

**Skills/herramientas Claude Code:** `laravel-architecture-senior`, `data-modeling` (para validar el diseño de `data_snapshots` si se decide evolucionar a histórico en vez de solo-último-snapshot).

---

### **FASE 2 — Conectores de datos (Services)**

#### 2.1 CRM Acoficum (`app/Services/DataSources/CrmAcoficumService.php`)
- Implementa `DataSourceInterface`.
- Método público interno: `getWonLeads(string $startDate, string $endDate)` — pagina `GET /api/reports/leads` hasta agotar `meta.last_page`. Vendedores, orígenes, negociaciones y productos se derivan de esa misma respuesta, sin llamadas adicionales.
- `validateConfig()` verifica que `CRM_ACOFICUM_BASE_URL` y `CRM_ACOFICUM_API_TOKEN` estén presentes.
- Usar `Http::retry(3, 200)` (retry con backoff nativo de Laravel HTTP Client) + `timeout(30)`.
- Normalizar salida al esquema común:
```json
{
  "vendedores": [{"id": "", "nombre": "", "activo": true}],
  "negociaciones_ganadas": [{"id": "", "titulo": "", "vendedor_id": "", "valor": 0, "moneda": "", "fecha_creacion": "", "fecha_cierre": "", "origen_id": ""}],
  "productos_vendidos": [{"deal_id": "", "producto": "", "precio": 0, "cantidad": 0}],
  "origenes": [{"id": "", "nombre": ""}]
}
```

#### 2.2 Google Analytics 4 (`app/Services/DataSources/GoogleAnalyticsService.php`)
- `validateConfig()` verifica que el archivo de service account exista (`Storage::exists()`) y sea JSON válido.
- Generar access token OAuth2 a partir del service account (librería `google/auth`), llamar al endpoint REST de Data API vía `Http::withToken()`.
- Manejar rate limits con `Http::retry()`.

#### 2.3 Facebook Ads (`app/Services/DataSources/FacebookAdsService.php`)
- Usar el SDK oficial o `Http::withToken()` directo al Graph API.
- `validateConfig()` verifica token, `ad_account_id` **y `page_id`** presentes en `.env` (los tres son necesarios: el token cubre ambas APIs, pauta y orgánico).
- **Cubre ambas fuentes de datos de Facebook** (ver sección 1.3): `getCampaignInsights()` (Marketing API, pauta) y `getPageOrganicMetrics()` (Page Insights API, orgánico) — dos métodos independientes dentro del mismo Service, cada uno con su propio bloque try/catch a nivel de `extract()` si se requiere aislamiento fino entre ambos (evaluar al implementar si conviene que uno falle sin tumbar el otro, devolviendo ese sub-bloque como `null`/vacío en el payload en vez de fallar toda la fuente).
- Salida normalizada en `data`: `resumen` + `por_campana` (pauta), `pagina_organica` (orgánico: seguidores actuales, crecimiento %, vistas de contenido, interacciones, series diarias).
- Capturar excepciones específicas de OAuth (token expirado) y devolver `status: 'error'` con mensaje claro, nunca dejar que la excepción rompa el flujo del Job (ver Fase 3).

**Criterio de aceptación:** cada servicio ejecuta `extract()` de forma aislada (probar vía `php artisan tinker` o un comando de prueba dedicado), produce array válido en el esquema común, y si se simula un fallo de red, captura el error y devuelve `status: 'error'` sin excepción no controlada que tumbe el proceso.

**Skills/herramientas Claude Code:** `api-design-rest-graphql` (diseño de la capa de normalización y manejo de errores consistente entre las 3 fuentes), `laravel-security-owasp` (manejo de tokens, nunca loguearlos completos).

---

### **FASE 3 — Jobs, Comando Artisan y (opcionalmente) API**
**Tareas:**
1. `app/Jobs/RefreshDataSourceJob.php`: recibe una fuente (`DataSourceInterface`), ejecuta `extract()`, guarda vía `DataSnapshot::create()` (nueva fila por refresh, ver sección 2.1). Implementa `ShouldQueue` para poder despachar las 3 fuentes en paralelo sin bloquear la UI.
2. `app/Console/Commands/RefreshAllSources.php` (`php artisan sources:refresh`): itera `DataSourceRegistry::getActiveSources()`, despacha un `RefreshDataSourceJob` por cada una. Usado tanto por el scheduler (Fase 1) como por el botón manual del dashboard.
3. **Con Livewire, el botón "Actualizar" no necesita un endpoint HTTP/API intermedio**: el componente Livewire del sidebar (`app/Livewire/RefreshButton.php`) despacha los jobs directamente en su método `refresh()` (`dispatch(new RefreshDataSourceJob($source))` por cada fuente activa), y usa `wire:poll` para refrescar su propio estado mientras los jobs corren en background. Esto elimina la necesidad de `/api/refresh` y `/api/status` como capa separada — Livewire ES la capa de interacción.
4. **Mantener `GET /api/data` como endpoint opcional** solo si se prevé consumo externo futuro (ej. otro sistema que quiera leer los snapshots) — no es requisito para el funcionamiento del dashboard en sí, que renderiza todo vía componentes Livewire consultando `DataSnapshot` directamente. Si no hay necesidad confirmada de consumo externo, omitir esta API y simplificar el alcance.
5. Configurar `QUEUE_CONNECTION=database` en `.env`, `php artisan queue:table && php artisan migrate`. **Requiere un worker corriendo en el servidor** (`php artisan queue:work` vía Supervisor) — documentar como requisito de Fase 5.
6. Middleware `auth` en todas las rutas del dashboard (el starter kit Fortify + Flux ya provee este middleware en las rutas generadas).

**Criterio de aceptación:** `php artisan sources:refresh` ejecutado manualmente actualiza `data_snapshots`, el botón "Actualizar" del dashboard (componente Livewire) dispara el mismo flujo desde la UI sin recarga de página, muestra estado de carga mientras los jobs corren, y una fuente fallando no impide que las otras se actualicen ni tumba el componente.

**Estado (2026-09-02): completada**, salvo el punto 4 (endpoint `GET /api/data`), omitido por no haber necesidad confirmada de consumo externo — se retoma si surge ese requisito. Implementado: `RefreshDataSourceJob` (con try/catch propio como defensa adicional si un Service viola el contrato y lanza excepción, evitando que un job roto afecte a los demás en cola), `php artisan sources:refresh` con `--from`/`--to`, y `App\Livewire\Dashboard\RefreshButton` (despacha jobs, expone `$refreshing`, hace polling condicional vía `wire:poll` solo mientras hay refresh en curso, y emite el evento `data-refreshed` al terminar). Rango de fechas por defecto centralizado en `DataSourceRegistry::defaultDateRange()` (últimos 3 años) para que las vistas de Fase 6 filtren client-side sobre el payload ya cacheado. Cubierto con tests en `tests/Feature/Jobs`, `tests/Feature/Console` y `tests/Feature/Livewire` (job persiste `ok`/`error` correctamente y no tumba el flujo si una fuente falla; comando despacha solo fuentes activas; componente Livewire completa su ciclo refresh → checkStatus → evento).

**Skills/herramientas Claude Code:** `laravel-architecture-senior`, `laravel-security-owasp` (autenticación en rutas), `engineering:debug` si aparecen problemas de colas/concurrencia con Livewire.

---

### **FASE 4 — Seguridad**
**Tareas:**
1. Todas las credenciales vía `.env`, nunca en `config/sources.php` directamente (solo referencias `env()`).
2. `.env` en `.gitignore`.
3. Autenticación obligatoria (Fortify) en todas las rutas del dashboard. Sin roles/Gates/Policies (confirmado en sección 0/6: todos los usuarios autenticados ven todo).
4. Logging: usar el logger nativo de Laravel (`Log::channel('sources')`), enmascarar tokens en cualquier log (`Str::mask($token, '*', 4)`).
5. Rate limiting en `POST /api/refresh` (`throttle` middleware) para evitar que alguien dispare refrescos en loop y agote las cuotas de las APIs externas.
6. HTTPS obligatorio en producción (`APP_URL` con `https://`, forzar redirect en `AppServiceProvider` si el hosting no lo hace a nivel de servidor).

**Criterio de aceptación:** acceder al dashboard sin sesión iniciada redirige a login; intentar `POST /api/refresh` sin autenticar devuelve 401/419; logs no contienen tokens en texto plano.

**Estado (2026-09-02): completada, con el punto 5 adaptado** — no existe `POST /api/refresh` (se omitió en Fase 3 por no haber necesidad de consumo externo confirmada; Livewire es la capa de interacción), así que el rate limiting se aplica directamente en `App\Livewire\Dashboard\RefreshButton::refresh()` vía `Illuminate\Support\Facades\RateLimiter` (1 refresh manual cada 300s por usuario/IP, con `$throttleMessage` expuesto a la vista si se excede) en vez de middleware `throttle` sobre una ruta. Implementado además:
- `App\Support\SecretMasker`: enmascara el token de Facebook Ads y el token Sanctum del CRM Acoficum (`Str::mask($secret, '*', 4)`) en cualquier mensaje antes de loguearse o guardarse como `error_message`, evitando que una excepción de conexión (que suele incluir la URL completa junto con sus cabeceras o parámetros) filtre credenciales en logs o en la UI.
- Canal de log dedicado `sources` (`config/logging.php`, driver `daily`, 14 días) usado por los 3 Services y por `RefreshDataSourceJob`, separado del log general de Laravel.
- `AppServiceProvider::configureDefaults()` fuerza `URL::forceScheme('https')` cuando `app()->isProduction()`.
- `.env` ya estaba en `.gitignore`; credenciales ya vía `env()` en `config/services.php` y `config/sources.php` desde su creación en Fases 0-2.
- Auth obligatoria en `/dashboard` ya cubierta por el starter kit (test `tests/Feature/DashboardTest.php`, heredado, verifica el redirect a login).
Cubierto con tests en `tests/Feature/Support/SecretMaskerTest.php` (enmascarado correcto) y `tests/Feature/Livewire/RefreshButtonTest.php` (throttle bloquea el segundo clic dentro de la ventana, sin despachar jobs nuevos).

**Skills/herramientas Claude Code:** `laravel-security-owasp` (obligatorio para esta fase completa).

---

### **FASE 5 — Despliegue (reemplaza la fase de empaquetado .exe)**
**Tareas — ajustar según el entorno real de hosting (pendiente de definir):**
1. Confirmar con el usuario: ¿VPS propio (requiere configurar Nginx/Apache + PHP-FPM + Supervisor manualmente), o un panel tipo Laravel Forge/Ploi (automatiza gran parte de esto)?
2. Configurar Supervisor para mantener corriendo `php artisan queue:work` de forma persistente (reinicio automático si el proceso muere).
3. Configurar la entrada única de cron: `* * * * * php artisan schedule:run >> /dev/null 2>&1`.
4. `php artisan migrate --force` en despliegue (MySQL: verificar que el usuario de BD configurado en `.env` tenga permisos sobre la base de datos de producción; ya no aplica la restricción de permisos de archivo de SQLite tras la migración del 2026-09-03).
5. Variables de entorno de producción (`.env` en el servidor, nunca versionado), `APP_ENV=production`, `APP_DEBUG=false` (crítico — nunca exponer stack traces en la URL pública).
6. Backup periódico de la base de datos MySQL (`mysqldump` vía cronjob a otro directorio/bucket es suficiente para el MVP).

**Criterio de aceptación:** dashboard accesible vía URL pública con HTTPS, login funcional, refresh manual y programado funcionando en el servidor real, `APP_DEBUG=false` confirmado, backup de MySQL corriendo.

**Skills/herramientas Claude Code:** `devops-deployment-production`.

---

### **FASE 6 — Frontend (Livewire + Blade + Tailwind + sidebar persistente)**

*(El diseño ya acordado —sidebar persistente, paleta institucional, flujo Landing→Sidebar, textos explicativos obligatorios— se mantiene sin cambios de fondo. Lo que cambia es la arquitectura de renderizado: en vez de HTML estático + fetch a JSON, o Blade+Controllers tradicional, se usan **componentes Livewire full-page** para cada vista, con reactividad nativa para el botón de actualizar y el estado de carga por fuente.)*

#### 6.1 Arquitectura de componentes Livewire

```
app/Livewire/
├── Dashboard/
│   ├── Landing.php                    # componente full-page, ruta '/'
│   ├── Sidebar.php                    # componente persistente, incluido en el layout
│   ├── RefreshButton.php              # botón + estado de carga, vive en el footer del Sidebar
│   ├── Facebook/
│   │   ├── Resumen.php                # componente full-page, ruta '/facebook/resumen'
│   │   ├── Detalle.php
│   │   └── Pagina.php
│   ├── Ga4/
│   │   ├── Resumen.php
│   │   └── TopPaginas.php
│   └── Ventas/
│       └── RendimientoComercial.php
resources/views/livewire/dashboard/
├── landing.blade.php
├── sidebar.blade.php
├── refresh-button.blade.php
├── facebook/
│   ├── resumen.blade.php
│   ├── detalle.blade.php
│   └── pagina.blade.php
├── ga4/
│   ├── resumen.blade.php
│   └── top-paginas.blade.php
└── ventas/
    └── rendimiento-comercial.blade.php
```

**Tareas:**
1. Registrar cada componente full-page como ruta directa en `routes/web.php` con `Route::get('/facebook/resumen', \App\Livewire\Dashboard\Facebook\Resumen::class)`, envueltos en el layout compartido (`#[Layout('components.layouts.dashboard')]` en cada componente) que contiene el `<livewire:dashboard.sidebar />` persistente. Usar `wire:navigate` en los links del sidebar para navegación **sin recarga completa de página** (SPA-like nativo de Livewire 3, reemplaza el hash routing manual que se habría necesitado con JS puro).
2. `app/Livewire/Dashboard/Sidebar.php`: propiedad computada que lee `config('sources')` filtrado por `enabled`, renderiza los grupos e ítems dinámicamente (`@foreach` en la vista) — si una fuente se desactiva, su grupo desaparece del sidebar sin tocar el componente.
3. Cada componente de vista (ej. `Facebook/Resumen.php`) inyecta o consulta directamente `DataSnapshot::where('source', 'facebook_ads')->first()` en su método `mount()` o como propiedad computada, y pasa los datos ya procesados a su Blade — sin lógica de negocio en la vista.
4. `app/Livewire/Dashboard/RefreshButton.php`: método `refresh()` despacha los `RefreshDataSourceJob` (ver Fase 3), propiedad `$refreshing = true` mientras corre, y usa `wire:poll.2s` (solo mientras `$refreshing` es true, para no hacer polling infinito) para detectar cuándo terminan los jobs consultando `updated_at` de `data_snapshots`. Emitir un evento Livewire (`$this->dispatch('data-refreshed')`) para que las vistas activas se refresquen automáticamente sin que el usuario tenga que recargar.
5. Mantener las 6 vistas de contenido exactamente como se especificaron originalmente (Resumen Facebook Ads, Detalle, Página, Resumen GA4, Top Páginas, Rendimiento Comercial), **incluyendo el texto explicativo obligatorio bajo cada bloque de KPIs/gráfico/tabla** (regla no negociable, validada por gerencia — ver detalle completo más abajo).
6. Gráficos Chart.js dentro de Livewire: envolver cada `<canvas>` en `wire:ignore` (para que Livewire no intente re-renderizar el DOM del gráfico en cada actualización) y usar el hook `Livewire.on('data-refreshed', () => ...)` en JS para destruir/recrear la instancia de Chart.js cuando lleguen datos nuevos.
7. Aplicar la paleta institucional de ACOFICUM (tokens ya definidos: azul marino primario, dorado para Facebook, rojo para GA4, azul marino para Ventas) vía `tailwind.config.js`.

**Contenido detallado por vista, estándar de redacción de textos explicativos, y guía de diseño visual completa (paleta, tratamiento de KPI cards, colores semánticos de tendencia): idénticos a los ya definidos en la versión previa de este documento — no se repiten aquí para evitar duplicación, pero Claude Code debe tratarlos como parte integral de esta fase.**

#### 6.1 Especificación visual — Ventas / Rendimiento Comercial (confirmada 2026-09-02)

Referencia visual aprobada por el usuario (capturas de pantalla de un prototipo previo con datos de ACOFICUM). Estructura de la vista, de arriba hacia abajo:

1. **Encabezado:** título "Ventas — Rendimiento Comercial", rango de fechas activo y días cubiertos, selector "Ver: Todo el período / …" + inputs Desde/Hasta.
2. **Fila de KPIs (5 tarjetas en una sola fila):**
   - Ingreso Total
   - Negociaciones Ganadas
   - Ticket Promedio
   - Tiempo Promedio de Cierre
   - **Meta Comercial (% de cumplimiento)** — **cambio respecto al prototipo original**: en el prototipo esta métrica vivía como bloque separado más abajo ("Meta Comercial" con barra de progreso); **ahora debe subir a esta fila de KPIs**, mostrando el `%` de cumplimiento del rango contra la meta (ej. "90.80%"), manteniendo debajo el texto explicativo estándar del resto de KPIs. El detalle de "Meta del rango" / "Ingreso del rango" / barra de progreso puede conservarse como contenido expandido de esa misma tarjeta o inmediatamente debajo, pero el `%` es el valor que encabeza la tarjeta KPI.
   - (La quinta tarjeta "Crecimiento vs. Período Anterior" del prototipo se conserva como sexta columna o se reubica; no es parte de este cambio — mantener sin modificar salvo que se indique lo contrario.)
3. **Sección de configuración de Meta Comercial (nueva, no existía en el prototipo):**
   - Un control (ícono de engranaje o enlace "Configurar meta") junto a la tarjeta KPI de Meta Comercial, o una sección plegable/modal accesible desde ahí.
   - Permite editar la **meta mensual** (el valor que hoy es fijo — ver línea punteada "Meta mensual" en el gráfico "Tendencia de ingresos mensuales"). Debe soportar al menos: meta mensual editable (aplicada por defecto a todos los meses) y, si se requiere granularidad, override por mes específico.
   - Persistencia: nueva tabla `sales_goals` (confirmado con el usuario) — ver diseño abajo.
   - Cambios en la meta deben reflejarse de inmediato (reactividad Livewire) en: la tarjeta KPI de cumplimiento, la línea punteada del gráfico de tendencia mensual, y el bloque "Meta Comercial" (barra de progreso) si se conserva.
4. Resto de la vista sin cambios respecto al prototipo: gráfico "Tendencia de ingresos mensuales" (barras + meta punteada), "Ingreso y negociaciones por vendedor" (dos gráficos lado a lado), "Detalle por vendedor" (tabla), "Tendencia diaria de ingreso" (línea), "Ingreso por día de la semana" (barras), "Ventas por origen" (barras horizontales), "Productos más vendidos" (barras horizontales), "Proyección de ventas a cierre de año" (línea real + proyección punteada con banda de incertidumbre).
5. Cada bloque conserva su texto explicativo obligatorio debajo (regla no negociable ya establecida en esta fase).

**Diseño de tabla `sales_goals` (a crear en Fase 6, junto con el resto de esta vista):**
```php
Schema::create('sales_goals', function (Blueprint $table) {
    $table->id();
    $table->unsignedTinyInteger('month'); // 1-12
    $table->unsignedSmallInteger('year');
    $table->decimal('target_amount', 14, 2);
    $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
    $table->timestamps();

    $table->unique(['year', 'month']); // una meta por mes calendario
});
```
El componente `Ventas/RendimientoComercial.php` calcula la meta del rango seleccionado sumando (o prorrateando) las metas mensuales de `sales_goals` que caen dentro del rango; si un mes no tiene meta configurada, usar un valor por defecto (a definir: 0, o la última meta mensual configurada — decidir al implementar).

**Nota:** este prototipo de referencia usa datos reales del CRM (vendedores, orígenes, productos) — confirma que la normalización de datos de la sección 1.1/1.4 debe soportar exactamente estos agregados (ingreso por vendedor, por origen, por producto, por día/mes, tendencia diaria y mensual) al construir `CrmAcoficumService::extract()` en Fase 2.

**Criterio de aceptación:** dashboard funcional con datos reales de las 3 fuentes, navegación entre vistas sin recarga completa (`wire:navigate`), sidebar oculta/muestra grupos según fuentes activas, paleta institucional aplicada, textos explicativos presentes en cada bloque, botón de actualizar reactivo (estado de carga visible, resultado reflejado sin recargar la página), degradación elegante si una fuente falla (su bloque muestra estado de error sin romper el componente completo).

**Estado (2026-09-02): completada, con las siguientes adaptaciones respecto al plan original:**
- **No se creó `app/Livewire/Dashboard/Sidebar.php` como componente Livewire separado.** Se extendió directamente `resources/views/layouts/app/sidebar.blade.php` (el sidebar Flux ya provisto por el starter kit Fortify+Flux) con bloques `@if(config('sources.<fuente>.enabled'))` por grupo — más simple que un componente dedicado y consistente con la decisión de Fase 0 de mantener Flux. El resultado es el mismo: un grupo desaparece del sidebar sin tocar código si se desactiva su fuente.
- **`RefreshButton` vive en `App\Livewire\Dashboard\RefreshButton`** (no bajo un namespace de Sidebar) e incluida vía `<livewire:dashboard.refresh-button />` en el sidebar.
- **Patrón real de actualización de gráficos (más específico que "Livewire.on + wire:ignore" del plan original):** cada `<canvas>` vive en `wire:ignore`, se pinta una vez al cargar con los datos ya calculados en el render inicial (`@js($propiedad)` dentro de un bloque `@script`), y se **reconstruye solo cuando el componente PHP despacha explícitamente un evento con los datos frescos** (`$this->dispatch('xxx-chart-update', ...)`) — tanto en el listener `#[On('data-refreshed')]` como al cambiar los filtros de fecha (`updatedDesde()`/`updatedHasta()`). Es necesario porque `wire:ignore` impide que Livewire actualice CUALQUIER atributo dentro de ese nodo, incluidos `data-*`; sin el dispatch explícito los gráficos quedarían con datos obsoletos tras un refresh o un cambio de filtro. Ver `Facebook/Pagina.php` para la implementación de referencia.
- **Filtro de fecha interactivo (Desde/Hasta) en las 6 vistas, cada una limitada a lo que su fuente realmente soporta (decisión explícita del usuario: "que cada página maneje sus rangos de fecha dependiendo lo que permita su servicio"):**
  - Para lograrlo, se amplió la granularidad de los conectores más allá de lo mínimo original:
    - `FacebookAdsService::getCampaignInsights` ahora pide `time_increment=1` (una fila por día y campaña, con `fecha`) en vez de un solo total por campaña para todo el rango — sin esto, `Facebook/Resumen` y `Facebook/Detalle` no podrían filtrar de verdad.
    - `GoogleAnalyticsService::extract` ahora cruza `date` con `sessionDefaultChannelGroup` (para `por_canal`) y con `pagePath` (para `por_pagina`), además del reporte `por_dia` que ya era diario — sin esto, `GA4/Resumen` (gráfico de canal) y `GA4/TopPaginas` no podrían filtrar.
  - Cada componente Livewire relee el histórico completo sin filtrar (`negociaciones()`, `porDiaCompleto()`, etc. — ver regla de payload más abajo) y expone propiedades `#[Computed]` que filtran por `$desde`/`$hasta` y agrupan (por campaña, por canal, por página, por vendedor...) — el filtrado ocurre en PHP sobre el payload ya cacheado, nunca dispara una nueva llamada a la API externa.
  - Actualización 2026-09-02: en `Ventas/RendimientoComercial`, "Tendencia de ingresos mensuales" y "Proyección de cierre de año" **originalmente** usaban siempre el histórico completo sin filtrar (así lo especificaba el mockup aprobado en 6.1), pero el usuario pidió el cambio tras ver que un dato aislado meses antes del resto (ej. una sola negociación en mayo 2025 semanas antes de que arrancara la actividad real) producía un salto confuso en el gráfico. Ahora esas dos secciones también respetan `$desde`/`$hasta` como el resto de la vista — ya no hay excepción. Facebook Resumen/Detalle conservan el patrón "histórico completo sin filtrar" para su tendencia mensual de inversión (no se ha pedido el mismo cambio ahí).
  - Patrón de UI común a las 6 vistas: encabezado "Rango: X — Y", botón "Todo el período" (resetea al mínimo/máximo disponible) + inputs Desde/Hasta (`wire:model.live`).
- **`GoogleAnalyticsService` se extendió** con un quinto reporte, `por_pagina` (dimensión `pagePath`, no estaba en las dimensiones base originales) para alimentar `Ga4/TopPaginas`.
- **El conector del CRM expone `fecha_creacion`** en `negociaciones_ganadas`, necesario para "Tiempo Promedio de Cierre". (Originalmente se agregó sobre `Bitrix24Service`; `CrmAcoficumService` lo conserva mapeando `created_at`.)
- **Ruta raíz `/` y roles:** ver el pivote documentado en sección 0 (login como página principal, roles admin/lector vía Spatie, registro público deshabilitado, gestión de usuarios en `/usuarios`).
- **Regla de arquitectura descubierta en producción (2026-09-02) — bug real, no cosmético:** el histórico completo de cada fuente (`por_dia`, `por_campana`, `negociaciones_ganadas`, etc.) **nunca debe guardarse en una propiedad pública de un componente Livewire.** Livewire serializa TODAS las propiedades públicas en cada request (incluso para escribir un solo carácter en un input), y con suficiente histórico real acumulado (detectado primero en `Ga4/TopPaginas` con años de filas diarias por página) el payload superó el límite de 1MB de Livewire, tumbando la página con `Livewire\Exceptions\PayloadTooLargeException`. **Fix aplicado en las 6 vistas:** el snapshot (`public ?DataSnapshot $snapshot`) sí puede ser público — Livewire sincroniza los modelos Eloquent por su clave primaria y los re-consulta a la base de datos, no los serializa completos — pero el array crudo derivado de `$snapshot->payload` debe leerse desde un **método privado memoizado en una propiedad privada** (`private ?array $xCompletoCache = null; private function xCompleto(): array { ... }`), nunca desde `public array $xCompleto`. Verificado en vivo: el snapshot de Livewire de `Ga4/TopPaginas` bajó de >1.2MB a 353 bytes tras el fix. **Cualquier vista nueva que guarde un array potencialmente grande debe seguir este mismo patrón desde el inicio.**
- Verificado manualmente: `npm run build` compila sin errores, y las 8 rutas nuevas (`/dashboard`, `/facebook/*`, `/ga4/*`, `/ventas/rendimiento-comercial`, `/usuarios`) responden `200` autenticado como admin, incluso sin datos cargados (estados vacíos). Cobertura de tests: `tests/Feature/Livewire/**` (Landing, Facebook×3, Ga4×2, Ventas, Users) — 77/79 tests del proyecto pasan (2 skipped preexistentes de passkeys, no relacionados).
- Pendiente/no implementado en esta fase: paleta institucional ACOFICUM específica vía `tailwind.config.js` (se usó una paleta de trabajo azul marino/dorado/rojo directamente en los componentes; falta centralizarla en tokens de Tailwind si se requiere exactitud de marca), `reicon-icons`.

**Skills/herramientas Claude Code:** `frontend-design`, `reicon-icons`, `filament-php-pro` (aunque el dashboard se construye con Livewire "a mano" y no con Filament Panel Builder, la skill sigue siendo relevante como referencia de patrones de componentes Livewire de calidad usados en el ecosistema Filament).

---

### **FASE 7 — Testing**
**Tareas:**
1. Tests unitarios por Service (`CrmAcoficumService`, `GoogleAnalyticsService`, `FacebookAdsService`) usando `Http::fake()` para simular respuestas de las APIs sin llamadas reales.
2. Tests Livewire (`Livewire::test(RefreshButton::class)`) para el botón de actualizar: verificar que despacha los jobs correctos, que el estado `$refreshing` cambia apropiadamente, y casos autenticado/no autenticado en las rutas de los componentes full-page.
3. Test del `DataSourceRegistry` confirmando que respeta `enabled/disabled` de `config/sources.php`.
4. Test del comando `sources:refresh` confirmando que una fuente fallando no detiene las demás.
5. Test del componente `Sidebar` confirmando que oculta el grupo de una fuente desactivada.

**Criterio de aceptación:** suite de tests (Pest) pasa completa, cobertura razonable de los Services y del flujo de refresh.

**Skills/herramientas Claude Code:** `laravel-testing-quality`.

---

### **FASE 8 — Credenciales editables desde la UI (2026-09-22)**

**Por qué existe:** hasta ahora las credenciales solo vivían en `.env`, así que rotar un token que caducó exigía SSH al VPS, editar el archivo, `php artisan config:cache` y —el paso que es fácil olvidar y el que causó el incidente del 2026-09-22— `php artisan queue:restart`, porque un worker de Supervisor de larga vida conserva en memoria la config con la que arrancó. El usuario pidió poder pegar los tokens nuevos desde el dashboard.

**Qué se construyó:**
- Tabla `source_credentials` (`key` único, `value` cifrado con el cast `encrypted`, `updated_by`, timestamps). `key` es literalmente la clave bajo `services.*` de `config/services.php` (ej. `crm_acoficum.token`), para que el resolver pueda caer a `.env` sin mantener una tabla de equivalencias.
- `App\Support\SourceCredentials`: resuelve primero lo guardado desde la UI y si no hay nada, `config('services.*')`. Declara además el catálogo de campos editables (`FIELDS`), que es lo que pinta la pantalla. **Deliberadamente sin caché** — cachear reintroduciría exactamente el bug del worker con el valor viejo en memoria; son ≤8 filas por refresh, despreciable frente a las llamadas HTTP que vienen después.
- **Regla nueva de arquitectura:** los Services **no** deben leer `config('services.<fuente>.<campo>')` directamente para credenciales; si lo hacen, un token cambiado desde la UI no les llega. Se usa `SourceCredentials::get('<fuente>.<campo>')`. Lo que no es credencial (ej. `facebook_ads.api_version`) sí sigue en `config()`. `SecretMasker` también resuelve por ahí, porque el token que puede aparecer en un mensaje de error es el vigente, no el de `.env`.
- `App\Livewire\Dashboard\Credenciales\Index` + `/configuracion/credenciales` (`can:admin` + `isAdmin()` en `mount()`, mismo patrón doble que `/usuarios`), con ítem "Credenciales" en el grupo Administración del sidebar. Un campo vacío significa "no tocar este valor", los secretos solo se muestran enmascarados (últimos 4), "Probar conexión" corre el `extract()` real de los últimos 7 días sin guardar snapshot (throttle de 5/min), y "Restablecer a .env" borra los overrides de esa fuente.
- GA4 se configura subiendo el JSON de service account: se valida que traiga `type=service_account`, `client_email`, `private_key` y `token_uri` antes de aceptarlo, y se guarda en el disco privado (`storage/app/private/ga4/`), nunca en `public/`. Al reemplazarlo se borra el anterior solo si también lo subió esta pantalla.

**Criterio de aceptación (cumplido):** un admin cambia el token del CRM desde el navegador y el siguiente refresh lo usa, sin SSH, sin `config:cache` y sin `queue:restart`; `.env` nunca se modifica y sigue funcionando como respaldo. Cubierto con 15 tests (`tests/Feature/Support/SourceCredentialsTest.php`, `tests/Feature/Livewire/Credenciales/IndexTest.php`): fallback a `.env`, precedencia de la BD, cifrado en reposo, 403 para `lector`, validación por campo, no-borrado con campo vacío, rechazo de un JSON que no es service account, y que el Service llame de verdad a la URL/token guardados.

**Nota de despliegue:** requiere `php artisan migrate --force` (tabla nueva) y `npm run build` (la pantalla usa clases de Tailwind que antes no existían en el CSS compilado).

---

## 5. CÓMO AGREGAR/QUITAR UNA FUENTE EN EL FUTURO (validación de modularidad)

1. Crear `app/Services/DataSources/NuevaFuenteService.php` implementando `DataSourceInterface`.
2. Agregar entrada en `config/sources.php` con su clase y flag `enabled`.
3. Agregar variables de credenciales al `.env` y a `config/services.php`, y leerlas en el Service con `SourceCredentials::get('nueva_fuente.<campo>')` — nunca con `config()` directo (ver Fase 8).
4. Declarar esos campos en `SourceCredentials::FIELDS` si deben poder editarse desde `/configuracion/credenciales`: con eso la pantalla los pinta sola, sin tocar el componente Livewire.
5. Crear su(s) componente(s) Livewire en `app/Livewire/Dashboard/NuevaFuente/` + su(s) vista(s) Blade en `resources/views/livewire/dashboard/nueva-fuente/`, y registrar su(s) ruta(s) en `routes/web.php`.
6. **No tocar**: `DataSourceRegistry`, `RefreshDataSourceJob`, `Sidebar.php`, `Credenciales/Index.php`, ni los componentes de las otras fuentes.

Para quitar una fuente: `enabled => false` en `config/sources.php` (vía `.env`). El registry la excluye, el sidebar oculta su grupo automáticamente (Blade `@foreach` filtrado).

---

## 6. PUNTOS ABIERTOS — RESUELTOS (2026-09-02)

1. **Hosting real**: **VPS propio** (confirmado). Fase 5 se ejecuta con configuración manual de Nginx/Apache + PHP-FPM + Supervisor (colas) + cron único (`* * * * * php artisan schedule:run`).
2. **Roles de acceso**: **todos ven todo** (confirmado). Ningún usuario autenticado tiene restricciones por fuente; no se implementan Gates/Policies de este tipo en el MVP.
3. **Histórico de datos**: **se conserva histórico** (confirmado) — cada refresh crea una fila nueva en `data_snapshots` en vez de sobreescribir (ver sección 2.1, esquema sin `unique('source')`). El dashboard consulta siempre el snapshot más reciente por fuente vía el scope `latestForSource`.
4. **Vite vs CDN para Tailwind**: **se mantiene Vite** (confirmado) — ya viene configurado de fábrica con el starter kit Fortify + Flux instalado. El pipeline de despliegue en Fase 5 debe incluir `npm ci && npm run build`.
