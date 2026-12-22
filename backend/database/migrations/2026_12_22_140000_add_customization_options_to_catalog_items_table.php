<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('catalog_items', 'customization_options')) {
            Schema::table('catalog_items', function (Blueprint $table) {
                $table->json('customization_options')->nullable()->after('variants');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('catalog_items', 'customization_options')) {
            Schema::table('catalog_items', function (Blueprint $table) {
                $table->dropColumn('customization_options');
            });
        }
    }
};
