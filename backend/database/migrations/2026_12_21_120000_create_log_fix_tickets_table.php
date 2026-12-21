<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('log_fix_tickets', function (Blueprint $table) {
            $table->id();
            $table->string('log_fingerprint', 64)->index();
            $table->string('log_file', 160)->default('laravel.log');
            $table->string('log_level', 32)->default('error');
            $table->string('log_timestamp', 64)->nullable();
            $table->text('log_message');
            $table->longText('log_context')->nullable();

            $table->string('status', 32)->default('analyzing')->index();
            $table->string('severity', 32)->nullable();
            $table->boolean('needs_code_fix')->default(true);

            $table->text('analysis_summary')->nullable();
            $table->text('root_cause')->nullable();
            $table->text('proposed_plan')->nullable();
            $table->json('affected_files')->nullable();

            $table->text('admin_note')->nullable();
            $table->string('fix_mode', 24)->default('pr');

            $table->text('fix_summary')->nullable();
            $table->string('git_branch', 160)->nullable();
            $table->string('git_commit', 64)->nullable();
            $table->longText('git_diff')->nullable();
            $table->string('pr_url', 500)->nullable();
            $table->unsignedInteger('pr_number')->nullable();
            $table->longText('verification_output')->nullable();
            $table->longText('agent_logs')->nullable();
            $table->text('error_message')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('analyzed_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('log_fix_tickets');
    }
};
