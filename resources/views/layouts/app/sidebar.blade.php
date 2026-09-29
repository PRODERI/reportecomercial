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

                {{-- Reportes agrupados por empresa. Cada empresa es un acordeón (Alpine)
                     que recuerda si estaba abierto en localStorage y se abre solo si la
                     página actual pertenece a él. Cada fuente sigue apareciendo solo si
                     está activa en config/sources.php (env SOURCE_*_ENABLED). --}}
                @php
                    $acoficumActivo = request()->routeIs('facebook.*', 'ga4.*', 'ventas.rendimiento-comercial');
                    $proderiActivo = request()->routeIs('ventas.rendimiento-proderi');
                @endphp

                @if (config('sources.facebook_ads.enabled') || config('sources.ga4.enabled') || config('sources.crm_acoficum.enabled'))
                    <div
                        x-data="{
                            open: (() => { try { const v = localStorage.getItem('sidebar-grupo-acoficum'); return v === null ? true : v === '1'; } catch (e) { return true; } })() || {{ $acoficumActivo ? 'true' : 'false' }},
                            toggle() { this.open = ! this.open; try { localStorage.setItem('sidebar-grupo-acoficum', this.open ? '1' : '0'); } catch (e) {} },
                        }"
                        class="mt-2"
                    >
                        <button type="button" x-on:click="toggle()" x-bind:aria-expanded="open" class="flex w-full items-center justify-between rounded-lg px-3 py-2 text-sm font-semibold text-zinc-700 hover:bg-zinc-800/5 dark:text-white dark:hover:bg-white/[7%]">
                            <span>{{ __('Acoficum') }}</span>
                            <flux:icon.chevron-down class="size-4 transition-transform" x-bind:class="open ? '' : '-rotate-90'" />
                        </button>

                        <div x-show="open" x-cloak class="ps-2">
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
                        </div>
                    </div>
                @endif

                @if (config('sources.crm_proderi.enabled'))
                    <div
                        x-data="{
                            open: (() => { try { const v = localStorage.getItem('sidebar-grupo-proderi'); return v === null ? true : v === '1'; } catch (e) { return true; } })() || {{ $proderiActivo ? 'true' : 'false' }},
                            toggle() { this.open = ! this.open; try { localStorage.setItem('sidebar-grupo-proderi', this.open ? '1' : '0'); } catch (e) {} },
                        }"
                        class="mt-2"
                    >
                        <button type="button" x-on:click="toggle()" x-bind:aria-expanded="open" class="flex w-full items-center justify-between rounded-lg px-3 py-2 text-sm font-semibold text-zinc-700 hover:bg-zinc-800/5 dark:text-white dark:hover:bg-white/[7%]">
                            <span>{{ __('Proderi') }}</span>
                            <flux:icon.chevron-down class="size-4 transition-transform" x-bind:class="open ? '' : '-rotate-90'" />
                        </button>

                        <div x-show="open" x-cloak class="ps-2">
                            <flux:sidebar.group :heading="__('Ventas')" class="grid">
                                <flux:sidebar.item :href="route('ventas.rendimiento-proderi')" :current="request()->routeIs('ventas.rendimiento-proderi')" wire:navigate>
                                    {{ __('Rendimiento Proderi') }}
                                </flux:sidebar.item>
                            </flux:sidebar.group>
                        </div>
                    </div>
                @endif

                {{-- Solo admin: gestión de usuarios (registro público deshabilitado). --}}
                @can('admin')
                    <div
                        x-data="{
                            open: (() => { try { const v = localStorage.getItem('sidebar-grupo-admin'); return v === null ? true : v === '1'; } catch (e) { return true; } })() || {{ request()->routeIs('users.*', 'credentials.*') ? 'true' : 'false' }},
                            toggle() { this.open = ! this.open; try { localStorage.setItem('sidebar-grupo-admin', this.open ? '1' : '0'); } catch (e) {} },
                        }"
                        class="mt-2"
                    >
                        <button type="button" x-on:click="toggle()" x-bind:aria-expanded="open" class="flex w-full items-center justify-between rounded-lg px-3 py-2 text-sm font-semibold text-zinc-700 hover:bg-zinc-800/5 dark:text-white dark:hover:bg-white/[7%]">
                            <span>{{ __('Administración') }}</span>
                            <flux:icon.chevron-down class="size-4 transition-transform" x-bind:class="open ? '' : '-rotate-90'" />
                        </button>

                        <div x-show="open" x-cloak class="ps-2">
                            <flux:sidebar.group class="grid">
                                <flux:sidebar.item icon="users" :href="route('users.index')" :current="request()->routeIs('users.index')" wire:navigate>
                                    {{ __('Usuarios') }}
                                </flux:sidebar.item>
                                <flux:sidebar.item icon="key" :href="route('credentials.index')" :current="request()->routeIs('credentials.index')" wire:navigate>
                                    {{ __('Credenciales') }}
                                </flux:sidebar.item>
                            </flux:sidebar.group>
                        </div>
                    </div>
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
