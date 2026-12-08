<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('logo_path')->nullable();
            $table->string('primary_color', 7)->nullable();
            $table->string('secondary_color', 7)->nullable();
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->boolean('is_freepass')->default(false);
            $table->date('subscription_ends_at')->nullable();
            $table->date('grace_ends_at')->nullable();
            $table->boolean('online_class_addon')->default(false);
            $table->timestamps();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};
