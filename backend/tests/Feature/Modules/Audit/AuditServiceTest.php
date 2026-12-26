<?php

namespace Tests\Feature\Modules\Audit;

use App\Modules\Audit\Services\AuditService;
use App\Modules\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuditServiceTest extends TestCase
{
    use RefreshDatabase;

    private AuditService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(AuditService::class);
    }

    public function test_record_creates_audit_log_entry(): void
    {
        $actor = User::factory()->create();
        Sanctum::actingAs($actor);

        $log = $this->service->record(
            action: 'patients.create',
            subject: $actor,
            metadata: ['note' => 'kayıt oluşturuldu'],
            before: ['name' => 'Eski'],
            after: ['name' => 'Yeni'],
        );

        $this->assertDatabaseHas('audit_logs', [
            'id' => $log->id,
            'action' => 'patients.create',
            'actor_id' => $actor->id,
            'subject_id' => $actor->id,
        ]);

        $fresh = $log->fresh();
        $this->assertSame('kayıt oluşturuldu', $fresh->metadata['metadata']['note']);
        $this->assertSame('Yeni', $fresh->metadata['after']['name']);
    }

    public function test_sensitive_fields_are_redacted(): void
    {
        $log = $this->service->record(
            action: 'users.update',
            after: [
                'name' => 'Güvenli alan',
                'password' => 'super-gizli',
                'national_id' => '12345678901',
                'nested' => ['token' => 'abc123', 'age' => 30],
            ],
        );

        $metadata = $log->fresh()->metadata;

        $this->assertSame('[REDACTED]', $metadata['after']['password']);
        $this->assertSame('[REDACTED]', $metadata['after']['national_id']);
        $this->assertSame('[REDACTED]', $metadata['after']['nested']['token']);
        $this->assertSame(30, $metadata['after']['nested']['age']);
    }

    public function test_record_without_authenticated_actor_is_null_actor(): void
    {
        $log = $this->service->record('system.event', metadata: ['source' => 'scheduler']);

        $this->assertDatabaseHas('audit_logs', [
            'id' => $log->id,
            'actor_id' => null,
            'action' => 'system.event',
        ]);
    }
}
