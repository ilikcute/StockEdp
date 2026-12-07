<?php

namespace Database\Seeders;

use App\Features\Auth\Enums\RoleCode;
use App\Features\Auth\Models\Role;
use App\Features\Auth\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(RoleAndPermissionSeeder::class);
        $this->call(DepartmentSeeder::class);

        $seedPassword = env('SEED_ADMIN_PASSWORD');
        if (empty($seedPassword)) {
            if (! app()->environment(['local', 'testing'])) {
                throw new \RuntimeException('SEED_ADMIN_PASSWORD wajib diisi ketika menjalankan seeder di luar environment local/testing.');
            }
            $seedPassword = 'password';
        }

        $admin = User::firstOrCreate(
            ['username' => 'admin'],
            [
                'name' => 'Admin User',
                'email' => 'admin@example.com',
                'password' => Hash::make($seedPassword),
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        $adminRole = Role::where('code', RoleCode::ADMIN->value)->first();
        if ($adminRole && ! $admin->roles()->where('roles.id', $adminRole->id)->exists()) {
            $admin->roles()->attach($adminRole->id);
        }
    }
}
