<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            if (!Schema::hasColumn('appointments', 'stadium_name')) {
                $table->string('stadium_name', 120)->nullable()->after('doctor_name');
            }
            if (!Schema::hasColumn('appointments', 'duration_hours')) {
                $table->unsignedTinyInteger('duration_hours')->default(1)->after('appointment_time');
            }
            if (!Schema::hasColumn('appointments', 'is_recurring')) {
                $table->boolean('is_recurring')->default(false)->after('duration_hours');
            }
            if (!Schema::hasColumn('appointments', 'recurring_group_id')) {
                $table->string('recurring_group_id', 40)->nullable()->index()->after('is_recurring');
            }
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $cols = array_filter(
                ['stadium_name', 'duration_hours', 'is_recurring', 'recurring_group_id'],
                fn ($c) => Schema::hasColumn('appointments', $c)
            );
            if ($cols) {
                $table->dropColumn($cols);
            }
        });
    }
};
