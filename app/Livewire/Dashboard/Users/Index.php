<?php

namespace App\Livewire\Dashboard\Users;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Gestión de usuarios — única pantalla restringida del dashboard. Solo
 * "admin" puede crear cuentas nuevas (el registro público está
 * deshabilitado, ver config/fortify.php); "lector" solo consume reportes.
 * Doblemente protegida: la ruta usa `middleware('can:admin')` y este
 * componente vuelve a validarlo en mount() por si se navega directo a la
 * URL con wire:navigate (que no vuelve a pasar por el middleware de Laravel
 * en cada salto de página).
 */
#[Layout('layouts.app')]
class Index extends Component
{
    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $role = 'lector';

    public function mount(): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);
    }

    public function crear(): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', Rule::in(['admin', 'lector'])],
        ]);

        // No se hashea manualmente: el cast 'password' => 'hashed' del
        // modelo User ya lo hace al asignar el atributo (mismo patrón que
        // DatabaseSeeder).
        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'email_verified_at' => now(),
        ]);

        $user->assignRole($validated['role']);

        $this->reset(['name', 'email', 'password', 'role']);
        $this->role = 'lector';

        $this->dispatch('notify', type: 'success', message: "Usuario {$validated['email']} creado correctamente.");
    }

    public function usuarios()
    {
        return User::with('roles')->orderBy('name')->get();
    }

    public function render(): View
    {
        return view('livewire.dashboard.users.index', ['usuarios' => $this->usuarios()]);
    }
}
