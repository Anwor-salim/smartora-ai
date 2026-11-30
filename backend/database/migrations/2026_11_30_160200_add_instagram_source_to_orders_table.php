<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('catalog_item_id')->nullable()->after('company_id')->constrained('catalog_items')->nullOnDelete();
            $table->foreignId('instagram_post_id')->nullable()->after('catalog_item_id')->constrained('instagram_posts')->nullOnDelete();
            $table->string('instagram_media_id')->nullable()->after('instagram_post_id');
            $table->unsignedInteger('quantity')->default(1)->after('items_summary');
            $table->string('variant_choice')->nullable()->after('quantity');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('instagram_post_id');
            $table->dropConstrainedForeignId('catalog_item_id');
            $table->dropColumn(['instagram_media_id', 'quantity', 'variant_choice']);
        });
    }
};
