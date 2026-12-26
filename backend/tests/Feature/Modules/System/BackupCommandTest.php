<?php

namespace Tests\Feature\Modules\System;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class BackupCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_backup_creates_database_and_file_snapshot(): void
    {
        // Testler :memory: kullanır; yedek komutu için geçici bir dosya DB'si tanımla.
        $tempDb = tempnam(sys_get_temp_dir(), 'littclinic-backup-');
        file_put_contents($tempDb, 'SQLite format 3');
        config(['database.connections.sqlite.database' => $tempDb]);

        $backupRoot = storage_path('app/backups');
        $before = is_dir($backupRoot) ? File::directories($backupRoot) : [];

        try {
            $this->artisan('littclinic:backup')->assertSuccessful();

            $after = File::directories($backupRoot);
            $created = array_values(array_diff($after, $before));

            $this->assertCount(1, $created);
            $this->assertFileExists($created[0].DIRECTORY_SEPARATOR.'database.sqlite');
        } finally {
            foreach (array_values(array_diff(is_dir($backupRoot) ? File::directories($backupRoot) : [], $before)) as $directory) {
                File::deleteDirectory($directory);
            }

            @unlink($tempDb);
        }
    }
}
