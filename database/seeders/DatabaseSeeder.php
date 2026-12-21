<?php

namespace Database\Seeders;

// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use App\Support\AppMode;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (AppMode::cuentas()) {
            return; // cuentas arranca vacío; el primer administrador sale de cuentas:admin.
        }

        $this->call(RoleSeeder::class);
        $this->call(PermissionSeeder::class);
        $this->call(RolePermissionSeeder::class);
        $this->call(ApprovalPolicySeeder::class);
        $this->call(SyndicateSeeder::class);

        // El demo crea un super admin con contraseña conocida: nunca en producción.
        if (app()->environment(['local', 'testing'])) {
            $this->call(DemoDataSeeder::class);
        }
    }
}
