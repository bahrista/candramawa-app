<?php

namespace App\Console\Commands;

use App\Support\Media;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

#[Signature('media:copy {--from=local : Disk to copy from} {--to=media : Disk to copy to} {--dry-run : Only list what would be copied}')]
#[Description('Copy uploaded files (avatars, logos) to the configured media storage, e.g. after switching to S3')]
class CopyMedia extends Command
{
    public function handle(): int
    {
        $from = Storage::disk($this->option('from'));
        $to = Storage::disk($this->option('to'));
        $copied = $skipped = 0;

        foreach (Media::FOLDERS as $folder) {
            foreach ($from->allFiles($folder) as $path) {
                if ($to->exists($path)) {
                    $skipped++;

                    continue;
                }

                if (! $this->option('dry-run')) {
                    $stream = $from->readStream($path);
                    $to->writeStream($path, $stream);
                    is_resource($stream) && fclose($stream);
                }
                $copied++;
                $this->line(($this->option('dry-run') ? 'would copy ' : 'copied ').$path);
            }
        }

        $this->info("Done. {$copied} copied, {$skipped} already there.");

        return self::SUCCESS;
    }
}
