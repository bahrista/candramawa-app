<?php

namespace App\Console\Commands;

use App\Models\Brand;
use App\Support\Media;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

#[Signature('media:copy {--from=local : Disk to copy from} {--to=media : Disk to copy to} {--brand= : Brand id: copy that brand\'s files from the shared storage to its own S3} {--dry-run : Only list what would be copied}')]
#[Description('Copy uploaded files (avatars, logos) to the configured media storage, e.g. after switching to S3')]
class CopyMedia extends Command
{
    public function handle(): int
    {
        if ($this->option('brand') !== null) {
            return $this->copyBrand((int) $this->option('brand'));
        }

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

    private function copyBrand(int $id): int
    {
        $brand = Brand::withTrashed()->find($id);
        if ($brand === null || $brand->storageDisk() === null) {
            $this->error('That brand does not exist or has no S3 storage of its own.');

            return self::FAILURE;
        }

        $from = Media::previousForBrand($brand) ?? Media::disk();
        [$copied, $failed] = Media::copyBrandFiles($brand, $from, Media::forBrand($brand));
        if (! $failed && $brand->previous_storage) {
            $brand->previous_storage = null;
            $brand->save();
        }
        $this->info("Done. {$copied} copied, {$failed} failed.");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
