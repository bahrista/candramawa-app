<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

#[Signature('db:backup {--keep=14 : How many backups to keep}')]
#[Description('Save a compressed copy of the database in storage/app/backups and remove old copies')]
class BackupDatabase extends Command
{
    public function handle(): int
    {
        $dir = storage_path('app/backups');
        File::ensureDirectoryExists($dir);
        $stamp = now()->format('Ymd-His');
        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            $source = DB::connection()->getDatabaseName();
            if (! is_file($source)) {
                $this->error('The SQLite database is in memory or missing; nothing to back up.');

                return self::FAILURE;
            }
            $target = "$dir/db-$stamp.sqlite.gz";
            $this->gzipFrom($target, fn ($gz) => gzwrite($gz, file_get_contents($source)));
        } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
            $target = "$dir/db-$stamp.sql.gz";
            $this->gzipFrom($target, fn ($gz) => $this->dumpMysql($gz));
        } else {
            $this->error("The $driver database is not supported by this command.");

            return self::FAILURE;
        }

        chmod($target, 0600);
        $this->info('Backup saved: '.basename($target).' ('.number_format(filesize($target) / 1024, 1).' KB)');
        $this->prune($dir, max(1, (int) $this->option('keep')));

        return self::SUCCESS;
    }

    private function gzipFrom(string $target, callable $write): void
    {
        $gz = gzopen($target, 'wb9');
        $write($gz);
        gzclose($gz);
    }

    /** Plain SQL dump written with PDO only, so it works on shared hosting without mysqldump. */
    private function dumpMysql($gz): void
    {
        $pdo = DB::connection()->getPdo();
        gzwrite($gz, '-- Candramawa backup '.now()->toDateTimeString()."\nSET FOREIGN_KEY_CHECKS=0;\nSET NAMES utf8mb4;\n\n");

        foreach (DB::select('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"') as $row) {
            $table = array_values((array) $row)[0];
            $quoted = '`'.str_replace('`', '``', $table).'`';
            $create = (array) DB::selectOne("SHOW CREATE TABLE $quoted");
            gzwrite($gz, "DROP TABLE IF EXISTS $quoted;\n".array_values($create)[1].";\n\n");

            DB::table($table)->orderByRaw('1')->chunk(500, function ($rows) use ($gz, $quoted, $pdo) {
                $values = $rows->map(fn ($r) => '('.collect((array) $r)->map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v))->implode(',').')');
                $columns = collect((array) $rows->first())->keys()->map(fn ($c) => '`'.$c.'`')->implode(',');
                gzwrite($gz, "INSERT INTO $quoted ($columns) VALUES\n".$values->implode(",\n").";\n");
            });
            gzwrite($gz, "\n");
        }

        gzwrite($gz, "SET FOREIGN_KEY_CHECKS=1;\n");
    }

    private function prune(string $dir, int $keep): void
    {
        $files = collect(File::files($dir))->filter(fn ($f) => str_starts_with($f->getFilename(), 'db-'))->sortByDesc(fn ($f) => $f->getFilename())->values();

        foreach ($files->slice($keep) as $old) {
            File::delete($old->getPathname());
            $this->line('Removed old backup '.$old->getFilename());
        }
    }
}
