<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('tenants')->whereNull('primary_color')->update([
            'primary_color' => '#1D4ED8',
        ]);
        DB::table('tenants')->whereNull('secondary_color')->update([
            'secondary_color' => '#0EA5E9',
        ]);

        DB::statement("ALTER TABLE tenants MODIFY primary_color VARCHAR(7) NULL DEFAULT '#1D4ED8'");
        DB::statement("ALTER TABLE tenants MODIFY secondary_color VARCHAR(7) NULL DEFAULT '#0EA5E9'");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE tenants MODIFY primary_color VARCHAR(7) NULL');
        DB::statement('ALTER TABLE tenants MODIFY secondary_color VARCHAR(7) NULL');
    }
};
