<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * "Inventory Clerk" is now called "Procurement Clerk". Users point at their role
 * by name, so existing accounts, role records and employee positions must be renamed too.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            DB::table('roles')->where('role_name', 'Inventory Clerk')->update(['role_name' => 'Procurement Clerk']);
            DB::table('users')->where('role', 'Inventory Clerk')->update(['role' => 'Procurement Clerk']);
            DB::table('employees')->where('position', 'Inventory Clerk')->update(['position' => 'Procurement Clerk']);
            DB::table('users')->where('email', 'clerk@example.com')->update(['email' => 'procurement.clerk@example.com']);
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            DB::table('roles')->where('role_name', 'Procurement Clerk')->update(['role_name' => 'Inventory Clerk']);
            DB::table('users')->where('role', 'Procurement Clerk')->update(['role' => 'Inventory Clerk']);
            DB::table('employees')->where('position', 'Procurement Clerk')->update(['position' => 'Inventory Clerk']);
            DB::table('users')->where('email', 'procurement.clerk@example.com')->update(['email' => 'clerk@example.com']);
        });
    }
};
