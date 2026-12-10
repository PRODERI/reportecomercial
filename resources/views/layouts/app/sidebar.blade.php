<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        <flux:sidebar sticky collapsible="mobile" class="border-e border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" href="{{ route('dashboard') }}" wire:navigate />
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            <flux:sidebar.nav>
                <flux:sidebar.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>
                    {{ __('Inicio') }}
                </flux:sidebar.item>

                {{-- Reportes agrupados por empresa, con subgrupos por fuente. Todos son
                     acordeones (<x-sidebar-accordion>) que recuerdan su estado en
                     localStorage y se abren solos si la página actual pertenece a ellos.
                     Cada fuente sigue apareciendo solo si está activa en
                     config/sources.php (env SOURCE_*_ENABLED). --}}
                @if (config('sources.facebook_ads.enabled') || config('sources.ga4.enabled') || config('sources.mailjet.enabled') || config('sources.crm_acoficum.enabled') || config('sources.pagos_acoficum.enabled'))
                    <x-sidebar-accordion key="grupo-acoficum" :label="__('Acoficum')" :active="request()->routeIs('facebook.*', 'ga4.*', 'mailjet.*', 'ventas.rendimiento-comercial', 'ventas.vendedores', 'ventas.pagos-acoficum', 'ventas.cruce-pagos', 'acoficum.afiliados', 'acoficum.asociados')">
                        @if (config('sources.facebook_ads.enabled'))
                            <x-sidebar-accordion inner key="acoficum-facebook" :label="__('Facebook')" :active="request()->routeIs('facebook.*')">
                                <flux:sidebar.group class="grid">
                                    <flux:sidebar.item :href="route('facebook.resumen')" :current="request()->routeIs('facebook.resumen')" wire:navigate>
                                        {{ __('Resumen') }}
                                    </flux:sidebar.item>
                                    <flux:sidebar.item :href="route('facebook.detalle')" :current="request()->routeIs('facebook.detalle')" wire:navigate>
                                        {{ __('Detalle') }}
                                    </flux:sidebar.item>
                                    <flux:sidebar.item :href="route('facebook.campanas')" :current="request()->routeIs('facebook.campanas')" wire:navigate>
                                        {{ __('Campañas') }}
                                    </flux:sidebar.item>
                                    <flux:sidebar.item :href="route('facebook.eventos')" :current="request()->routeIs('facebook.eventos')" wire:navigate>
                                        {{ __('Eventos') }}
                                    </flux:sidebar.item>
                                    <flux:sidebar.item :href="route('facebook.pagina')" :current="request()->routeIs('facebook.pagina')" wire:navigate>
                                        {{ __('Página (orgánico)') }}
                                    </flux:sidebar.item>
                                </flux:sidebar.group>
                            </x-sidebar-accordion>
                        @endif

                        @if (config('sources.ga4.enabled'))
                            <x-sidebar-accordion inner key="acoficum-ga4" :label="__('Google Analytics')" :active="request()->routeIs('ga4.*')">
                                <flux:sidebar.group class="grid">
                                    <flux:sidebar.item :href="route('ga4.resumen')" :current="request()->routeIs('ga4.resumen')" wire:navigate>
                                        {{ __('Resumen') }}
                                    </flux:sidebar.item>
                                    <flux:sidebar.item :href="route('ga4.top-paginas')" :current="request()->routeIs('ga4.top-paginas')" wire:navigate>
                                        {{ __('Top Páginas') }}
                                    </flux:sidebar.item>
                                </flux:sidebar.group>
                            </x-sidebar-accordion>
                        @endif

                        @if (config('sources.mailjet.enabled'))
                            <x-sidebar-accordion inner key="acoficum-mailjet" :label="__('Mailjet')" :active="request()->routeIs('mailjet.*')">
                                <flux:sidebar.group class="grid">
                                    <flux:sidebar.item :href="route('mailjet.campanas')" :current="request()->routeIs('mailjet.campanas')" wire:navigate>
                                        {{ __('Campañas de correo') }}
                                    </flux:sidebar.item>
                                </flux:sidebar.group>
                            </x-sidebar-accordion>
                        @endif

                        @if (config('sources.crm_acoficum.enabled') || config('sources.pagos_acoficum.enabled'))
                            <x-sidebar-accordion inner key="acoficum-ventas" :label="__('Ventas')" :active="request()->routeIs('ventas.rendimiento-comercial', 'ventas.vendedores', 'ventas.pagos-acoficum', 'ventas.cruce-pagos')">
                                <flux:sidebar.group class="grid">
                                    @if (config('sources.crm_acoficum.enabled'))
                                        <flux:sidebar.item :href="route('ventas.rendimiento-comercial')" :current="request()->routeIs('ventas.rendimiento-comercial', 'ventas.pagos-acoficum', 'ventas.cruce-pagos')" wire:navigate>
                                            {{ __('Rendimiento Acoficum') }}
                                        </flux:sidebar.item>
                                        <flux:sidebar.item :href="route('ventas.vendedores')" :current="request()->routeIs('ventas.vendedores')" wire:navigate>
                                            {{ __('Por Vendedor') }}
                                        </flux:sidebar.item>
                                    @endif
                                    @if (! config('sources.crm_acoficum.enabled') && config('sources.pagos_acoficum.enabled'))
                                        <flux:sidebar.item :href="route('ventas.pagos-acoficum')" :current="request()->routeIs('ventas.pagos-acoficum')" wire:navigate>
                                            {{ __('Pagos reales') }}
                                        </flux:sidebar.item>
                                    @endif
                                </flux:sidebar.group>
                            </x-sidebar-accordion>
                        @endif

                        <x-sidebar-accordion inner key="acoficum-afiliacion" :label="__('Afiliación')" :active="request()->routeIs('acoficum.afiliados', 'acoficum.asociados')">
                            <flux:sidebar.group class="grid">
                                <flux:sidebar.item :href="route('acoficum.afiliados')" :current="request()->routeIs('acoficum.afiliados')" wire:navigate>
                                    {{ __('Afiliados') }}
                                </flux:sidebar.item>
                                @if (config('sources.pagos_acoficum.enabled'))
                                    <flux:sidebar.item :href="route('acoficum.asociados')" :current="request()->routeIs('acoficum.asociados')" wire:navigate>
                                        {{ __('Asociados') }}
                                    </flux:sidebar.item>
                                @endif
                            </flux:sidebar.group>
                        </x-sidebar-accordion>
                    </x-sidebar-accordion>
                @endif

                @if (config('sources.facebook_proderi.enabled') || config('sources.ga4_proderi.enabled') || config('sources.crm_proderi.enabled'))
                    <x-sidebar-accordion key="grupo-proderi" :label="__('Proderi')" :active="request()->routeIs('proderi.*', 'ventas.rendimiento-proderi', 'ventas.vendedores-proderi')">
                        @if (config('sources.facebook_proderi.enabled'))
                            <x-sidebar-accordion inner key="proderi-facebook" :label="__('Facebook')" :active="request()->routeIs('proderi.facebook.*')">
                                <flux:sidebar.group class="grid">
                                    <flux:sidebar.item :href="route('proderi.facebook.resumen')" :current="request()->routeIs('proderi.facebook.resumen')" wire:navigate>
                                        {{ __('Resumen') }}
                                    </flux:sidebar.item>
                                    <flux:sidebar.item :href="route('proderi.facebook.detalle')" :current="request()->routeIs('proderi.facebook.detalle')" wire:navigate>
                                        {{ __('Detalle') }}
                                    </flux:sidebar.item>
                                    <flux:sidebar.item :href="route('proderi.facebook.campanas')" :current="request()->routeIs('proderi.facebook.campanas')" wire:navigate>
                                        {{ __('Campañas') }}
                                    </flux:sidebar.item>
                                    <flux:sidebar.item :href="route('proderi.facebook.eventos')" :current="request()->routeIs('proderi.facebook.eventos')" wire:navigate>
                                        {{ __('Eventos') }}
                                    </flux:sidebar.item>
                                    <flux:sidebar.item :href="route('proderi.facebook.pagina')" :current="request()->routeIs('proderi.facebook.pagina')" wire:navigate>
                                        {{ __('Página (orgánico)') }}
                                    </flux:sidebar.item>
                                </flux:sidebar.group>
                            </x-sidebar-accordion>
                        @endif

                        @if (config('sources.ga4_proderi.enabled'))
                            <x-sidebar-accordion inner key="proderi-ga4" :label="__('Google Analytics')" :active="request()->routeIs('proderi.ga4.*')">
                                <flux:sidebar.group class="grid">
                                    <flux:sidebar.item :href="route('proderi.ga4.resumen')" :current="request()->routeIs('proderi.ga4.resumen')" wire:navigate>
                                        {{ __('Resumen') }}
                                    </flux:sidebar.item>
                                    <flux:sidebar.item :href="route('proderi.ga4.top-paginas')" :current="request()->routeIs('proderi.ga4.top-paginas')" wire:navigate>
                                        {{ __('Top Páginas') }}
                                    </flux:sidebar.item>
                                </flux:sidebar.group>
                            </x-sidebar-accordion>
                        @endif

                        @if (config('sources.crm_proderi.enabled'))
                            <x-sidebar-accordion inner key="proderi-ventas" :label="__('Ventas')" :active="request()->routeIs('ventas.rendimiento-proderi', 'ventas.vendedores-proderi')">
                                <flux:sidebar.group class="grid">
                                    <flux:sidebar.item :href="route('ventas.rendimiento-proderi')" :current="request()->routeIs('ventas.rendimiento-proderi')" wire:navigate>
                                        {{ __('Rendimiento Proderi') }}
                                    </flux:sidebar.item>
                                    <flux:sidebar.item :href="route('ventas.vendedores-proderi')" :current="request()->routeIs('ventas.vendedores-proderi')" wire:navigate>
                                        {{ __('Por Vendedor') }}
                                    </flux:sidebar.item>
                                </flux:sidebar.group>
                            </x-sidebar-accordion>
                        @endif
                    </x-sidebar-accordion>
                @endif

                {{-- Solo admin: gestión de usuarios (registro público deshabilitado). --}}
                @can('admin')
                    <x-sidebar-accordion key="grupo-admin" :label="__('Administración')" :active="request()->routeIs('users.*', 'credentials.*', 'queue.*')">
                        <flux:sidebar.group class="grid">
                            <flux:sidebar.item icon="users" :href="route('users.index')" :current="request()->routeIs('users.index')" wire:navigate>
                                {{ __('Usuarios') }}
                            </flux:sidebar.item>
                            <flux:sidebar.item icon="key" :href="route('credentials.index')" :current="request()->routeIs('credentials.index')" wire:navigate>
                                {{ __('Credenciales') }}
                            </flux:sidebar.item>
                            <flux:sidebar.item icon="queue-list" :href="route('queue.index')" :current="request()->routeIs('queue.index')" wire:navigate>
                                {{ __('Cola de actualización') }}
                            </flux:sidebar.item>
                        </flux:sidebar.group>
                    </x-sidebar-accordion>
                @endcan
            </flux:sidebar.nav>

            <flux:spacer />

            <div class="px-2 pb-2">
                <livewire:dashboard.refresh-button />
            </div>

            <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" />
        </flux:sidebar>

        <!-- Mobile User Menu -->
        <flux:header class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <flux:spacer />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                <flux:avatar
                                    :name="auth()->user()->name"
                                    :initials="auth()->user()->initials()"
                                />

                                <div class="grid flex-1 text-start text-sm leading-tight">
                                    <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                                    <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                            {{ __('Settings') }}
                        </flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item
                            as="button"
                            type="submit"
                            icon="arrow-right-start-on-rectangle"
                            class="w-full cursor-pointer"
                            data-test="logout-button"
                        >
                            {{ __('Log out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
