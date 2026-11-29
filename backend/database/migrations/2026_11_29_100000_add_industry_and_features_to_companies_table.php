<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            if (!Schema::hasColumn('companies', 'industry_type')) {
                $table->string('industry_type')->nullable()->default('custom')->after('slug');
            }
            if (!Schema::hasColumn('companies', 'enabled_channels')) {
                $table->json('enabled_channels')->nullable()->after('industry_type');
            }
            if (!Schema::hasColumn('companies', 'enabled_modules')) {
                $table->json('enabled_modules')->nullable()->after('enabled_channels');
            }
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['industry_type', 'enabled_channels', 'enabled_modules']);
        });
    }
};
