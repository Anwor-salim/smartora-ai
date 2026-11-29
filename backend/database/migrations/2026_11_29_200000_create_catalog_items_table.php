<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 180);
            $table->string('category', 100)->nullable();
            $table->string('sku', 60)->nullable();
            $table->decimal('price', 12, 2)->default(0);
            $table->string('currency', 20)->default('ر.س');
            $table->text('description')->nullable();
            $table->boolean('is_available')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['company_id', 'is_available']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_items');
    }
};
