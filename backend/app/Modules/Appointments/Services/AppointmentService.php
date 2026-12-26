<?php

namespace App\Modules\Appointments\Services;

use App\Modules\Appointments\Enums\AppointmentStatus;
use App\Modules\Appointments\Enums\LocationType;
use App\Modules\Appointments\Enums\WaitPolicy;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Models\AppointmentReminder;
use App\Modules\Appointments\Models\AppointmentSeries;
use App\Modules\Appointments\Models\ConflictOverride;
use App\Modules\Appointments\Models\SchedulingConflict;
use App\Modules\Appointments\Models\TransportAssignment;
use App\Modules\Audit\Services\AuditService;
use App\Modules\Notifications\Contracts\WhatsAppProviderInterface;
use App\Modules\Notifications\Services\SmsRecipientResolver;
use App\Modules\Patients\Models\Patient;
use App\Modules\Services\Models\Service;
use App\Modules\Users\Models\Employee;
use App\Modules\Users\Models\User;
use App\Shared\Models\Setting;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Randevu iş kuralları: oluşturma (tekil/toplu), güncelleme, iptal,
 * yeniden aktifleştirme, durum geçişleri.
 *
 * Çift rezervasyon önleme: yazma akışları ResourceLocker->withLock içinde
 * koşar. withLock transaction'ı YÖNETİR; callback içinde DB::transaction
 * AÇILMAZ (SQLite'ta nested BEGIN hatadır).
 */
class AppointmentService
{
    public function __construct(
        private readonly ConflictDetector $detector,
        private readonly AuditService $audit,
        private readonly ResourceLocker $locker,
        private readonly AvailabilityService $availability,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array{appointment: Appointment, conflicts_recorded: bool, transport_warnings: array<int, string>}
     */
    public function create(array $data, User $actor): array
    {
        $restrictedAcknowledged = $this->guardRestrictedPatient($data);

        $start = CarbonImmutable::parse($data['starts_at'])->utc();
        $employeeIds = array_map('intval', $data['employee_ids'] ?? []);
        $duration = (int) ($data['duration_minutes'] ?? $this->resolveDuration($data['service_ids'] ?? [], $employeeIds));
        $end = $start->addMinutes($duration);
        $locationType = LocationType::from($data['location_type'] ?? LocationType::Center->value);
        $transportRequired = (bool) ($data['transport_required'] ?? false)
            || ($locationType === LocationType::Home)
            || $this->servicesRequireTransport($data['service_ids'] ?? []);
        $transport = $data['transport'] ?? null;

        $resources = $this->lockResources($employeeIds, $transportRequired ? $transport : null, $start, $end);

        return $this->locker->withLock($resources, function () use (
            $data, $actor, $start, $end, $employeeIds, $locationType, $transportRequired, $transport, $restrictedAcknowledged,
        ): array {
            $result = $this->evaluateConflicts(
                $employeeIds, $start, $end, $transportRequired, $transport, $data, $actor,
            );

            $appointment = Appointment::query()->create([
                'patient_id' => $data['patient_id'],
                'branch_id' => $data['branch_id'] ?? null,
                'series_id' => $data['series_id'] ?? null,
                'start_at' => $start,
                'end_at' => $end,
                'status' => AppointmentStatus::Scheduled,
                'location_type' => $locationType,
                'transport_required' => $transportRequired,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
            ]);

            $appointment->services()->sync($data['service_ids'] ?? []);
            $appointment->employees()->sync($employeeIds);

            $appointment->statusHistory()->create([
                'from_status' => null,
                'to_status' => AppointmentStatus::Scheduled->value,
                'changed_by' => $actor->id,
            ]);

            $this->scheduleReminders($appointment, includeConfirmation: true);

            if ($transportRequired && $this->transportComplete($transport)) {
                app(TransportAssignmentService::class)->createFromPlan($appointment, $transport, $actor);
            }

            if ($result['conflicts']->isNotEmpty()) {
                $this->recordConflictsAndOverrides($appointment, $result['conflicts'], $data['override_reason'] ?? null, $actor);
            }

            $this->audit->record('appointments.create', $appointment, [
                'conflicts_recorded' => $result['conflicts']->isNotEmpty(),
                'override' => (bool) ($data['override'] ?? false),
                'location_type' => $locationType->value,
                'restricted_patient_acknowledged' => $restrictedAcknowledged,
            ], actor: $actor);

            return [
                'appointment' => $appointment,
                'conflicts_recorded' => $result['conflicts']->isNotEmpty(),
                'transport_warnings' => $result['transport_warnings'],
            ];
        });
    }

    /**
     * Toplu randevu: her slot ayrı kayıt, ortak seri. Tüm slotlar tek kilit
     * altında kontrol edilir; çakışma varsa ve override yoksa HİÇBİRİ
     * kaydedilmez (transaction bütünlüğü lock tarafından sağlanır).
     *
     * @param  array<string, mixed>  $data  (slots: array<int, array{starts_at: string}>)
     * @return array{appointments: Collection<int, Appointment>, conflicts_recorded: bool, transport_warnings: array<int, string>}
     */
    public function bulkCreate(array $data, User $actor): array
    {
        $restrictedAcknowledged = $this->guardRestrictedPatient($data);

        $employeeIds = array_map('intval', $data['employee_ids'] ?? []);
        $duration = $this->resolveDuration($data['service_ids'] ?? [], $employeeIds);
        $locationType = LocationType::from($data['location_type'] ?? LocationType::Center->value);
        $slots = collect($data['slots'] ?? [])
            ->map(fn (array $slot) => CarbonImmutable::parse($slot['starts_at'])->utc())
            ->sort()
            ->values();
        $transportRequired = (bool) ($data['transport_required'] ?? false)
            || ($locationType === LocationType::Home)
            || $this->servicesRequireTransport($data['service_ids'] ?? []);
        $transport = $data['transport'] ?? null;

        $resources = [];
        foreach ($slots as $slotStart) {
            $slotEnd = $slotStart->addMinutes($duration);
            foreach ($this->lockResources($employeeIds, $transportRequired ? $transport : null, $slotStart, $slotEnd) as $resource) {
                $resources[] = $resource;
            }
        }

        return $this->locker->withLock($resources, function () use (
            $data, $actor, $duration, $employeeIds, $locationType, $slots, $transportRequired, $transport, $restrictedAcknowledged,
        ): array {
            $allConflicts = collect();
            $transportWarnings = [];

            foreach ($slots as $slotStart) {
                $slotEnd = $slotStart->addMinutes($duration);

                $result = $this->evaluateConflicts(
                    $employeeIds, $slotStart, $slotEnd, $transportRequired, $transport, $data, $actor,
                );

                $allConflicts = $allConflicts->merge($result['conflicts']);
                $transportWarnings = array_merge($transportWarnings, $result['transport_warnings']);
            }

            $series = AppointmentSeries::query()->create([
                'name' => $data['series_name'] ?? null,
                'created_by' => $actor->id,
            ]);

            $appointments = collect();

            foreach ($slots as $slotStart) {
                $slotEnd = $slotStart->addMinutes($duration);

                $appointment = Appointment::query()->create([
                    'patient_id' => $data['patient_id'],
                    'branch_id' => $data['branch_id'] ?? null,
                    'series_id' => $series->id,
                    'start_at' => $slotStart,
                    'end_at' => $slotEnd,
                    'status' => AppointmentStatus::Scheduled,
                    'location_type' => $locationType,
                    'transport_required' => $transportRequired,
                    'notes' => $data['notes'] ?? null,
                    'created_by' => $actor->id,
                ]);

                $appointment->services()->sync($data['service_ids'] ?? []);
                $appointment->employees()->sync($employeeIds);

                $appointment->statusHistory()->create([
                    'from_status' => null,
                    'to_status' => AppointmentStatus::Scheduled->value,
                    'changed_by' => $actor->id,
                ]);

                $this->scheduleReminders($appointment, includeConfirmation: true);

                if ($transportRequired && $this->transportComplete($transport)) {
                    app(TransportAssignmentService::class)->createFromPlan($appointment, $transport, $actor);
                }

                if ($allConflicts->isNotEmpty()) {
                    $this->recordConflictsAndOverrides($appointment, $allConflicts, $data['override_reason'] ?? null, $actor);
                }

                $appointments->push($appointment);
            }

            $this->audit->record('appointments.bulk_create', $series, [
                'appointment_count' => $appointments->count(),
                'override' => (bool) ($data['override'] ?? false),
                'restricted_patient_acknowledged' => $restrictedAcknowledged,
            ], actor: $actor);

            return [
                'appointments' => $appointments,
                'conflicts_recorded' => $allConflicts->isNotEmpty(),
                'transport_warnings' => array_values(array_unique($transportWarnings)),
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{appointment: Appointment, conflicts_recorded: bool, transport_warnings: array<int, string>}
     */
    public function update(Appointment $appointment, array $data, User $actor): array
    {
        $startsAtProvided = isset($data['starts_at']);
        $servicesProvided = array_key_exists('service_ids', $data);
        $durationProvided = isset($data['duration_minutes']);

        $start = $startsAtProvided
            ? CarbonImmutable::parse($data['starts_at'])->utc()
            : CarbonImmutable::instance($appointment->start_at);
        $serviceIds = $data['service_ids'] ?? $appointment->services->pluck('id')->all();
        $employeeIds = array_map('intval', $data['employee_ids'] ?? $appointment->employees->pluck('id')->all());
        $duration = (int) ($data['duration_minutes'] ?? $this->resolveDuration($serviceIds, $employeeIds));

        // Süre/saat alanları hiç gelmediyse mevcut bitiş korunur; saat,
        // hizmet seti veya açık süre verildiyse bitiş yeniden hesaplanır.
        $end = ($startsAtProvided || $servicesProvided || $durationProvided)
            ? $start->addMinutes($duration)
            : CarbonImmutable::instance($appointment->end_at);
        $transportRequired = (bool) ($data['transport_required'] ?? $appointment->transport_required);

        // Açık yeni plan yoksa mevcut ulaşım görevi yeni saatlerle YENİDEN
        // doğrulanır (mevcut görevin kendisi hariç tutulur).
        $transport = $data['transport'] ?? null;
        if ($transportRequired && $transport === null && $appointment->transportAssignment) {
            $assignment = $appointment->transportAssignment;
            $transport = [
                'driver_id' => $assignment->driver_id,
                'vehicle_id' => $assignment->vehicle_id,
                'travel_minutes' => $assignment->travel_minutes,
                'wait_policy' => $assignment->wait_policy->value,
                'return_required' => $assignment->return_required,
                'return_minutes' => $assignment->return_minutes,
            ];
        }

        $resources = $this->lockResources($employeeIds, $transportRequired ? $transport : null, $start, $end);

        return $this->locker->withLock($resources, function () use (
            $appointment, $data, $actor, $start, $end, $serviceIds, $employeeIds, $transport, $transportRequired,
        ): array {
            $result = $this->evaluateConflicts(
                $employeeIds, $start, $end, $transportRequired, $transport, $data, $actor,
                $appointment->id,
                $appointment->transportAssignment?->id,
            );

            $appointment->forceFill([
                'start_at' => $start,
                'end_at' => $end,
                'notes' => array_key_exists('notes', $data) ? $data['notes'] : $appointment->notes,
                'branch_id' => array_key_exists('branch_id', $data) ? $data['branch_id'] : $appointment->branch_id,
                'transport_required' => $transportRequired,
            ])->save();

            $appointment->services()->sync($serviceIds);
            $appointment->employees()->sync($employeeIds);

            if ($transportRequired && $this->transportComplete($transport)) {
                if ($appointment->transportAssignment) {
                    app(TransportAssignmentService::class)->updateFromPlan($appointment->transportAssignment, $transport, $actor);
                } else {
                    app(TransportAssignmentService::class)->createFromPlan($appointment, $transport, $actor);
                }
            }

            if ($result['conflicts']->isNotEmpty()) {
                $this->recordConflictsAndOverrides($appointment, $result['conflicts'], $data['override_reason'] ?? null, $actor);
            }

            $this->rescheduleReminders($appointment);

            $this->audit->record('appointments.update', $appointment, [
                'conflicts_recorded' => $result['conflicts']->isNotEmpty(),
                'override' => (bool) ($data['override'] ?? false),
            ], actor: $actor);

            return [
                'appointment' => $appointment->fresh(),
                'conflicts_recorded' => $result['conflicts']->isNotEmpty(),
                'transport_warnings' => $result['transport_warnings'],
            ];
        });
    }

    public function confirm(Appointment $appointment, User $actor): Appointment
    {
        return $this->transition($appointment, AppointmentStatus::Confirmed, $actor);
    }

    public function complete(Appointment $appointment, User $actor): Appointment
    {
        return $this->transition($appointment, AppointmentStatus::Completed, $actor);
    }

    public function markNoShow(Appointment $appointment, User $actor): Appointment
    {
        return $this->transition($appointment, AppointmentStatus::NoShow, $actor);
    }

    /**
     * İptal: kayıt SİLİNMEZ; durum değişikliği + iptal kaydı + geçmiş +
     * bekleyen hatırlatmaların iptali + ulaşım görevinin iptali.
     */
    public function cancel(Appointment $appointment, ?string $reason, ?string $notes, User $actor): Appointment
    {
        if ($appointment->status === AppointmentStatus::Cancelled) {
            throw ValidationException::withMessages(['appointment' => ['Randevu zaten iptal edilmiş.']]);
        }

        if (in_array($appointment->status, [AppointmentStatus::Completed, AppointmentStatus::NoShow], true)) {
            throw ValidationException::withMessages(['appointment' => ['Tamamlanmış randevu iptal edilemez.']]);
        }

        if ((bool) Setting::get('appointments.cancel_reason_required', false) && trim((string) $reason) === '') {
            throw ValidationException::withMessages(['reason' => ['İptal nedeni zorunludur.']]);
        }

        DB::transaction(function () use ($appointment, $reason, $notes, $actor): void {
            $previousStatus = $appointment->status->value;

            $appointment->forceFill(['status' => AppointmentStatus::Cancelled])->save();

            $appointment->cancellations()->create([
                'cancelled_by' => $actor->id,
                'cancelled_at' => now(),
                'reason' => $reason,
                'notes' => $notes,
            ]);

            $appointment->statusHistory()->create([
                'from_status' => $previousStatus,
                'to_status' => AppointmentStatus::Cancelled->value,
                'changed_by' => $actor->id,
                'reason' => $reason,
            ]);

            $appointment->reminders()
                ->where('status', AppointmentReminder::STATUS_PENDING)
                ->update(['status' => AppointmentReminder::STATUS_CANCELLED]);

            $appointment->transportAssignment?->forceFill([
                'status' => TransportAssignment::STATUS_CANCELLED,
            ])->save();
        });

        $this->audit->record('appointments.cancel', $appointment, ['reason' => $reason], actor: $actor);

        return $appointment->fresh();
    }

    /**
     * İptal edilmiş bir randevuyu kalıcı olarak siler. Yalnızca durumu
     * "cancelled" olan kayıtlar silinebilir; ilgili alt kayıtlar (hizmet,
     * personel, hatırlatma, iptal/geçmiş, ulaşım) FK cascade ile temizlenir,
     * laboratuvar taleplerinin randevu bağlantısı NULL'a çekilir.
     */
    public function deleteCancelled(Appointment $appointment, User $actor): void
    {
        if ($appointment->status !== AppointmentStatus::Cancelled) {
            throw ValidationException::withMessages([
                'appointment' => ['Yalnızca iptal edilmiş randevular silinebilir. Önce randevuyu iptal edin.'],
            ]);
        }

        $metadata = [
            'patient_id' => $appointment->patient_id,
            'start_at' => $appointment->start_at?->toIso8601String(),
            'end_at' => $appointment->end_at?->toIso8601String(),
        ];

        DB::transaction(function () use ($appointment): void {
            // Laboratuvar talepleri geçmişte kalsın, randevu bağlantısı koparılsın.
            DB::table('lab_orders')
                ->where('appointment_id', $appointment->id)
                ->update(['appointment_id' => null]);

            // Çakışma kayıtlarındaki referanslar NULL'a çekilir (silinmez).
            DB::table('scheduling_conflicts')
                ->where('existing_appointment_id', $appointment->id)
                ->update(['existing_appointment_id' => null]);
            DB::table('scheduling_conflicts')
                ->where('proposed_appointment_id', $appointment->id)
                ->update(['proposed_appointment_id' => null]);

            $appointment->delete();
        });

        $this->audit->record('appointments.delete', $appointment, $metadata, actor: $actor);
    }

    /**
     * Yeniden aktifleştirme: personel/saat/kaynak uygunluğu YENİDEN kontrol
     * edilir; çakışma varsa uyarı + alternatifler döner (override yetkiliyle).
     *
     * @param  array<string, mixed>  $data
     */
    public function reactivate(Appointment $appointment, array $data, User $actor): Appointment
    {
        if ($appointment->status !== AppointmentStatus::Cancelled) {
            throw ValidationException::withMessages(['appointment' => ['Yalnızca iptal edilmiş randevular yeniden aktifleştirilebilir.']]);
        }

        $employeeIds = array_map('intval', $data['employee_ids'] ?? $appointment->employees->pluck('id')->all());
        $start = isset($data['starts_at'])
            ? CarbonImmutable::parse($data['starts_at'])->utc()
            : CarbonImmutable::instance($appointment->start_at);
        $end = isset($data['starts_at'])
            ? $start->addMinutes($this->resolveDuration($appointment->services->pluck('id')->all(), $employeeIds))
            : CarbonImmutable::instance($appointment->end_at);

        $resources = $this->lockResources($employeeIds, null, $start, $end);

        return $this->locker->withLock($resources, function () use ($appointment, $data, $actor, $start, $end, $employeeIds): Appointment {
            $conflicts = $this->detector->employeeConflicts($employeeIds, $start, $end, $appointment->id);
            $override = (bool) ($data['override'] ?? false);

            if ($conflicts->isNotEmpty() && ! $override) {
                throw new SchedulingConflictException(
                    $conflicts->map->toArray()->all(),
                    $this->availability->suggest($start, $end->diffInMinutes($start), $employeeIds),
                );
            }

            if ($conflicts->isNotEmpty() && $override) {
                $this->ensureOverrideAllowed($actor, $data);
            }

            $appointment->forceFill([
                'status' => AppointmentStatus::Scheduled,
                'start_at' => $start,
                'end_at' => $end,
            ])->save();

            $appointment->employees()->sync($employeeIds);

            $appointment->statusHistory()->create([
                'from_status' => AppointmentStatus::Cancelled->value,
                'to_status' => AppointmentStatus::Scheduled->value,
                'changed_by' => $actor->id,
                'reason' => 'Yeniden aktifleştirildi',
            ]);

            $this->scheduleReminders($appointment, includeConfirmation: true);

            if ($conflicts->isNotEmpty()) {
                $this->recordConflictsAndOverrides($appointment, $conflicts, $data['override_reason'] ?? null, $actor);
            }

            $this->audit->record('appointments.reactivate', $appointment, ['override' => $override], actor: $actor);

            return $appointment->fresh();
        });
    }

    /**
     * @return array{conflicts: Collection<int, ConflictDetails>, transport_warnings: array<int, string>}
     */
    private function evaluateConflicts(
        array $employeeIds,
        CarbonImmutable $start,
        CarbonImmutable $end,
        bool $transportRequired,
        ?array $transport,
        array $data,
        User $actor,
        ?int $excludeAppointmentId = null,
        ?int $excludeAssignmentId = null,
    ): array {
        $conflicts = $this->detector->employeeConflicts($employeeIds, $start, $end, $excludeAppointmentId);
        $transportWarnings = [];

        if ($transportRequired) {
            if (! $this->transportComplete($transport)) {
                $transportWarnings[] = 'Ulaşım gerektiren randevuda sürücü veya araç atanmadı. Planlama ekranında bu uyarı görünmeye devam edecek.';
            } else {
                $intervals = $this->transportIntervals($transport, $start, $end);
                $conflicts = $conflicts
                    ->merge($this->detector->driverConflicts((int) $transport['driver_id'], $intervals, $excludeAssignmentId))
                    ->merge($this->detector->vehicleConflicts((int) $transport['vehicle_id'], $intervals, $excludeAssignmentId));
            }
        }

        $override = (bool) ($data['override'] ?? false);

        if ($conflicts->isNotEmpty() && ! $override) {
            throw new SchedulingConflictException(
                $conflicts->map->toArray()->all(),
                $this->availability->suggest($start, $end->diffInMinutes($start), $employeeIds),
                $transportWarnings,
            );
        }

        if ($conflicts->isNotEmpty() && $override) {
            $this->ensureOverrideAllowed($actor, $data);
        }

        return [
            'conflicts' => $conflicts,
            'transport_warnings' => $transportWarnings,
        ];
    }

    /**
     * "İşlem yapılmayacak" olarak işaretli hastaya randevu oluşturmak için
     * açık onay (`confirm_restricted`) ister. Onay verilmişse true döner.
     *
     * @param  array<string, mixed>  $data
     */
    private function guardRestrictedPatient(array $data): bool
    {
        $patient = Patient::query()->find($data['patient_id'] ?? null, ['id', 'is_restricted']);

        if ($patient === null || ! $patient->is_restricted) {
            return false;
        }

        if (! (bool) ($data['confirm_restricted'] ?? false)) {
            throw ValidationException::withMessages([
                'patient_id' => ['Bu hasta “İşlem yapılmayacak” olarak işaretlenmiş. Yine de randevu oluşturmak istediğinize emin misiniz?'],
            ]);
        }

        return true;
    }

    private function ensureOverrideAllowed(User $actor, array $data): void
    {
        if (! $actor->hasPermission('appointments.scheduling.override')) {
            abort(403, 'Çakışma istisnası verme yetkiniz yok.');
        }

        if (trim((string) ($data['override_reason'] ?? '')) === '') {
            throw ValidationException::withMessages([
                'override_reason' => ['Çakışma istisnası onayında gerekçe zorunludur.'],
            ]);
        }
    }

    /**
     * @param  Collection<int, ConflictDetails>  $conflicts
     */
    private function recordConflictsAndOverrides(
        Appointment $appointment,
        Collection $conflicts,
        ?string $reason,
        User $actor,
    ): void {
        foreach ($conflicts as $conflict) {
            SchedulingConflict::query()->create([
                'resource_type' => $conflict->resourceType,
                'resource_id' => $conflict->resourceId,
                'existing_appointment_id' => $conflict->existingAppointment?->id,
                'proposed_appointment_id' => $appointment->id,
                'conflict_type' => 'overlap',
                'starts_at' => $conflict->overlapStart,
                'ends_at' => $conflict->overlapEnd,
                'resolved' => false,
            ]);

            ConflictOverride::query()->create([
                'appointment_id' => $appointment->id,
                'resource_type' => $conflict->resourceType,
                'resource_id' => $conflict->resourceId,
                'reason' => $reason,
                'overridden_by' => $actor->id,
            ]);
        }

        $this->audit->record('appointments.conflict_override', $appointment, [
            'conflict_count' => $conflicts->count(),
            'reason' => $reason,
        ], actor: $actor);
    }

    /**
     * Süre önceliği: hizmet süreleri → personelin varsayılan randevu süresi →
     * işletme varsayılanı (appointments.default_duration_minutes).
     *
     * @param  array<int, int>  $serviceIds
     * @param  array<int, int>  $employeeIds
     */
    private function resolveDuration(array $serviceIds, array $employeeIds = []): int
    {
        if ($serviceIds !== []) {
            $serviceDuration = (int) Service::query()->whereIn('id', $serviceIds)->sum('duration_minutes');

            if ($serviceDuration > 0) {
                return $serviceDuration;
            }
        }

        if ($employeeIds !== []) {
            $employeeDuration = Employee::query()
                ->whereIn('id', $employeeIds)
                ->whereNotNull('default_duration_minutes')
                ->where('default_duration_minutes', '>', 0)
                ->orderBy('id')
                ->value('default_duration_minutes');

            if ($employeeDuration !== null) {
                return (int) $employeeDuration;
            }
        }

        return (int) Setting::get('appointments.default_duration_minutes', 30);
    }

    /**
     * @param  array<int, int>  $serviceIds
     */
    private function servicesRequireTransport(array $serviceIds): bool
    {
        if ($serviceIds === []) {
            return false;
        }

        return Service::query()
            ->whereIn('id', $serviceIds)
            ->whereHas('category', fn ($q) => $q->where('requires_transport', true))
            ->exists();
    }

    /**
     * @param  array<string, mixed>|null  $transport
     */
    private function transportComplete(?array $transport): bool
    {
        return is_array($transport)
            && ! empty($transport['driver_id'])
            && ! empty($transport['vehicle_id']);
    }

    /**
     * @param  array<string, mixed>  $transport
     * @return array<int, array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    private function transportIntervals(array $transport, CarbonImmutable $serviceStart, CarbonImmutable $serviceEnd): array
    {
        $travelMinutes = (int) ($transport['travel_minutes'] ?? Setting::get('transport.default_travel_minutes', 30));
        $pickupAt = isset($transport['pickup_at'])
            ? CarbonImmutable::parse($transport['pickup_at'])->utc()
            : $serviceStart->subMinutes($travelMinutes);

        return TransportPlanner::intervalsFor(
            $pickupAt,
            $travelMinutes,
            $serviceStart,
            $serviceEnd,
            WaitPolicy::tryFrom($transport['wait_policy'] ?? 'drop_off') ?? WaitPolicy::DropOff,
            (bool) ($transport['return_required'] ?? false),
            isset($transport['return_minutes']) ? (int) $transport['return_minutes'] : null,
            (int) Setting::get('transport.buffer_minutes', 10),
        );
    }

    /**
     * @param  array<int, int>  $employeeIds
     * @param  array<string, mixed>|null  $transport
     * @return array<int, array{0: string, 1: int|string, 2: string}>
     */
    private function lockResources(array $employeeIds, ?array $transport, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $dates = collect([$start->toDateString(), $end->toDateString()])->unique();

        $resources = [];

        foreach ($employeeIds as $employeeId) {
            foreach ($dates as $date) {
                $resources[] = ['employee', $employeeId, $date];
            }
        }

        if ($transport !== null && $this->transportComplete($transport)) {
            $pickupAt = isset($transport['pickup_at'])
                ? CarbonImmutable::parse($transport['pickup_at'])->utc()
                : $start;
            $pickupDates = collect([$pickupAt->toDateString(), $end->toDateString()])->unique();

            foreach ($pickupDates as $date) {
                $resources[] = ['driver', (int) $transport['driver_id'], $date];
                $resources[] = ['vehicle', (int) $transport['vehicle_id'], $date];
            }
        }

        return $resources;
    }

    /**
     * Onay + hatırlatma kayıtları: yalnızca birincil + SMS izinli alıcı için
     * (SmsRecipientResolver kuralları). Her aralık ayrı `dedup_key` alır:
     * `appointment_reminder:{saat}:{randevu}:{telefon}`.
     * Onay SMS'i `appointment_confirmation` şablonuyla anında kuyruğa girer.
     */
    private function scheduleReminders(Appointment $appointment, bool $includeConfirmation = false): void
    {
        foreach ($this->reminderTargets($appointment, $includeConfirmation) as $dedupKey => $attributes) {
            $this->upsertReminder($appointment, $dedupKey, $attributes);
        }
    }

    private function rescheduleReminders(Appointment $appointment): void
    {
        $targets = $this->reminderTargets($appointment, includeConfirmation: false);

        // Kaldırılan aralıklar / izni düşen alıcılar iptal edilir; onay kaydına dokunulmaz.
        $appointment->reminders()
            ->where('status', AppointmentReminder::STATUS_PENDING)
            ->where('template_code', 'appointment_reminder')
            ->when($targets !== [], fn ($query) => $query->whereNotIn('dedup_key', array_keys($targets)))
            ->update(['status' => AppointmentReminder::STATUS_CANCELLED]);

        foreach ($targets as $dedupKey => $attributes) {
            $this->upsertReminder($appointment, $dedupKey, $attributes);
        }
    }

    /**
     * @return array<string, array<string, mixed>> dedup_key => alanlar
     */
    private function reminderTargets(Appointment $appointment, bool $includeConfirmation): array
    {
        $timezone = config('littclinic.timezone', 'Europe/Istanbul');
        $now = CarbonImmutable::now($timezone);
        $startLocal = CarbonImmutable::instance($appointment->start_at)->setTimezone($timezone);

        // WhatsApp Business yapılandırıldıysa ve hastanın WhatsApp izni varsa
        // hatırlatma WhatsApp'tan gider; aksi halde SMS kullanılır.
        $whatsappConfigured = app(WhatsAppProviderInterface::class)->isConfigured();

        $recipients = app(SmsRecipientResolver::class)->reminderRecipients($appointment->patient, $whatsappConfigured);

        if ($recipients->isEmpty()) {
            return [];
        }

        $targets = [];

        foreach ($recipients as $contact) {
            if ($includeConfirmation && $contact->sms_consent) {
                $key = SmsRecipientResolver::deduplicationKey(
                    'appointment_confirmation',
                    $appointment->id,
                    $contact->phone,
                );

                $targets[$key] = [
                    'channel' => 'sms',
                    'template_code' => 'appointment_confirmation',
                    'recipient_phone' => $contact->phone,
                    'recipient_name' => $contact->name,
                    'send_at' => $this->confirmationSendAt($now),
                    'status' => AppointmentReminder::STATUS_PENDING,
                ];
            }

            foreach ($this->reminderHours() as $hoursBefore) {
                $sendAt = $this->reminderSendAt($startLocal, $hoursBefore, $now);

                if ($sendAt === null) {
                    continue;
                }

                $key = SmsRecipientResolver::deduplicationKey(
                    'appointment_reminder:'.$hoursBefore,
                    $appointment->id,
                    $contact->phone,
                );

                $targets[$key] = [
                    'channel' => $whatsappConfigured && $contact->whatsapp_consent ? 'whatsapp' : 'sms',
                    'template_code' => 'appointment_reminder',
                    'recipient_phone' => $contact->phone,
                    'recipient_name' => $contact->name,
                    'send_at' => $sendAt,
                    'status' => AppointmentReminder::STATUS_PENDING,
                ];
            }
        }

        return $targets;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function upsertReminder(Appointment $appointment, string $dedupKey, array $attributes): void
    {
        $existing = $appointment->reminders()->where('dedup_key', $dedupKey)->first();

        if ($existing) {
            // Gönderilmiş hatırlatma aynı aralık için tekrar oluşturulmaz.
            if ($existing->status === AppointmentReminder::STATUS_SENT) {
                return;
            }

            $existing->forceFill($attributes + ['sent_at' => null, 'error' => null])->save();

            return;
        }

        $appointment->reminders()->create($attributes + ['dedup_key' => $dedupKey]);
    }

    /**
     * Ayarlardaki hatırlatma aralıkları (saat). Virgülle ayrılmış liste veya
     * tek sayı kabul edilir; örn. "24,2".
     *
     * @return array<int, int>
     */
    private function reminderHours(): array
    {
        $raw = Setting::get('notifications.reminder_hours_before');

        if ($raw === null || $raw === '') {
            $raw = config('notifications.reminders.hours_before', [24, 2]);
        }

        $values = is_array($raw) ? $raw : explode(',', (string) $raw);
        $hours = [];

        foreach ($values as $value) {
            $hour = is_numeric($value) ? (int) $value : 0;

            if ($hour >= 1 && $hour <= 168) {
                $hours[] = $hour;
            }
        }

        $hours = array_values(array_unique($hours));
        rsort($hours, SORT_NUMERIC);

        return $hours !== [] ? $hours : [24];
    }

    /**
     * Hatırlatma zamanı: randevu - saat; 09:00–20:00 penceresi dışındaysa
     * sonraki uygun pencere başına (09:30) taşınır. Geçmişte kalan veya
     * randevuya 30 dakikadan az kalan hatırlatmalar gönderilmez.
     */
    private function reminderSendAt(CarbonInterface $startLocal, int $hoursBefore, CarbonInterface $nowLocal): ?CarbonInterface
    {
        $candidate = $this->withinSendWindow($startLocal->subHours($hoursBefore));

        if ($candidate->lt($nowLocal)) {
            return null;
        }

        $leadMinutes = ($startLocal->getTimestamp() - $candidate->getTimestamp()) / 60;
        $minLead = (int) config('notifications.reminders.min_lead_minutes', 30);

        if ($leadMinutes < $minLead) {
            return null;
        }

        return $candidate->utc();
    }

    /**
     * Sessiz saat penceresi (varsayılan 09:00–20:00). Pencere dışındaki anı
     * bir sonraki uygun pencereye (varsayılan 09:30) taşır.
     */
    private function withinSendWindow(CarbonInterface $moment): CarbonInterface
    {
        $moment = CarbonImmutable::instance($moment);

        $windowStart = (string) config('notifications.reminders.window_start', '09:00');
        $windowEnd = (string) config('notifications.reminders.window_end', '20:00');
        $shift = (string) config('notifications.reminders.window_shift', '09:30');

        $dayStart = $moment->startOfDay()->setTimeFromTimeString($windowStart);
        $dayEnd = $moment->startOfDay()->setTimeFromTimeString($windowEnd);

        if ($moment->lt($dayStart)) {
            return $moment->startOfDay()->setTimeFromTimeString($shift);
        }

        if ($moment->gt($dayEnd)) {
            return $moment->addDay()->startOfDay()->setTimeFromTimeString($shift);
        }

        return $moment;
    }

    private function confirmationSendAt(CarbonInterface $nowLocal): CarbonInterface
    {
        return $this->withinSendWindow($nowLocal)->utc();
    }

    private function transition(Appointment $appointment, AppointmentStatus $to, User $actor): Appointment
    {
        $allowed = [
            AppointmentStatus::Scheduled->value => [
                AppointmentStatus::Confirmed->value,
                AppointmentStatus::Completed->value,
                AppointmentStatus::NoShow->value,
            ],
            AppointmentStatus::Confirmed->value => [
                AppointmentStatus::Completed->value,
                AppointmentStatus::NoShow->value,
            ],
        ];

        $from = $appointment->status;

        if (! in_array($to->value, $allowed[$from->value] ?? [], true)) {
            throw ValidationException::withMessages([
                'appointment' => ["'{$from->label()}' durumundaki randevu '{$to->label()}' durumuna alınamaz."],
            ]);
        }

        DB::transaction(function () use ($appointment, $from, $to, $actor): void {
            $appointment->forceFill(['status' => $to])->save();

            $appointment->statusHistory()->create([
                'from_status' => $from->value,
                'to_status' => $to->value,
                'changed_by' => $actor->id,
            ]);
        });

        $this->audit->record('appointments.status.'.$to->value, $appointment, [
            'from' => $from->value,
        ], actor: $actor);

        return $appointment->fresh();
    }
}
