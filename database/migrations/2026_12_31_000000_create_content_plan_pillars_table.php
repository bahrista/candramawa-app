<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_plan_pillars', function (Blueprint $table) {
            $table->foreignId('content_plan_id')->constrained('content_plans')->cascadeOnDelete();
            $table->foreignId('brand_content_pillar_id')->constrained('brand_content_pillars')->restrictOnDelete();
            $table->primary(['content_plan_id', 'brand_content_pillar_id']);
            $table->index('brand_content_pillar_id');
        });

        DB::table('content_plans')
            ->whereNotNull('content_pillar_id')
            ->orderBy('id')
            ->select(['id', 'content_pillar_id'])
            ->chunkById(500, function ($plans) {
                $rows = [];
                foreach ($plans as $plan) {
                    $rows[] = [
                        'content_plan_id' => $plan->id,
                        'brand_content_pillar_id' => $plan->content_pillar_id,
                    ];
                }

                if ($rows !== []) {
                    DB::table('content_plan_pillars')->insertOrIgnore($rows);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_plan_pillars');
    }
};
