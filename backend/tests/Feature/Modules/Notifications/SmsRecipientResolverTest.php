<?php

namespace Tests\Feature\Modules\Notifications;

use App\Modules\Notifications\Services\SmsRecipientResolver;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientContact;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * EK ŞARTNAME Modül 2 — SMS gönderim kuralları (kabul testleri 11–13'ün
 * kural katmanı; gerçek gönderim Faz 8'de).
 */
class SmsRecipientResolverTest extends TestCase
{
    use RefreshDatabase;

    private SmsRecipientResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->resolver = app(SmsRecipientResolver::class);
    }

    public function test_default_recipient_is_only_primary_with_consent(): void
    {
        $patient = Patient::factory()->create();
        $primary = PatientContact::factory()->for($patient)->create(['phone' => '+905321111111']);
        PatientContact::factory()->for($patient)->notPrimary()->create(['phone' => '+905322222222']);

        $recipients = $this->resolver->defaultRecipients($patient);

        $this->assertCount(1, $recipients);
        $this->assertSame($primary->id, $recipients->first()->id);
    }

    public function test_no_automatic_recipient_without_primary_consent(): void
    {
        $patient = Patient::factory()->create();
        PatientContact::factory()->for($patient)->withoutSmsConsent()->create(['phone' => '+905321111111']);
        PatientContact::factory()->for($patient)->notPrimary()->create(['phone' => '+905322222222']);

        $this->assertTrue($this->resolver->defaultRecipients($patient)->isEmpty());
    }

    public function test_no_recipient_if_primary_is_inactive(): void
    {
        $patient = Patient::factory()->create();
        PatientContact::factory()->for($patient)->inactive()->create(['phone' => '+905321111111']);

        $this->assertTrue($this->resolver->defaultRecipients($patient)->isEmpty());
    }

    public function test_explicit_selection_filters_unconsented_contacts(): void
    {
        $patient = Patient::factory()->create();
        $allowed = PatientContact::factory()->for($patient)->notPrimary()->create(['phone' => '+905321111111']);
        $denied = PatientContact::factory()->for($patient)->notPrimary()->withoutSmsConsent()->create(['phone' => '+905322222222']);

        $recipients = $this->resolver->filterExplicit($patient, [$allowed->id, $denied->id]);

        $this->assertCount(1, $recipients);
        $this->assertSame($allowed->id, $recipients->first()->id);
    }

    public function test_selectable_recipients_lists_only_consented_active(): void
    {
        $patient = Patient::factory()->create();
        PatientContact::factory()->for($patient)->notPrimary()->create(['phone' => '+905321111111']);
        PatientContact::factory()->for($patient)->notPrimary()->withoutSmsConsent()->create(['phone' => '+905322222222']);
        PatientContact::factory()->for($patient)->notPrimary()->inactive()->create(['phone' => '+905323333333']);

        $this->assertCount(1, $this->resolver->selectableRecipients($patient));
    }

    public function test_deduplication_key_is_stable_per_context_reference_and_phone(): void
    {
        $first = SmsRecipientResolver::deduplicationKey('appointment_reminder', 42, '+905321234567');
        $second = SmsRecipientResolver::deduplicationKey('appointment_reminder', 42, '+905321234567');
        $different = SmsRecipientResolver::deduplicationKey('appointment_reminder', 43, '+905321234567');

        $this->assertSame($first, $second);
        $this->assertNotSame($first, $different);
    }
}
