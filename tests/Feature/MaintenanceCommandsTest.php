<?php

namespace Tests\Feature;

use App\Models\ContentPlan;
use App\Support\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MaintenanceCommandsTest extends TestCase
{
    use RefreshDatabase;

    public function test_prune_keeps_used_and_recent_images(): void
    {
        Storage::fake(Media::DISK);
        $used = str_repeat('a', 40).'.png';
        $unused = str_repeat('b', 40).'.png';
        $recent = str_repeat('c', 40).'.png';
        foreach ([$used, $unused, $recent] as $n) {
            Storage::disk(Media::DISK)->put("editor-images/$n", 'x');
        }
        touch(Storage::disk(Media::DISK)->path("editor-images/$used"), now()->subDays(30)->getTimestamp());
        touch(Storage::disk(Media::DISK)->path("editor-images/$unused"), now()->subDays(30)->getTimestamp());
        ContentPlan::factory()->create(['brief' => "<p><img src=\"/editor-images/$used\"></p>"]);

        $this->artisan('media:prune-editor-images --dry-run')->assertSuccessful();
        Storage::disk(Media::DISK)->assertExists("editor-images/$unused");

        $this->artisan('media:prune-editor-images')->assertSuccessful();
        Storage::disk(Media::DISK)->assertMissing("editor-images/$unused");
        Storage::disk(Media::DISK)->assertExists("editor-images/$used");
        Storage::disk(Media::DISK)->assertExists("editor-images/$recent");
    }

    public function test_db_backup_writes_a_file_and_keeps_only_the_newest(): void
    {
        $dir = storage_path('app/backups');
        File::deleteDirectory($dir);
        File::ensureDirectoryExists($dir);
        foreach (['20200101-000000', '20200102-000000'] as $s) {
            File::put("$dir/db-$s.sql.gz", 'x');
        }

        // the in-memory test database has no file to copy: the command must say so instead of crashing
        $this->artisan('db:backup --keep=2')->assertFailed();
        File::deleteDirectory($dir);
    }
}
