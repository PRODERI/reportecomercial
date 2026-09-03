<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Crea los dos roles fijos del proyecto (admin/lector — ver
     * CLAUDE.md sección 0) y el primer usuario admin, único punto de
     * entrada posible ahora que el registro público está deshabilitado
     * (Features::registration() removido de config/fortify.php).
     *
     * Credenciales fijadas aquí (no dependen de .env) para que el
     * seeder siempre cree el mismo usuario admin real del proyecto.
     */
    public function run(): void
    {
        Role::findOrCreate('admin');
        Role::findOrCreate('lector');

        $email = 'coordinadordatos@proderi.com';

        $admin = User::firstOrCreate(
            ['email' => $email],
            [
                'name' => 'Administrador',
                'password' => 'CambiaEstaClave123!',
                'email_verified_at' => now(),
            ]
        );

        if (! $admin->hasRole('admin')) {
            $admin->assignRole('admin');
        }

        $this->command?->info("Usuario admin: {$email}");
    }
}
