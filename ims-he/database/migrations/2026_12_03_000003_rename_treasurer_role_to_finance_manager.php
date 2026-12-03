<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * "Treasurer" is now called "Finance Manager". Users point at their role by name,
 * so existing accounts and employee positions must be renamed too.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $treasurer = DB::table('roles')->where('role_name', 'Treasurer')->first();
            $financeManager = DB::table('roles')->where('role_name', 'Finance Manager')->first();

            if ($treasurer && $financeManager) {
                $permissions = DB::table('role_permissions')
                    ->where('role_id', $treasurer->role_id)
                    ->get()
                    ->map(fn ($permission) => [
                        'role_id' => $financeManager->role_id,
                        'permission' => $permission->permission,
                    ])
                    ->all();

                if ($permissions !== []) {
                    DB::table('role_permissions')->insertOrIgnore($permissions);
                }

                DB::table('roles')->where('role_id', $treasurer->role_id)->delete();
            } elseif ($treasurer) {
                DB::table('roles')->where('role_id', $treasurer->role_id)->update(['role_name' => 'Finance Manager']);
            }

            DB::table('users')->where('role', 'Treasurer')->update(['role' => 'Finance Manager']);
            DB::table('employees')->where('position', 'Treasurer')->update(['position' => 'Finance Manager']);
        });
    }

    public function down(): void
    {
        throw new \LogicException('This role rename may merge permissions and cannot be safely reversed.');
    }
};
