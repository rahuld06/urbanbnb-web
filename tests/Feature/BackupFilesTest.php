<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

final class BackupFilesTest extends TestCase
{
    private string $backups;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->useStoragePath(sys_get_temp_dir().'/ubb-backup-test-'.uniqid());
        File::ensureDirectoryExists(storage_path('app/public/listings'));
        File::ensureDirectoryExists(storage_path('app/private/kyc'));
        File::put(storage_path('app/public/listings/a.jpg'), 'photo');
        File::put(storage_path('app/private/kyc/id.pdf'), 'document');
        $this->backups = storage_path('app/backups');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path());
        parent::tearDown();
    }

    public function test_archives_public_and_private_uploads_and_prunes_old_archives(): void
    {
        File::ensureDirectoryExists($this->backups);
        $old = $this->backups.'/urbanbnb-files-2020-01-01-000000.tar.gz';
        File::put($old, 'old');
        touch($old, now()->subDays(20)->timestamp);
        $dbDump = $this->backups.'/urbanbnb-2020-01-01-000000.sql.gz';
        File::put($dbDump, 'db');
        touch($dbDump, now()->subDays(20)->timestamp);

        $this->artisan('backup:files')->assertSuccessful();

        $this->assertFileDoesNotExist($old);
        $this->assertFileExists($dbDump, 'database dumps are pruned by backup:database, not here');

        $archives = glob($this->backups.'/urbanbnb-files-*.tar.gz');
        $this->assertCount(1, $archives);

        $names = array_map(fn ($f) => $f->getFilename(), iterator_to_array(new \RecursiveIteratorIterator(new \PharData($archives[0]))));
        $this->assertContains('a.jpg', $names);
        $this->assertContains('id.pdf', $names);
    }

    public function test_offsite_copy_fails_loudly_without_rclone(): void
    {
        config(['services.backup_offsite.rclone' => storage_path('no-such-rclone')]);
        $home = getenv('HOME');
        putenv('HOME='.storage_path());

        $this->artisan('backup:offsite')
            ->expectsOutputToContain('rclone is not installed')
            ->assertFailed();

        putenv($home === false ? 'HOME' : 'HOME='.$home);
    }
}
