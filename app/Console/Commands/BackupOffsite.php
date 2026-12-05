<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

/**
 * Copies storage/app/backups off the server with rclone (Google Drive), so a
 * lost server does not take its backups with it. Files already there are
 * skipped; copies older than keep_days are deleted from the remote.
 */
class BackupOffsite extends Command
{
    protected $signature = 'backup:offsite';

    protected $description = 'Copy storage/app/backups to the off-server rclone remote';

    public function handle(): int
    {
        $rclone = $this->rclone();
        $remote = (string) config('services.backup_offsite.remote');
        $keep = max(1, (int) config('services.backup_offsite.keep_days'));

        if ($rclone === null) {
            $this->error('rclone is not installed, so nothing was copied off the server.');
            report(new \RuntimeException('Off-server backup skipped: rclone is not installed'));

            return self::FAILURE;
        }

        $steps = [
            'Copying backups to '.$remote => [$rclone, 'copy', storage_path('app/backups'), $remote, '--include', 'urbanbnb-*'],
            "Removing copies older than {$keep} days" => [$rclone, 'delete', $remote, '--min-age', $keep.'d', '--include', 'urbanbnb-*'],
        ];

        foreach ($steps as $label => $command) {
            $this->info($label.'…');
            $process = new Process($command, null, null, null, 1800);
            $process->run();

            if (! $process->isSuccessful()) {
                $this->error($label.' failed: '.trim($process->getErrorOutput()));
                report(new \RuntimeException('Off-server backup failed: '.$process->getErrorOutput()));

                return self::FAILURE;
            }
        }

        $this->info('Done.');

        return self::SUCCESS;
    }

    /** The configured binary, else ~/bin/rclone (where it is installed on the server), else PATH. */
    private function rclone(): ?string
    {
        $candidates = array_filter([
            config('services.backup_offsite.rclone'),
            getenv('HOME') ? getenv('HOME').'/bin/rclone' : null,
        ]);
        foreach ($candidates as $path) {
            if (is_file($path) && is_executable($path)) {
                return $path;
            }
        }

        $which = new Process(['which', 'rclone']);
        $which->run();

        return $which->isSuccessful() ? trim($which->getOutput()) : null;
    }
}
