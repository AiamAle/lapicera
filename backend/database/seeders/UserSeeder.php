<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        // Contraseñas de prueba — cámbialas antes de usar el sistema en producción.
        User::create([
            'name' => 'Administrador',
            'username' => 'admin',
            'email' => 'admin@lapizdorado.mx',
            'password' => 'admin123',
            'role' => 'admin',
            'active' => true,
        ]);

        User::create([
            'name' => 'Cajero Turno A',
            'username' => 'cajero1',
            'email' => null,
            'password' => 'cajero123',
            'role' => 'cajero',
            'active' => true,
        ]);
    }
}
