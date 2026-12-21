<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('catalog_item_id')->nullable()->constrained('catalog_items')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('provider', 32)->default('buffer');
            $table->string('channel_id', 160);
            $table->string('channel_name', 160)->nullable();
            $table->string('channel_service', 64)->nullable();
            $table->text('text');
            $table->json('media_urls')->nullable();
            $table->string('scheduling_mode', 32)->default('addToQueue');
            $table->timestamp('scheduled_at')->nullable();
            $table->string('status', 32)->default('pending')->index();
            $table->string('buffer_post_id', 160)->nullable();
            $table->string('buffer_due_at', 64)->nullable();
            $table->text('error_message')->nullable();
            $table->json('raw_response')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_posts');
    }
};
