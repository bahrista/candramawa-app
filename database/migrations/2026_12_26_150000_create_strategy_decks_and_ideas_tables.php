<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_ideas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained('brands')->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('title', 255);
            $table->foreignId('content_pillar_id')->nullable()->constrained('brand_content_pillars')->nullOnDelete();
            $table->string('status', 32)->default('draft');
            $table->longText('brief')->nullable();
            $table->json('brief_references')->nullable();
            $table->json('content_types')->nullable();
            $table->json('posts')->nullable();
            $table->foreignId('converted_content_plan_id')->nullable()->constrained('content_plans')->nullOnDelete();
            $table->timestamps();

            $table->index(['brand_id', 'status']);
            $table->index('created_by');
        });

        Schema::create('strategy_decks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained('brands')->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('title', 255);
            $table->string('subtitle', 255)->nullable();
            $table->string('status', 32)->default('draft');
            $table->string('theme_color', 16)->nullable();
            $table->string('period_type', 32)->default('monthly');
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->longText('sections');
            $table->string('share_token', 64)->nullable()->unique();
            $table->timestamps();

            $table->index(['brand_id', 'status']);
            $table->index('created_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('strategy_decks');
        Schema::dropIfExists('content_ideas');
    }
};
