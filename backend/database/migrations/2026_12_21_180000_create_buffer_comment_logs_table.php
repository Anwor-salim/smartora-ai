<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('buffer_comment_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('engagement_id', 180);
            $table->string('channel_id', 160);
            $table->string('channel_service', 64)->nullable();
            $table->string('post_id', 160)->nullable();
            $table->string('author_username', 160)->nullable();
            $table->text('comment_text');
            $table->text('reply_text')->nullable();
            $table->string('status', 32)->default('replied')->index();
            $table->text('error_message')->nullable();
            $table->foreignId('conversation_id')->nullable()->constrained('conversations')->nullOnDelete();
            $table->timestamp('replied_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'engagement_id']);
            $table->index(['company_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('buffer_comment_logs');
    }
};
