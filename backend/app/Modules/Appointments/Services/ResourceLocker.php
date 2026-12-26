<?php

namespace App\Modules\Appointments\Services;

use App\Modules\Appointments\Models\ResourceLock;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Eşzamanlı çift rezervasyon önleme (kabul testi 10).
 *
 * Kaynak+gün başına bir `resource_locks` satırı kilitlenir:
 * - MySQL/PostgreSQL: `SELECT ... FOR UPDATE` → aynı kaynağa yazan ikinci
 *   istek ilkinin commit'ini bekler ve çakışmayı GÖRÜR.
 * - SQLite: `BEGIN IMMEDIATE` → tek yazar; aynı dosyaya yazan ikinci
 *   bağlantı birincinin commit'ini bekler.
 *
 * Kural: withLock callback'i içinde KENDİ DB::transaction'ınızı AÇMAYIN;
 * transaction bu sınıf tarafından yönetilir (SQLite'ta nested BEGIN hatadır).
 */
class ResourceLocker
{
    /**
     * @param  array<int, array{0: string, 1: int|string, 2: string}>  $resources
     *                                                                             [resource_type, resource_id, lock_date(YYYY-MM-DD)]
     */
    public function withLock(array $resources, Closure $callback): mixed
    {
        $sorted = collect($resources)
            ->map(fn (array $resource) => [
                'resource_type' => $resource[0],
                'resource_id' => (int) $resource[1],
                // Model 'date' cast'i değeri 'Y-m-d H:i:s' olarak saklar; sorgu
                // değerleri de aynı biçimde normalleştirilir (aksi halde
                // firstOrCreate mevcut satırı bulamaz ve unique ihlali olur).
                'lock_date' => CarbonImmutable::parse($resource[2])->toDateTimeString(),
            ])
            ->unique(fn (array $resource) => $resource['resource_type'].':'.$resource['resource_id'].':'.$resource['lock_date'])
            ->sortBy(fn (array $resource) => $resource['resource_type'].':'.$resource['resource_id'].':'.$resource['lock_date'])
            ->values();

        $connection = DB::connection();

        if ($connection->getDriverName() === 'sqlite') {
            return $this->withSqliteLock($sorted, $callback);
        }

        return $this->withRowLock($sorted, $callback);
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $resources
     */
    private function withRowLock($resources, Closure $callback): mixed
    {
        // Deadlock'a karşı 3 deneme (farklı kaynak setlerinde sıralama tutarlı
        // olduğundan pratikte nadiren gerekir).
        for ($attempt = 0; $attempt < 3; $attempt++) {
            try {
                return DB::transaction(function () use ($resources, $callback) {
                    foreach ($resources as $resource) {
                        $this->acquireRow($resource);
                    }

                    return $callback();
                });
            } catch (QueryException $exception) {
                if (! $this->isDeadlock($exception) || $attempt === 2) {
                    throw $exception;
                }

                usleep(100_000 * ($attempt + 1));
            }
        }
    }

    /**
     * @param  array<string, mixed>  $resource
     */
    private function acquireRow(array $resource): void
    {
        // 1) Satır yoksa oluştur (eşzamanlı insert yarışında unique kısıtla
        //    bir taraf hata alır; o da aşağıdaki select+lock'a düşer).
        try {
            ResourceLock::query()->firstOrCreate(
                $resource,
                $resource,
            );
        } catch (QueryException) {
            // duplicate → satır zaten var; devam et
        }

        // 2) Satırı kilitle: bu noktadan sonra aynı kaynak+güne yazan herkes
        //    bu kilidi bekler; commit sonrası güncel (committed) veriyi okur.
        ResourceLock::query()
            ->where('resource_type', $resource['resource_type'])
            ->where('resource_id', $resource['resource_id'])
            ->where('lock_date', $resource['lock_date'])
            ->lockForUpdate()
            ->first();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $resources
     */
    private function withSqliteLock($resources, Closure $callback): mixed
    {
        $connection = DB::connection();

        // Dışarıda açık bir Laravel transaction varsa zaten serileşmişizdir.
        if ($connection->transactionLevel() > 0) {
            foreach ($resources as $resource) {
                ResourceLock::query()->firstOrCreate($resource, $resource);
            }

            return $callback();
        }

        $pdo = $connection->getPdo();
        $pdo->exec('BEGIN IMMEDIATE');

        try {
            foreach ($resources as $resource) {
                ResourceLock::query()->firstOrCreate($resource, $resource);
            }

            $result = $callback();
            $pdo->exec('COMMIT');

            return $result;
        } catch (Throwable $exception) {
            $pdo->exec('ROLLBACK');

            throw $exception;
        }
    }

    private function isDeadlock(QueryException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return str_contains($message, 'deadlock')
            || str_contains($message, 'lock wait timeout');
    }
}
