<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('tenant_id')
                ->nullable()
                ->after('id')
                ->constrained()
                ->restrictOnDelete();

            $table->unique(['tenant_id', 'username']);
            $table->index(['tenant_id', 'email']);
        });

        // Partial unique indexes are not available on MySQL. A stored generated
        // column keeps "email unique per tenant when filled" and still allows
        // many students with a null email. Super admins (null tenant_id) share
        // the sentinel 0 so their emails stay unique too.
        DB::statement(<<<'SQL'
            ALTER TABLE users
            ADD email_unique_key VARCHAR(512)
            GENERATED ALWAYS AS (
                CASE
                    WHEN email IS NULL THEN NULL
                    ELSE CONCAT(IFNULL(tenant_id, '0'), ':', LOWER(email))
                END
            ) STORED
        SQL);

        Schema::table('users', function (Blueprint $table) {
            $table->unique('email_unique_key');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['email_unique_key']);
            $table->dropIndex(['tenant_id', 'email']);
            $table->dropUnique(['tenant_id', 'username']);
            $table->dropConstrainedForeignId('tenant_id');
            $table->dropColumn('email_unique_key');
        });
    }
};
