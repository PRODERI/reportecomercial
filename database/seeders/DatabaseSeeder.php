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
     * Credenciales configurables vía .env (ADMIN_EMAIL/ADMIN_PASSWORD);
     * si no se definen, usa un default solo apto para desarrollo local.
     */
    public function run(): void
    {
        Role::findOrCreate('admin');
        Role::findOrCreate('lector');

        $email = env('ADMIN_EMAIL', 'admin@example.com');

        $admin = User::firstOrCreate(
            ['email' => $email],
            [
                'name' => 'Administrador',
                'password' => env('ADMIN_PASSWORD', 'password'),
                'email_verified_at' => now(),
            ]
        );

        if (! $admin->hasRole('admin')) {
            $admin->assignRole('admin');
        }

        $this->command?->info("Usuario admin: {$email}");
    }
}
