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

                {{-- Grupos de reportes por fuente de datos: cada uno solo aparece si la
                     fuente está activa en config/sources.php (env SOURCE_*_ENABLED). --}}
                @if (config('sources.facebook_ads.enabled'))
                    <flux:sidebar.group :heading="__('Facebook')" class="grid">
                        <flux:sidebar.item :href="route('facebook.resumen')" :current="request()->routeIs('facebook.resumen')" wire:navigate>
                            {{ __('Resumen') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item :href="route('facebook.detalle')" :current="request()->routeIs('facebook.detalle')" wire:navigate>
                            {{ __('Detalle') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item :href="route('facebook.pagina')" :current="request()->routeIs('facebook.pagina')" wire:navigate>
                            {{ __('Página (orgánico)') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endif

                @if (config('sources.ga4.enabled'))
                    <flux:sidebar.group :heading="__('Google Analytics')" class="grid">
                        <flux:sidebar.item :href="route('ga4.resumen')" :current="request()->routeIs('ga4.resumen')" wire:navigate>
                            {{ __('Resumen') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item :href="route('ga4.top-paginas')" :current="request()->routeIs('ga4.top-paginas')" wire:navigate>
                            {{ __('Top Páginas') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endif

                @if (config('sources.crm_acoficum.enabled'))
                    <flux:sidebar.group :heading="__('Ventas')" class="grid">
                        <flux:sidebar.item :href="route('ventas.rendimiento-comercial')" :current="request()->routeIs('ventas.rendimiento-comercial')" wire:navigate>
                            {{ __('Rendimiento Acoficum') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endif

                @if (config('sources.crm_proderi.enabled'))
                    <flux:sidebar.group :heading="__('Proderi')" class="grid">
                        <flux:sidebar.item :href="route('ventas.rendimiento-proderi')" :current="request()->routeIs('ventas.rendimiento-proderi')" wire:navigate>
                            {{ __('Rendimiento Proderi') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endif

                {{-- Solo admin: gestión de usuarios (registro público deshabilitado). --}}
                @can('admin')
                    <flux:sidebar.group :heading="__('Administración')" class="grid">
                        <flux:sidebar.item icon="users" :href="route('users.index')" :current="request()->routeIs('users.index')" wire:navigate>
                            {{ __('Usuarios') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="key" :href="route('credentials.index')" :current="request()->routeIs('credentials.index')" wire:navigate>
                            {{ __('Credenciales') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>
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
