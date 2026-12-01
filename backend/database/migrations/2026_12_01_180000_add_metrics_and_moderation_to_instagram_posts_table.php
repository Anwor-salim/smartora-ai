<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('instagram_posts', function (Blueprint $table) {
            if (!Schema::hasColumn('instagram_posts', 'likes_count')) {
                $table->unsignedInteger('likes_count')->default(0)->after('comments_count');
            }
            if (!Schema::hasColumn('instagram_posts', 'views_count')) {
                $table->unsignedInteger('views_count')->default(0)->after('likes_count');
            }
            if (!Schema::hasColumn('instagram_posts', 'reach_count')) {
                $table->unsignedInteger('reach_count')->default(0)->after('views_count');
            }
            if (!Schema::hasColumn('instagram_posts', 'saved_count')) {
                $table->unsignedInteger('saved_count')->default(0)->after('reach_count');
            }
            if (!Schema::hasColumn('instagram_posts', 'shares_count')) {
                $table->unsignedInteger('shares_count')->default(0)->after('saved_count');
            }
            if (!Schema::hasColumn('instagram_posts', 'replies_count')) {
                $table->unsignedInteger('replies_count')->default(0)->after('shares_count');
            }
            if (!Schema::hasColumn('instagram_posts', 'exits_count')) {
                $table->unsignedInteger('exits_count')->default(0)->after('replies_count');
            }
            if (!Schema::hasColumn('instagram_posts', 'comments_enabled')) {
                $table->boolean('comments_enabled')->default(true)->after('exits_count');
            }
            if (!Schema::hasColumn('instagram_posts', 'is_story_expired')) {
                $table->boolean('is_story_expired')->default(false)->after('comments_enabled');
            }
            if (!Schema::hasColumn('instagram_posts', 'admin_notes')) {
                $table->text('admin_notes')->nullable()->after('error_message');
            }
            if (!Schema::hasColumn('instagram_posts', 'last_synced_at')) {
                $table->timestamp('last_synced_at')->nullable()->after('admin_notes');
            }
        });
    }

    public function down(): void
    {
        Schema::table('instagram_posts', function (Blueprint $table) {
            $cols = [
                'likes_count', 'views_count', 'reach_count', 'saved_count',
                'shares_count', 'replies_count', 'exits_count', 'comments_enabled',
                'is_story_expired', 'admin_notes', 'last_synced_at',
            ];
            foreach ($cols as $col) {
                if (Schema::hasColumn('instagram_posts', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
