<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Entries after the first one of a thread (Threads, Twitter): [{caption, media_links}, ...]
        Schema::table('content_plan_posts', function (Blueprint $table) {
            $table->json('thread')->nullable()->after('note');
        });
    }

    public function down(): void
    {
        Schema::table('content_plan_posts', function (Blueprint $table) {
            $table->dropColumn('thread');
        });
    }
};
