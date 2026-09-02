<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl">Usuarios</flux:heading>
        <flux:text class="mt-1 text-zinc-500">
            Como el registro público está deshabilitado, esta es la única forma de crear cuentas nuevas. Solo el rol "admin" puede acceder a esta página.
        </flux:text>
    </div>

    <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
        <flux:heading size="lg">Crear usuario</flux:heading>
        <form wire:submit="crear" class="mt-3 flex flex-wrap items-end gap-3">
            <flux:field class="w-56">
                <flux:label>Nombre</flux:label>
                <flux:input wire:model="name" />
                <flux:error name="name" />
            </flux:field>
            <flux:field class="w-64">
                <flux:label>Email</flux:label>
                <flux:input type="email" wire:model="email" />
                <flux:error name="email" />
            </flux:field>
            <flux:field class="w-48">
                <flux:label>Contraseña</flux:label>
                <flux:input type="password" wire:model="password" viewable />
                <flux:error name="password" />
            </flux:field>
            <flux:field class="w-40">
                <flux:label>Rol</flux:label>
                <flux:select wire:model="role">
                    <option value="lector">Lector</option>
                    <option value="admin">Admin</option>
                </flux:select>
            </flux:field>
            <flux:button type="submit" variant="primary">Crear</flux:button>
        </form>
    </div>

    <div class="overflow-x-auto rounded-xl border border-neutral-200 dark:border-neutral-700">
        <table class="w-full text-sm">
            <thead class="bg-neutral-50 text-left dark:bg-neutral-800">
                <tr>
                    <th class="px-4 py-2">Nombre</th>
                    <th class="px-4 py-2">Email</th>
                    <th class="px-4 py-2">Rol</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($usuarios as $usuario)
                    <tr class="border-t border-neutral-100 dark:border-neutral-800">
                        <td class="px-4 py-2">{{ $usuario->name }}</td>
                        <td class="px-4 py-2">{{ $usuario->email }}</td>
                        <td class="px-4 py-2">
                            @foreach ($usuario->roles as $rol)
                                <flux:badge size="sm" :color="$rol->name === 'admin' ? 'amber' : 'zinc'">{{ ucfirst($rol->name) }}</flux:badge>
                            @endforeach
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
