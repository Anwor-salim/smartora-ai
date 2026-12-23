<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('doctor_absences')) {
            Schema::create('doctor_absences', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('doctor_id', 80);
                $table->string('doctor_name', 150);
                $table->date('absence_date');
                $table->string('shift', 20)->default('morning'); // morning | evening
                $table->string('shift_label', 80)->nullable();
                $table->string('shift_start_time', 10)->nullable();
                $table->text('reason');
                $table->unsignedInteger('affected_appointments_count')->default(0);
                $table->string('status', 30)->default('active'); // active | acknowledged | cancelled
                $table->timestamp('submitted_at')->nullable();
                $table->timestamp('acknowledged_at')->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('patients_notified_at')->nullable();
                $table->timestamps();

                $table->index(['company_id', 'absence_date', 'doctor_id', 'shift'], 'idx_doctor_absences_lookup');
                $table->index(['company_id', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('doctor_absences');
    }
};
