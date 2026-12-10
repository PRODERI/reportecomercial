<div class="flex flex-wrap items-end gap-3">
    <flux:field class="w-48">
        <flux:label>Ver</flux:label>
        <flux:select wire:model.live="preset">
            <option value="todo">Todo el período</option>
            <option value="mes_actual">Mes actual</option>
            <option value="mes_anterior">Mes anterior</option>
            <option value="ultimos_30">Últimos 30 días</option>
            @if ($preset === 'personalizado')
                <option value="personalizado">Rango personalizado</option>
            @endif
        </flux:select>
    </flux:field>
    <flux:field class="w-40">
        <flux:label>Desde</flux:label>
        <flux:input type="date" wire:model.live="desde" />
    </flux:field>
    <flux:field class="w-40">
        <flux:label>Hasta</flux:label>
        <flux:input type="date" wire:model.live="hasta" />
    </flux:field>
</div>
