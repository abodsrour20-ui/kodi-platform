<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('lesson_progress', 'video_watch_anchor_at')) {
            Schema::table('lesson_progress', function (Blueprint $table) {
                $table->timestamp('video_watch_anchor_at', 6)->nullable()->after('played_ranges');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('lesson_progress', 'video_watch_anchor_at')) {
            Schema::table('lesson_progress', function (Blueprint $table) {
                $table->dropColumn('video_watch_anchor_at');
            });
        }
    }
};
