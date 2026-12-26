<?php

namespace Tests\Feature\Modules\Appointments;

use App\Modules\Appointments\Models\ResourceLock;
use App\Modules\Appointments\Services\ResourceLocker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResourceLockerTest extends TestCase
{
    use RefreshDatabase;

    public function test_lock_rows_are_created_for_each_resource_and_day(): void
    {
        $locker = app(ResourceLocker::class);

        $result = $locker->withLock([
            ['employee', 5, '2026-12-15'],
            ['employee', 5, '2026-12-15'], // mükerrer → tek satır
            ['driver', 2, '2026-12-15'],
            ['employee', 5, '2026-12-16'],
        ], fn () => 'ok');

        $this->assertSame('ok', $result);

        $this->assertSame(3, ResourceLock::query()->count());
        $this->assertDatabaseHas('resource_locks', ['resource_type' => 'employee', 'resource_id' => 5, 'lock_date' => '2026-12-15 00:00:00']);
        $this->assertDatabaseHas('resource_locks', ['resource_type' => 'driver', 'resource_id' => 2, 'lock_date' => '2026-12-15 00:00:00']);
        $this->assertDatabaseHas('resource_locks', ['resource_type' => 'employee', 'resource_id' => 5, 'lock_date' => '2026-12-16 00:00:00']);
    }

    public function test_callback_exceptions_are_propagated(): void
    {
        $locker = app(ResourceLocker::class);

        $this->expectException(\RuntimeException::class);

        $locker->withLock([
            ['employee', 7, '2026-12-17'],
        ], fn () => throw new \RuntimeException('boom'));
    }

    public function test_lock_can_be_acquired_repeatedly(): void
    {
        $locker = app(ResourceLocker::class);

        $first = $locker->withLock([['employee', 9, '2026-12-18']], fn () => 1);
        $second = $locker->withLock([['employee', 9, '2026-12-18']], fn () => 2);

        $this->assertSame(1, $first);
        $this->assertSame(2, $second);
    }
}
