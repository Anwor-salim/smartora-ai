<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('instagram_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('catalog_item_id')->nullable()->constrained('catalog_items')->nullOnDelete();
            $table->string('post_type', 20)->default('feed'); // feed, carousel, story
            $table->text('caption')->nullable();
            $table->json('media_urls');
            $table->string('instagram_container_id')->nullable();
            $table->string('instagram_media_id')->nullable();
            $table->string('permalink')->nullable();
            $table->string('status', 20)->default('draft'); // draft, scheduled, published, failed
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->text('error_message')->nullable();
            $table->unsignedInteger('comments_count')->default(0);
            $table->unsignedInteger('dm_inquiries_count')->default(0);
            $table->unsignedInteger('orders_count')->default(0);
            $table->decimal('orders_revenue', 12, 2)->default(0);
            $table->timestamps();

            $table->index(['company_id', 'instagram_media_id']);
            $table->index(['status', 'scheduled_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instagram_posts');
    }
};
