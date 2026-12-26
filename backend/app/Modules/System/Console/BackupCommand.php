<?php

namespace App\Modules\System\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Yerel yedek: veritabanı + private (hasta belgeleri) + public (CMS medya)
 * tek zaman damgalı klasöre kopyalanır. Şifreleme/uzak kopya operasyon
 * Yedekler `storage/app/backups` altında tutulur; eski yedeklerin temizliği
 * `--keep` seçeneğiyle yapılır.
 */
class BackupCommand extends Command
{
    protected $signature = 'littclinic:backup {--keep=14 : Saklanacak yedek sayısı}';

    protected $description = 'Veritabanı ve dosya depolarını yedekler (storage/app/backups).';

    public function handle(): int
    {
        $backupRoot = storage_path('app/backups');
        $target = $backupRoot.DIRECTORY_SEPARATOR.'littclinic-'.now()->format('Ymd-His');

        File::ensureDirectoryExists($target);

        $driver = config('database.default');

        if (config("database.connections.{$driver}.driver") === 'sqlite') {
            $databasePath = config("database.connections.{$driver}.database");

            if (! is_file($databasePath)) {
                $this->error('SQLite veritabanı dosyası bulunamadı.');

                return self::FAILURE;
            }

            File::copy($databasePath, $target.DIRECTORY_SEPARATOR.'database.sqlite');
        } else {
            $this->error('MySQL yedeği için mysqldump kullanın (doküman: business-hosting.md) ve klasöre koyun.');

            return self::FAILURE;
        }

        foreach (['private' => 'private', 'public' => 'public'] as $disk => $folder) {
            $source = storage_path('app'.DIRECTORY_SEPARATOR.$folder);

            if (is_dir($source)) {
                File::copyDirectory($source, $target.DIRECTORY_SEPARATOR.$disk);
            }
        }

        $this->prune((int) $this->option('keep'));

        $this->info('Yedek alındı: '.$target);
        $this->warn('Yedeği şifreleyip ayrı ortama kopyalayın; geri yükleme için uygulama kapalı olmalı.');

        return self::SUCCESS;
    }

    private function prune(int $keep): void
    {
        $directories = collect(File::directories(storage_path('app/backups')))
            ->sortDesc()
            ->values();

        $directories->slice(max(1, $keep))->each(fn (string $directory) => File::deleteDirectory($directory));
    }
}
