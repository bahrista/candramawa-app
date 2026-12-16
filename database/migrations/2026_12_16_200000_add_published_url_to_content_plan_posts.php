<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Link to the live post on the platform, filled in by the publisher.
        Schema::table('content_plan_posts', function (Blueprint $table) {
            $table->string('published_url', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('content_plan_posts', function (Blueprint $table) {
            $table->dropColumn('published_url');
        });
    }
};
