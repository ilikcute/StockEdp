<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $permissions = [
            [
                'code' => 'daily_reconciliation.view',
                'name' => 'Melihat Rekonsiliasi Harian & LPP Sementara',
                'group' => 'daily_reconciliation',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'code' => 'daily_reconciliation.manage',
                'name' => 'Mengelola Rekonsiliasi Harian PDF & Sinkron Harga',
                'group' => 'daily_reconciliation',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ];

        $roles = DB::table('roles')->whereIn('code', ['ADMIN', 'INVENTORY_SUPERVISOR'])->get();

        foreach ($permissions as $perm) {
            $existing = DB::table('permissions')->where('code', $perm['code'])->first();
            $permId = $existing ? $existing->id : DB::table('permissions')->insertGetId($perm);

            foreach ($roles as $role) {
                $existsPivot = DB::table('permission_role')
                    ->where('permission_id', $permId)
                    ->where('role_id', $role->id)
                    ->exists();

                if (! $existsPivot) {
                    DB::table('permission_role')->insert([
                        'permission_id' => $permId,
                        'role_id' => $role->id,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        $permIds = DB::table('permissions')
            ->whereIn('code', ['daily_reconciliation.view', 'daily_reconciliation.manage'])
            ->pluck('id');

        DB::table('permission_role')->whereIn('permission_id', $permIds)->delete();
        DB::table('permissions')->whereIn('id', $permIds)->delete();
    }
};
