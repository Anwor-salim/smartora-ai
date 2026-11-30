<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->string('doctor_name')->nullable()->after('customer_phone');
            $table->string('clinic_specialty')->nullable()->after('doctor_name');
            $table->string('shift', 20)->nullable()->after('clinic_specialty');

            $table->index(
                ['company_id', 'appointment_date', 'doctor_name', 'shift'],
                'appt_company_date_doc_shift_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropIndex('appt_company_date_doc_shift_idx');
            $table->dropColumn(['doctor_name', 'clinic_specialty', 'shift']);
        });
    }
};
