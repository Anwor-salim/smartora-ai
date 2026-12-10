<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dental_patients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('phone', 32)->index();
            $table->string('gender', 20)->nullable();
            $table->unsignedSmallInteger('age')->nullable();
            $table->json('medical_alerts')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'phone']);
        });

        Schema::create('dental_treatment_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('dental_patient_id')->constrained('dental_patients')->cascadeOnDelete();
            $table->string('title', 180);
            $table->string('tooth_number', 50)->nullable();
            $table->string('procedure_type', 40)->default('other');
            $table->string('doctor_name', 120)->nullable();
            $table->unsignedTinyInteger('planned_sessions_count')->default(1);
            $table->decimal('total_cost', 10, 2)->default(0);
            $table->decimal('paid_amount', 10, 2)->default(0);
            $table->string('status', 30)->default('active');
            $table->timestamps();
        });

        Schema::create('dental_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('dental_treatment_plan_id')->constrained('dental_treatment_plans')->cascadeOnDelete();
            $table->foreignId('dental_patient_id')->constrained('dental_patients')->cascadeOnDelete();
            $table->foreignId('appointment_id')->nullable()->constrained('appointments')->nullOnDelete();
            $table->unsignedTinyInteger('session_number')->default(1);
            $table->string('title', 180);
            $table->string('doctor_name', 120)->nullable();
            $table->date('session_date')->nullable();
            $table->text('notes')->nullable();
            $table->text('post_care_instructions')->nullable();
            $table->decimal('paid_in_session', 10, 2)->default(0);
            $table->string('status', 30)->default('completed');
            $table->date('next_session_date')->nullable();
            $table->string('next_session_time', 30)->nullable();
            $table->timestamps();
        });

        Schema::create('dental_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('dental_patient_id')->constrained('dental_patients')->cascadeOnDelete();
            $table->foreignId('dental_session_id')->nullable()->constrained('dental_sessions')->cascadeOnDelete();
            $table->string('title', 180);
            $table->string('category', 40)->default('xray');
            $table->string('file_path');
            $table->string('mime_type', 100)->nullable();
            $table->unsignedInteger('file_size')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dental_attachments');
        Schema::dropIfExists('dental_sessions');
        Schema::dropIfExists('dental_treatment_plans');
        Schema::dropIfExists('dental_patients');
    }
};
