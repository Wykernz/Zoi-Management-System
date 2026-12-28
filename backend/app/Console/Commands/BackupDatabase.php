<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

class BackupDatabase extends Command
{
    protected $signature = 'zoi:backup-db {--keep=14 : Number of recent backup files to keep}';

    protected $description = 'Create a compressed MySQL backup inside storage/app/private/backups and prune old dumps.';

    public function handle(): int
    {
        $connectionName = config('database.default');
        $connection = config("database.connections.{$connectionName}");
        $driver = $connection['driver'] ?? null;

        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            $this->warn("Database driver [{$driver}] is not MySQL/MariaDB. Skipping mysqldump backup.");

            return self::FAILURE;
        }

        $backupDir = storage_path('app/private/backups');
        File::ensureDirectoryExists($backupDir);

        $timestamp = now()->format('Ymd_His');
        $sqlPath = "{$backupDir}/zoi_db_{$timestamp}.sql";
        $binary = (string) env('MYSQLDUMP_BINARY', 'mysqldump');

        $command = [
            $binary,
            '--host='.(string) ($connection['host'] ?? '127.0.0.1'),
            '--port='.(string) ($connection['port'] ?? '3306'),
            '--user='.(string) ($connection['username'] ?? 'root'),
            '--single-transaction',
            '--quick',
            '--lock-tables=false',
            '--routines',
            '--triggers',
            (string) $connection['database'],
        ];

        $env = array_merge($_ENV, [
            // Pass password via environment variable so it never appears in process lists or CLI logs
            'MYSQL_PWD' => (string) ($connection['password'] ?? ''),
        ]);

        $process = new Process($command, null, $env);
        $process->setTimeout(300);

        $outputHandle = fopen($sqlPath, 'w');
        if ($outputHandle === false) {
            $this->error("Could not open backup output file: {$sqlPath}");

            return self::FAILURE;
        }

        $process->run(function (string $type, string $buffer) use ($outputHandle): void {
            if ($type === Process::OUT) {
                fwrite($outputHandle, $buffer);
            }
        });

        fclose($outputHandle);

        if (! $process->isSuccessful()) {
            File::delete($sqlPath);
            $this->error('Database backup failed: '.trim($process->getErrorOutput()));

            return self::FAILURE;
        }

        $finalPath = $sqlPath;
        if (function_exists('gzopen')) {
            $gzPath = "{$sqlPath}.gz";
            $source = fopen($sqlPath, 'r');
            $target = gzopen($gzPath, 'wb9');

            if ($source && $target) {
                while (! feof($source)) {
                    gzwrite($target, (string) fread($source, 65536));
                }
                fclose($source);
                gzclose($target);
                File::delete($sqlPath);
                $finalPath = $gzPath;
            }
        }

        $keep = max(1, (int) $this->option('keep'));
        $this->pruneOldBackups($backupDir, $keep);

        $this->info('Database backup created: '.$finalPath);

        return self::SUCCESS;
    }

    private function pruneOldBackups(string $backupDir, int $keep): void
    {
        $files = collect(File::files($backupDir))
            ->filter(fn ($file) => str_starts_with($file->getFilename(), 'zoi_db_'))
            ->sortByDesc(fn ($file) => $file->getMTime())
            ->values();

        $files->slice($keep)->each(function ($oldFile): void {
            File::delete($oldFile->getPathname());
        });
    }
}
