<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'doctor_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('doctor_id', 80)->nullable()->after('company_id');
                $table->index(['company_id', 'doctor_id']);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'doctor_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropIndex(['company_id', 'doctor_id']);
                $table->dropColumn('doctor_id');
            });
        }
    }
};
