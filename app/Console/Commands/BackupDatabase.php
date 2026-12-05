<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

/**
 * Nightly database backup, with no package to install.
 *
 * Deliberately plain: mysqldump, gzip, keep N days, delete older. A backup you
 * cannot restore is not a backup, so the command prints the exact restore line
 * for the file it just wrote.
 */
class BackupDatabase extends Command
{
    protected $signature = 'backup:database {--keep=14 : Days of backups to keep}';

    protected $description = 'Dump the database to storage/app/backups and prune old files';

    public function handle(): int
    {
        $connection = config('database.default');
        $db = config("database.connections.{$connection}");

        if (($db['driver'] ?? null) !== 'mysql') {
            $this->error('This command handles MySQL. Current driver: '.($db['driver'] ?? 'none'));

            return self::FAILURE;
        }

        $directory = storage_path('app/backups');
        if (! is_dir($directory)) {
            mkdir($directory, 0750, true);
        }

        $file = $directory.'/urbanbnb-'.now()->format('Y-m-d-His').'.sql.gz';

        // The password goes through the environment, not the command line, so it
        // does not appear in the process list for every user on the box.
        // Symfony only fills in placeholders written inside double quotes: "${:NAME}".
        $process = Process::fromShellCommandline(
            'mysqldump --host="${:DB_HOST}" --port="${:DB_PORT}" --user="${:DB_USER}" '
            .'--single-transaction --quick --routines --events --no-tablespaces '
            .'"${:DB_NAME}" | gzip > "${:OUT}"',
            null,
            [
                'MYSQL_PWD' => $db['password'] ?? '',
                'DB_HOST' => $db['host'],
                'DB_PORT' => (string) $db['port'],
                'DB_USER' => $db['username'],
                'DB_NAME' => $db['database'],
                'OUT' => $file,
            ],
            null,
            600,
        );

        $this->info('Backing up '.$db['database'].'…');
        $process->run();

        if (! $process->isSuccessful() || ! file_exists($file) || filesize($file) < 1024) {
            @unlink($file);
            $this->error('Backup failed: '.trim($process->getErrorOutput() ?: 'empty dump'));
            report(new \RuntimeException('Database backup failed: '.$process->getErrorOutput()));

            return self::FAILURE;
        }

        // Holds users' details and password hashes: readable by this account only.
        chmod($file, 0600);

        $size = round(filesize($file) / 1048576, 2);
        $this->info("Written: {$file} ({$size} MB)");

        $kept = $this->prune((int) $this->option('keep'), $directory);
        $this->line("Kept {$kept} backups, removed the rest.");

        $this->newLine();
        $this->line('Restore with:');
        $this->line("  gunzip < {$file} | mysql -u {$db['username']} -p {$db['database']}");
        $this->newLine();
        $this->warn('A backup on the same server is not a backup: backup:offsite copies these off the machine.');

        return self::SUCCESS;
    }

    private function prune(int $days, string $directory): int
    {
        $cutoff = now()->subDays(max(1, $days))->timestamp;
        $kept = 0;

        foreach (glob($directory.'/urbanbnb-*.sql.gz') ?: [] as $path) {
            if (filemtime($path) < $cutoff) {
                @unlink($path);

                continue;
            }
            $kept++;
        }

        return $kept;
    }
}
