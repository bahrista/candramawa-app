<?php

namespace App\Console\Commands;

use App\Support\Media;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('media:prune-editor-images {--days=7 : Only remove images older than this many days} {--dry-run : Only list what would be removed}')]
#[Description('Remove text-editor images that no brief, knowledge item or product uses any more')]
class PruneEditorImages extends Command
{
    /** Columns whose rich text can embed editor images. */
    private const COLUMNS = [
        'content_plans' => ['brief'],
        'brand_knowledge_items' => ['content'],
        'brand_products' => ['description', 'key_benefits'],
    ];

    public function handle(): int
    {
        $used = [];
        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                DB::table($table)->whereNotNull($column)->where($column, 'like', '%editor-images%')->select($column)->orderBy($column)->each(function ($row) use (&$used, $column) {
                    preg_match_all('/[A-Za-z0-9]{40}\.(?:jpg|png|webp|gif)/', (string) $row->$column, $m);
                    foreach ($m[0] as $name) {
                        $used[$name] = true;
                    }
                });
            }
        }

        $disk = Media::disk();
        $cutoff = now()->subDays(max(0, (int) $this->option('days')))->getTimestamp();
        $removed = 0;

        foreach ($disk->files('editor-images') as $path) {
            if (isset($used[basename($path)]) || $disk->lastModified($path) > $cutoff) {
                continue;
            }

            $this->line(($this->option('dry-run') ? 'Would remove ' : 'Removing ').$path);
            if (! $this->option('dry-run')) {
                $disk->delete($path);
            }
            $removed++;
        }

        $this->info(($this->option('dry-run') ? 'Unused images: ' : 'Removed: ').$removed);

        return self::SUCCESS;
    }
}
