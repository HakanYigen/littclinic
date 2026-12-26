<?php

namespace App\Modules\System\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Yerel SQLite verisini (hasta, randevu, kasa, CMS, personel vb.) MySQL'e taşır.
 *
 * Güvenlik notu: varsayılan olarak `users`, `user_roles`, oturum/token ve
 * kuyruk/cache tabloları kopyalanmaz. Böylece üretimdeki yönetici hesabı ve
 * parolası korunur. Yerel kullanıcıları da taşımak için `--with-users` kullanın;
 * ardından tüm parolaları hemen değiştirin.
 */
class SqliteImportCommand extends Command
{
    protected $signature = 'littclinic:import-sqlite
        {file : SQLite veritabanı dosyası}
        {--target=default : Hedef veritabanı bağlantısı}
        {--with-users : users ve user_roles tablolarını da kopyala}
        {--from-url=http://localhost:8000 : Değiştirilecek yerel URL}
        {--to-url= : Yeni URL (varsayılan: APP_URL)}
        {--force : Onay sormadan çalıştır}';

    protected $description = 'Yerel SQLite verisini hedef veritabanına (MySQL) kopyalar.';

    /** @var list<string> */
    private const SYSTEM_TABLES = [
        'migrations',
        'sessions',
        'cache',
        'cache_locks',
        'jobs',
        'job_batches',
        'failed_jobs',
        'password_reset_tokens',
        'personal_access_tokens',
        'idempotency_keys',
        'resource_locks',
    ];

    /** @var list<string> */
    private const AUTH_TABLES = [
        'users',
        'user_roles',
    ];

    public function handle(): int
    {
        $path = (string) $this->argument('file');

        if (! preg_match('/^(?:[A-Za-z]:[\\\\\/]|\/)/', $path)) {
            $path = base_path($path);
        }

        if (! File::exists($path)) {
            $this->error('SQLite dosyası bulunamadı: '.$path);

            return self::FAILURE;
        }

        $sourcePath = realpath($path) ?: $path;
        $targetName = (string) $this->option('target');
        $target = $targetName === 'default' ? DB::connection() : DB::connection($targetName);

        if ($target->getDriverName() === 'sqlite') {
            $targetPath = realpath((string) $target->getDatabaseName()) ?: (string) $target->getDatabaseName();

            if ($targetPath === $sourcePath) {
                $this->error('Kaynak ve hedef aynı SQLite dosyası olamaz.');

                return self::FAILURE;
            }
        }

        config([
            'database.connections.sqlite_import' => [
                'driver' => 'sqlite',
                'database' => $sourcePath,
                'prefix' => '',
                'foreign_key_constraints' => false,
            ],
        ]);
        DB::purge('sqlite_import');

        $source = DB::connection('sqlite_import');
        $skip = self::SYSTEM_TABLES;

        if (! $this->option('with-users')) {
            $skip = [...$skip, ...self::AUTH_TABLES];
        }

        $sourceTables = array_values(array_filter(
            $source->getSchemaBuilder()->getTableListing(null, false),
            fn (string $table): bool => ! str_starts_with($table, 'sqlite_')
                && ! in_array($table, $skip, true),
        ));

        if ($sourceTables === []) {
            $this->error('Kaynak veritabanında aktarılacak tablo bulunamadı.');

            return self::FAILURE;
        }

        $targetTables = $target->getSchemaBuilder()->getTableListing(null, false);
        $missing = array_values(array_diff($sourceTables, $targetTables));

        if ($missing !== []) {
            $this->error('Hedef veritabanında eksik tablolar var: '.implode(', ', $missing));
            $this->line('Önce sunucuda `php artisan migrate --force` çalıştırın.');

            return self::FAILURE;
        }

        $plan = [];
        $totalRows = 0;

        foreach ($sourceTables as $table) {
            $sourceColumns = $source->getSchemaBuilder()->getColumnListing($table);
            $targetColumns = $target->getSchemaBuilder()->getColumnListing($table);
            $unknown = array_values(array_diff($sourceColumns, $targetColumns));

            if ($unknown !== []) {
                $this->error("`{$table}` tablosunda hedefte olmayan kolonlar var: ".implode(', ', $unknown));
                $this->line('Sunucudaki migration\'lar güncel değil. `php artisan migrate --force` sonrası tekrar deneyin.');

                return self::FAILURE;
            }

            $count = $source->table($table)->count();
            $plan[$table] = ['columns' => $sourceColumns, 'rows' => $count];
            $totalRows += $count;
        }

        $this->table(
            ['Tablo', 'Satır'],
            array_map(fn (string $table): array => [$table, $plan[$table]['rows']], $sourceTables),
        );

        $fromUrls = array_values(array_unique(array_filter([
            rtrim((string) $this->option('from-url'), '/'),
            'http://localhost:8000',
            'http://127.0.0.1:8000',
        ])));

        $toUrl = rtrim((string) ($this->option('to-url') ?: config('app.url')), '/');
        $replaceUrls = $toUrl !== ''
            && ! str_contains($toUrl, 'localhost')
            && ! str_contains($toUrl, '127.0.0.1');

        if (! $replaceUrls) {
            $this->warn('URL değişimi atlandı: APP_URL hâlâ yerel görünüyor. --to-url=https://alanadi.com verin.');
        }

        if (! $this->option('force')) {
            $this->warn('Hedef veritabanındaki bu tabloların içeriği SİLİNİP kaynaktan kopyalanacak.');

            if (! $this->confirm('Devam edilsin mi?')) {
                $this->line('İşlem iptal edildi.');

                return self::FAILURE;
            }
        }

        $driver = $target->getDriverName();
        $this->disableForeignKeys($target, $driver);

        try {
            $target->beginTransaction();

            foreach ($sourceTables as $table) {
                $target->table($table)->delete();

                $rows = $source->table($table)->get();
                $payload = $rows->map(fn ($row): array => (array) $row)->all();

                foreach (array_chunk($payload, 100) as $chunk) {
                    $target->table($table)->insert($chunk);
                }

                $this->line(sprintf('  %-40s %6d satır', $table, count($payload)));
            }

            if ($replaceUrls) {
                $this->rewriteUrls($target, $sourceTables, $fromUrls, $toUrl);
            }

            $target->commit();
        } catch (Throwable $e) {
            $target->rollBack();
            $this->error('Aktarım başarısız: '.$e->getMessage());

            return self::FAILURE;
        } finally {
            $this->enableForeignKeys($target, $driver);
        }

        $mismatch = [];

        foreach ($sourceTables as $table) {
            $sourceCount = $source->table($table)->count();
            $targetCount = $target->table($table)->count();

            if ($sourceCount !== $targetCount) {
                $mismatch[$table] = [$sourceCount, $targetCount];
            }
        }

        if ($mismatch !== []) {
            $this->error('Satır sayısı doğrulaması başarısız:');

            foreach ($mismatch as $table => [$sourceCount, $targetCount]) {
                $this->line("  {$table}: kaynak {$sourceCount}, hedef {$targetCount}");
            }

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Tamamlandı: %d tablo, %d satır. Kullanıcı/token tabloları %s.',
            count($sourceTables),
            $totalRows,
            $this->option('with-users') ? 'DAHİL (parolaları hemen değiştirin)' : 'hariç tutuldu',
        ));

        return self::SUCCESS;
    }

    private function disableForeignKeys(Connection $connection, string $driver): void
    {
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $connection->statement('SET FOREIGN_KEY_CHECKS=0');
        } elseif ($driver === 'sqlite') {
            $connection->statement('PRAGMA foreign_keys=OFF');
        }
    }

    private function enableForeignKeys(Connection $connection, string $driver): void
    {
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $connection->statement('SET FOREIGN_KEY_CHECKS=1');
        } elseif ($driver === 'sqlite') {
            $connection->statement('PRAGMA foreign_keys=ON');
        }
    }

    /**
     * @param  list<string>  $tables
     * @param  list<string>  $fromUrls
     */
    private function rewriteUrls(Connection $target, array $tables, array $fromUrls, string $toUrl): void
    {
        $grammar = $target->getQueryGrammar();
        $updated = 0;

        foreach ($tables as $table) {
            $columns = $target->getSchemaBuilder()->getColumnListing($table);

            foreach ($columns as $column) {
                $wrappedTable = $grammar->wrapTable($table);
                $wrappedColumn = $grammar->wrap($column);

                foreach ($fromUrls as $fromUrl) {
                    foreach ([$fromUrl, str_replace('/', '\\/', $fromUrl)] as $needle) {
                        $updated += $target->update(
                            "UPDATE {$wrappedTable} SET {$wrappedColumn} = REPLACE({$wrappedColumn}, ?, ?) WHERE {$wrappedColumn} LIKE ?",
                            [$needle, $toUrl, '%'.$needle.'%'],
                        );
                    }
                }
            }
        }

        if ($updated > 0) {
            $this->line("  Yerel URL'ler {$toUrl} olarak güncellendi ({$updated} alan).");
        }
    }
}
