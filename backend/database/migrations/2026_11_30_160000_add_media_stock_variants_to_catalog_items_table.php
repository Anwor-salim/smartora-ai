<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog_items', function (Blueprint $table) {
            $table->text('image_url')->nullable()->after('description');
            $table->json('gallery_urls')->nullable()->after('image_url');
            $table->integer('stock_quantity')->nullable()->after('gallery_urls');
            $table->json('variants')->nullable()->after('stock_quantity');
        });
    }

    public function down(): void
    {
        Schema::table('catalog_items', function (Blueprint $table) {
            $table->dropColumn(['image_url', 'gallery_urls', 'stock_quantity', 'variants']);
        });
    }
};
