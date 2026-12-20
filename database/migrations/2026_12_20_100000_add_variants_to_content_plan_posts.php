<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Extra caption texts to choose from (Meta Ads).
        Schema::table('content_plan_posts', function (Blueprint $table) {
            $table->json('variants')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('content_plan_posts', function (Blueprint $table) {
            $table->dropColumn('variants');
        });
    }
};
