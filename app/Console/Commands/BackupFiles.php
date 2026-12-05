<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

/**
 * Nightly backup of uploaded files: listing photos and avatars (storage/app/public)
 * and private documents such as IDs, chat photos and dispute evidence
 * (storage/app/private). One tar.gz per night next to the database dumps.
 */
class BackupFiles extends Command
{
    protected $signature = 'backup:files {--keep=14 : Days of backups to keep}';

    protected $description = 'Archive uploaded files to storage/app/backups and prune old archives';

    public function handle(): int
    {
        $directory = storage_path('app/backups');
        if (! is_dir($directory)) {
            mkdir($directory, 0750, true);
        }

        $folders = array_values(array_filter(['public', 'private'], fn ($f) => is_dir(storage_path('app/'.$f))));
        if ($folders === []) {
            $this->error('Nothing to back up: storage/app/public and storage/app/private are missing.');

            return self::FAILURE;
        }

        $file = $directory.'/urbanbnb-files-'.now()->format('Y-m-d-His').'.tar.gz';
        $process = new Process(['tar', '--force-local', '-czf', $file, '-C', storage_path('app'), ...$folders], null, null, null, 900);

        $this->info('Archiving '.implode(' and ', $folders).'…');
        $process->run();

        if (! $process->isSuccessful() || ! file_exists($file) || filesize($file) === 0) {
            @unlink($file);
            $this->error('Backup failed: '.trim($process->getErrorOutput() ?: 'empty archive'));
            report(new \RuntimeException('Files backup failed: '.$process->getErrorOutput()));

            return self::FAILURE;
        }

        // Holds ID documents: readable by this account only.
        chmod($file, 0600);

        $size = round(filesize($file) / 1048576, 2);
        $this->info("Written: {$file} ({$size} MB)");

        $cutoff = now()->subDays(max(1, (int) $this->option('keep')))->timestamp;
        $kept = 0;
        foreach (glob($directory.'/urbanbnb-files-*.tar.gz') ?: [] as $path) {
            if (filemtime($path) < $cutoff) {
                @unlink($path);

                continue;
            }
            $kept++;
        }
        $this->line("Kept {$kept} file backups, removed the rest.");
        $this->line('Restore with:');
        $this->line('  tar -xzf '.$file.' -C '.storage_path('app'));

        return self::SUCCESS;
    }
}
