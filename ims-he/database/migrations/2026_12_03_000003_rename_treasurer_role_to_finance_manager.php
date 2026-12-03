<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * "Treasurer" is now called "Finance Manager". Users point at their role by name,
 * so existing accounts, role records and employee positions must be renamed too.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            DB::table('roles')->where('role_name', 'Treasurer')->update(['role_name' => 'Finance Manager']);
            DB::table('users')->where('role', 'Treasurer')->update(['role' => 'Finance Manager']);
            DB::table('employees')->where('position', 'Treasurer')->update(['position' => 'Finance Manager']);
            DB::table('users')->where('email', 'treasurer@example.com')->update(['email' => 'finance.manager@example.com']);
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            DB::table('roles')->where('role_name', 'Finance Manager')->update(['role_name' => 'Treasurer']);
            DB::table('users')->where('role', 'Finance Manager')->update(['role' => 'Treasurer']);
            DB::table('employees')->where('position', 'Finance Manager')->update(['position' => 'Treasurer']);
            DB::table('users')->where('email', 'finance.manager@example.com')->update(['email' => 'treasurer@example.com']);
        });
    }
};
