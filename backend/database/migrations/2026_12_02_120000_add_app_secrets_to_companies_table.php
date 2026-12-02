<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('meta_app_secret')->nullable()->after('meta_verify_token');
            $table->string('instagram_app_secret')->nullable()->after('instagram_verify_token');
            $table->string('messenger_app_secret')->nullable()->after('messenger_verify_token');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn([
                'meta_app_secret',
                'instagram_app_secret',
                'messenger_app_secret',
            ]);
        });
    }
};
