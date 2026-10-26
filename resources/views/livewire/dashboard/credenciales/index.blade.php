<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl">Credenciales</flux:heading>
        <flux:text class="mt-1 text-zinc-500">
            Tokens e identificadores de las fuentes de datos, separados por empresa. Lo que se guarde aquí pisa a lo que haya en el archivo
            <code>.env</code> del servidor y aplica desde el siguiente refresh, sin reiniciar la cola ni volver a cachear la
            configuración. Solo el rol "admin" puede ver esta página.
        </flux:text>
    </div>

    <div class="flex gap-2 border-b border-neutral-200 dark:border-neutral-700">
        @foreach ($empresas as $clave => $datosEmpresa)
            <button type="button" wire:click="$set('empresa', '{{ $clave }}')"
                    @class([
                        '-mb-px border-b-2 px-4 py-2 text-sm font-semibold transition',
                        'border-amber-500 text-amber-600 dark:text-amber-400' => $empresa === $clave,
                        'border-transparent text-zinc-500 hover:text-zinc-800 dark:hover:text-white' => $empresa !== $clave,
                    ])>
                {{ $datosEmpresa['label'] }}
            </button>
        @endforeach
    </div>

    @foreach (collect($estado)->only($empresas[$empresa]['sources'] ?? []) as $source => $fuente)
        <div wire:key="fuente-{{ $source }}" class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <flux:heading size="lg">{{ $fuente['label'] }}</flux:heading>
                    @if ($fuente['actualizado'])
                        <flux:text class="mt-1 text-xs text-zinc-500">
                            Última edición desde esta pantalla: {{ $fuente['actualizado']['fecha']->format('d/m/Y H:i') }}
                            por {{ $fuente['actualizado']['por'] }}.
                        </flux:text>
                    @else
                        <flux:text class="mt-1 text-xs text-zinc-500">
                            Nunca editada desde aquí: todos sus valores vienen de <code>.env</code>.
                        </flux:text>
                    @endif
                </div>

                <div class="flex items-center gap-2">
                    <flux:button size="sm" variant="ghost" wire:click="probar('{{ $source }}')" wire:loading.attr="disabled" wire:target="probar('{{ $source }}')">
                        <span wire:loading.remove wire:target="probar('{{ $source }}')">Probar conexión</span>
                        <span wire:loading wire:target="probar('{{ $source }}')">Probando…</span>
                    </flux:button>
                    <flux:button size="sm" variant="subtle" wire:click="restablecer('{{ $source }}')"
                                 wire:confirm="Se borrarán los valores guardados de {{ $fuente['label'] }} y volverá a regir lo que diga .env. ¿Continuar?">
                        Restablecer a .env
                    </flux:button>
                </div>
            </div>

            @if (isset($prueba[$source]))
                <flux:callout class="mt-3" :color="$prueba[$source]['status'] === 'ok' ? 'green' : 'red'"
                              :icon="$prueba[$source]['status'] === 'ok' ? 'check-circle' : 'exclamation-triangle'">
                    {{ $prueba[$source]['mensaje'] }}
                </flux:callout>
            @endif

            <form wire:submit="guardar('{{ $source }}')" class="mt-4 flex flex-col gap-4">
                @foreach ($fuente['campos'] as $campo => $meta)
                    <div class="grid gap-2 md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] md:items-start">
                        <div>
                            <flux:text class="font-medium">{{ $meta['label'] }}</flux:text>
                            <div class="mt-1 flex items-center gap-2">
                                <code class="text-sm text-zinc-600 dark:text-zinc-300">{{ $meta['visible'] }}</code>
                                <flux:badge size="sm" :color="match ($meta['origen']) { 'bd' => 'green', 'env' => 'zinc', default => 'red' }">
                                    {{ match ($meta['origen']) { 'bd' => 'guardado aquí', 'env' => 'desde .env', default => 'sin configurar' } }}
                                </flux:badge>
                            </div>
                            <flux:text class="mt-1 text-xs text-zinc-500">{{ $meta['hint'] }}</flux:text>
                        </div>

                        <flux:field>
                            @if ($meta['type'] === 'file')
                                <flux:label>Reemplazar archivo</flux:label>
                                <input type="file" accept=".json,application/json" wire:model="archivoGa4"
                                       class="block w-full text-sm text-zinc-600 file:mr-3 file:rounded-md file:border-0 file:bg-zinc-100 file:px-3 file:py-1.5 file:text-sm file:font-medium hover:file:bg-zinc-200 dark:text-zinc-300 dark:file:bg-zinc-700 dark:hover:file:bg-zinc-600" />
                                <flux:error name="archivoGa4" />
                                <flux:text class="text-xs text-zinc-500" wire:loading wire:target="archivoGa4">Subiendo archivo…</flux:text>
                            @else
                                <flux:label>{{ $meta['origen'] === 'vacio' ? 'Valor' : 'Nuevo valor' }}</flux:label>
                                <flux:input
                                    :type="$meta['type'] === 'secret' ? 'password' : 'text'"
                                    :viewable="$meta['type'] === 'secret'"
                                    wire:model="nuevos.{{ $source }}.{{ $campo }}"
                                    placeholder="{{ $meta['origen'] === 'vacio' ? 'Sin configurar' : 'Dejar vacío para no cambiarlo' }}" />
                                <flux:error name="nuevos.{{ $source }}.{{ $campo }}" />
                            @endif
                        </flux:field>
                    </div>
                @endforeach

                <div>
                    <flux:button type="submit" variant="primary" size="sm">Guardar {{ $fuente['label'] }}</flux:button>
                </div>
            </form>
        </div>
    @endforeach

    <flux:callout icon="information-circle" color="zinc">
        Los valores se guardan cifrados con la <code>APP_KEY</code> de la aplicación. Si esa clave se rota, hay que volver a
        pegarlos aquí; mientras tanto la app sigue funcionando con lo que tenga <code>.env</code>, que nunca se modifica desde
        esta pantalla.
    </flux:callout>
</div>
