<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brand_digital_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->string('platform', 30);
            $table->string('username', 150)->nullable();
            $table->string('url', 500);
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('custom_content_types', function (Blueprint $table) {
            $table->id();
            $table->string('label', 60);
            $table->boolean('has_text')->default(true);
            $table->unsignedTinyInteger('max_media')->default(10);
            $table->timestamps();
        });

        Schema::table('brands', function (Blueprint $table) {
            // false = content media of this brand may only be Google Drive links (nothing is uploaded to the server).
            $table->boolean('content_media_upload')->default(true)->after('previous_storage');
        });
    }

    public function down(): void
    {
        Schema::table('brands', fn (Blueprint $t) => $t->dropColumn('content_media_upload'));
        Schema::dropIfExists('custom_content_types');
        Schema::dropIfExists('brand_digital_assets');
    }
};
