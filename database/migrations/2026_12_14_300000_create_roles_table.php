<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 30)->unique();
            $table->string('name', 60);
            $table->string('description', 200)->nullable();
            $table->json('permissions');
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });

        // The two built-in roles. Superadmin always has every permission, whatever is stored here.
        $now = now();
        DB::table('roles')->insert([
            ['slug' => 'superadmin', 'name' => 'Superadmin', 'description' => 'Full access to everything.', 'permissions' => json_encode(['users.manage', 'settings.manage', 'activity.view']), 'is_system' => true, 'created_at' => $now, 'updated_at' => $now],
            ['slug' => 'user', 'name' => 'User', 'description' => 'Works with brands and content plans.', 'permissions' => json_encode([]), 'is_system' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('roles');
    }
};
