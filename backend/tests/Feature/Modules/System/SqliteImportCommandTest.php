<?php

namespace Tests\Feature\Modules\System;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PDO;
use Tests\TestCase;

class SqliteImportCommandTest extends TestCase
{
    use RefreshDatabase;

    private ?string $sourcePath = null;

    protected function tearDown(): void
    {
        DB::purge('sqlite_import');

        if ($this->sourcePath && file_exists($this->sourcePath)) {
            @unlink($this->sourcePath);
        }

        parent::tearDown();
    }

    public function test_imports_domain_tables_rewrites_local_urls_and_skips_auth_tables(): void
    {
        $this->sourcePath = tempnam(sys_get_temp_dir(), 'littclinic-src-').'.sqlite';
        $pdo = new PDO('sqlite:'.$this->sourcePath);
        $pdo->exec('CREATE TABLE site_settings (id INTEGER PRIMARY KEY, key TEXT, value TEXT, created_at TEXT, updated_at TEXT)');
        $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, email TEXT)');
        $insert = $pdo->prepare('INSERT INTO site_settings (id, key, value, created_at, updated_at) VALUES (?, ?, ?, ?, ?)');
        $insert->execute([1, 'site.logo_header', json_encode('http://localhost:8000/storage/media/logo.png'), '2026-12-16 10:00:00', '2026-12-16 10:00:00']);
        $insert->execute([2, 'site.clinic_name', json_encode('LittClinic'), '2026-12-16 10:00:00', '2026-12-16 10:00:00']);
        $pdo->exec("INSERT INTO users (id, email) VALUES (1, 'yerel@ornek.test')");
        $pdo = null;

        $this->artisan('littclinic:import-sqlite', [
            'file' => $this->sourcePath,
            '--force' => true,
            '--to-url' => 'https://ornek.test',
        ])->assertSuccessful();

        $logo = DB::table('site_settings')->where('key', 'site.logo_header')->value('value');

        $this->assertStringContainsString('https://ornek.test', $logo);
        $this->assertStringContainsString('storage', $logo);
        $this->assertStringNotContainsString('localhost', $logo);
        $this->assertSame(0, DB::table('users')->count());
    }
}
