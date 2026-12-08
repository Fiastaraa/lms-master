<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->enum('interval', ['monthly', 'yearly']);
            $table->unsignedBigInteger('price_idr')->default(0);
            $table->decimal('yearly_discount_percent', 5, 2)->default(0);
            $table->unsignedInteger('student_limit')->default(500);
            $table->unsignedInteger('storage_quota_mb')->default(5120);
            $table->unsignedSmallInteger('max_upload_mb')->default(20);
            $table->boolean('has_online_class_addon')->default(false);
            $table->unsignedBigInteger('addon_price_idr')->default(0);
            $table->boolean('is_freepass')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plans');
    }
};
