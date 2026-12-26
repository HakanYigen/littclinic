<?php

namespace App\Modules\Patients\Http\Controllers;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Models\AppointmentReminder;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Audit\Services\AuditEventPresenter;
use App\Modules\Finance\Models\PatientInvoice;
use App\Modules\Finance\Models\PatientPayment;
use App\Modules\Laboratory\Models\LabOrder;
use App\Modules\Laboratory\Models\LabSpecimen;
use App\Modules\Notifications\Models\NotificationLog;
use App\Modules\Patients\Http\Requests\PatientRestrictionRequest;
use App\Modules\Patients\Http\Requests\PatientStoreRequest;
use App\Modules\Patients\Http\Requests\PatientUpdateRequest;
use App\Modules\Patients\Http\Resources\PatientResource;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientContact;
use App\Modules\Patients\Services\PatientService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PatientController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly PatientService $patients,
        private readonly AuditEventPresenter $auditPresenter,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('view', Patient::class);

        $query = Patient::query()->with('contacts')->orderBy('id', 'desc');

        if ($search = $request->string('q')->toString()) {
            $term = '%'.$search.'%';
            $query->where(function ($q) use ($term) {
                $q->where('first_name', 'like', $term)
                    ->orWhere('last_name', 'like', $term)
                    ->orWhere('patient_no', 'like', $term)
                    ->orWhere('phone_primary', 'like', $term)
                    ->orWhereHas('contacts', fn ($c) => $c->where('phone', 'like', $term)->orWhere('name', 'like', $term));
            });
        }

        if (in_array($request->query('status'), [Patient::STATUS_ACTIVE, Patient::STATUS_ARCHIVED], true)) {
            $query->where('status', $request->query('status'));
        }

        if ($request->boolean('restricted')) {
            $query->where('is_restricted', true);
        }

        // Hizmet grubu filtresi: seçilen hizmeti almış (randevusu olan) hastalar.
        $serviceId = $request->integer('service_id');

        if ($serviceId > 0) {
            $query->whereHas('appointments.services', fn ($services) => $services->where('services.id', $serviceId));
        }

        $patients = $query->paginate(20);

        // Paginator meta'sı (current_page, last_page, total, from, to) zaten
        // yanıta dahildir; ayrıca `additional(['meta' => ...])` eklemek alanları
        // [değer, değer] dizisine çeviriyordu.
        return PatientResource::collection($patients)->response();
    }

    /**
     * Hizmete göre hasta grupları: randevularda kullanılan hizmetler ve
     * o hizmeti almış farklı hasta sayıları (hasta listesi filtre paneli için).
     */
    public function serviceGroups(): JsonResponse
    {
        $this->authorize('view', Patient::class);

        $groups = DB::table('appointment_services as aps')
            ->join('appointments as a', 'a.id', '=', 'aps.appointment_id')
            ->join('services as s', 's.id', '=', 'aps.service_id')
            ->selectRaw('s.id, s.name, COUNT(DISTINCT a.patient_id) as patient_count')
            ->groupBy('s.id', 's.name')
            ->havingRaw('COUNT(DISTINCT a.patient_id) > 0')
            ->orderByDesc('patient_count')
            ->orderBy('s.name')
            ->get()
            ->map(fn ($row) => [
                'service_id' => (int) $row->id,
                'name' => $row->name,
                'patient_count' => (int) $row->patient_count,
            ]);

        return response()->json(['data' => $groups]);
    }

    public function store(PatientStoreRequest $request): JsonResponse
    {
        $this->authorize('create', Patient::class);

        $result = $this->patients->create($request->validated(), $request->user());

        $duplicate = $result['duplicate_of'];

        return response()->json([
            'data' => new PatientResource($result['patient']->load('contacts')),
            'duplicate_warning' => $duplicate ? [
                'message' => 'Aynı telefon numarasıyla kayıtlı aktif bir hasta bulunuyor. Otomatik birleştirme yapılmadı.',
                'patient_id' => $duplicate->id,
                'patient_no' => $duplicate->patient_no,
                'full_name' => $duplicate->full_name,
            ] : null,
        ], 201);
    }

    public function show(Request $request, Patient $patient): JsonResponse
    {
        $this->authorize('view', $patient);

        return response()->json([
            'data' => $this->profileResource($patient),
        ]);
    }

    public function update(PatientUpdateRequest $request, Patient $patient): JsonResponse
    {
        $this->authorize('update', $patient);

        $patient = $this->patients->update($patient, $request->validated(), $request->user());

        return response()->json([
            'data' => $this->profileResource($patient),
        ]);
    }

    public function archive(Request $request, Patient $patient): JsonResponse
    {
        $this->authorize('archive', $patient);

        return response()->json([
            'data' => new PatientResource($this->patients->archive($patient, $request->user())),
        ]);
    }

    public function updateRestriction(PatientRestrictionRequest $request, Patient $patient): JsonResponse
    {
        $this->authorize('update', $patient);

        $patient = $this->patients->setRestriction(
            $patient,
            $request->boolean('is_restricted'),
            $request->input('restriction_reason'),
            $request->user(),
        );

        return response()->json([
            'data' => $this->profileResource($patient),
        ]);
    }

    public function destroy(Request $request, Patient $patient): JsonResponse
    {
        $this->authorize('delete', $patient);

        $this->patients->delete($patient, $request->user());

        return response()->json(['message' => 'Hasta silindi.']);
    }

    /**
     * Hasta zaman çizelgesi: hasta, randevu, laboratuvar, fatura ve ödeme
     * audit kayıtlarını kronolojik olarak döndürür.
     */
    public function timeline(Request $request, Patient $patient): JsonResponse
    {
        $this->authorize('view', $patient);

        $appointmentIds = Appointment::query()->where('patient_id', $patient->id)->pluck('id');
        $labOrderIds = LabOrder::query()->where('patient_id', $patient->id)->pluck('id');
        $specimenIds = LabSpecimen::query()->whereIn('lab_order_id', $labOrderIds)->pluck('id');
        $invoiceIds = PatientInvoice::query()->where('patient_id', $patient->id)->pluck('id');
        $paymentIds = PatientPayment::query()->where('patient_id', $patient->id)->pluck('id');

        $events = AuditLog::query()
            ->with('actor')
            ->where(function ($query) use ($patient, $appointmentIds, $labOrderIds, $specimenIds, $invoiceIds, $paymentIds): void {
                $query
                    ->where(fn ($q) => $q->where('subject_type', Patient::class)->where('subject_id', $patient->id))
                    ->orWhere(fn ($q) => $q->where('subject_type', Appointment::class)->whereIn('subject_id', $appointmentIds))
                    ->orWhere(fn ($q) => $q->where('subject_type', LabOrder::class)->whereIn('subject_id', $labOrderIds))
                    ->orWhere(fn ($q) => $q->where('subject_type', LabSpecimen::class)->whereIn('subject_id', $specimenIds))
                    ->orWhere(fn ($q) => $q->where('subject_type', PatientInvoice::class)->whereIn('subject_id', $invoiceIds))
                    ->orWhere(fn ($q) => $q->where('subject_type', PatientPayment::class)->whereIn('subject_id', $paymentIds));
            })
            ->orderByDesc('created_at')
            ->limit(100)
            ->get()
            ->map(fn (AuditLog $log) => [
                'id' => 'audit-'.$log->id,
                'action' => $log->action,
                'action_label' => $this->auditPresenter->actionLabel($log->action),
                'actor' => $log->actor ? [
                    'id' => $log->actor->getKey(),
                    'name' => $log->actor->name ?? null,
                ] : null,
                'subject' => [
                    'type' => $log->subject_type,
                    'id' => $log->subject_id,
                    'label' => $this->auditPresenter->subjectLabel($log->subject_type),
                ],
                'metadata' => $log->metadata,
                'created_at' => $log->created_at?->toIso8601String(),
            ]);

        return response()->json(['data' => $events]);
    }

    /**
     * İletişim geçmişi: bu hastanın SMS/WhatsApp hatırlatmaları ve sağlayıcı
     * gönderim/teslimat kayıtları (alıcı numara maskelenir).
     *
     * Durumlar: pending (planlandı) · sent (sağlayıcıya iletildi) ·
     * accepted (sağlayıcı kabul etti, TESLİMAT değil) · delivered (operatör teslimatı doğruladı) ·
     * failed (başarısız) · cancelled (iptal) · not_configured (sağlayıcı yapılandırılmadı).
     */
    public function communicationHistory(Request $request, Patient $patient): JsonResponse
    {
        $this->authorize('view', $patient);

        $contactsByPhone = $patient->contacts()
            ->get()
            ->keyBy(fn ($contact) => preg_replace('/\D+/', '', (string) $contact->phone));

        $reminders = AppointmentReminder::query()
            ->with('appointment:id,start_at,status')
            ->whereHas('appointment', fn ($query) => $query->where('patient_id', $patient->id))
            ->orderByDesc('send_at')
            ->limit(100)
            ->get()
            ->map(fn (AppointmentReminder $reminder) => [
                'id' => $reminder->id,
                'kind' => 'reminder',
                'channel' => $reminder->channel,
                'recipient' => $this->maskPhone($reminder->recipient_phone),
                ...$this->recipientDetails($reminder->recipient_phone, $reminder->recipient_name, $contactsByPhone),
                'status' => $reminder->status,
                'scheduled_at' => $reminder->send_at?->toIso8601String(),
                'sent_at' => $reminder->sent_at?->toIso8601String(),
                'delivered_at' => null,
                'provider_message_id' => null,
                'error' => $reminder->error,
                'message' => null,
                'appointment' => $reminder->appointment ? [
                    'id' => $reminder->appointment->id,
                    'start_at' => $reminder->appointment->start_at?->toIso8601String(),
                    'status' => $reminder->appointment->status?->value,
                ] : null,
            ]);

        $logs = NotificationLog::query()
            ->with('job.reminder.appointment:id,start_at,status')
            ->whereHas('job.reminder.appointment', fn ($query) => $query->where('patient_id', $patient->id))
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (NotificationLog $log) => [
                'id' => $log->id,
                'kind' => 'log',
                'channel' => $log->channel,
                'recipient' => $this->maskPhone($log->job?->recipient_phone),
                ...$this->recipientDetails($log->job?->recipient_phone, $log->job?->recipient_name, $contactsByPhone),
                'status' => $log->status,
                'scheduled_at' => $log->job?->scheduled_at?->toIso8601String(),
                'sent_at' => $log->sent_at?->toIso8601String(),
                'delivered_at' => $log->delivered_at?->toIso8601String(),
                'provider_message_id' => $log->provider_message_id,
                'error' => $log->error_message ?? $log->error_code,
                'message' => $log->job?->rendered_body,
                'appointment' => $log->job?->reminder?->appointment ? [
                    'id' => $log->job->reminder->appointment->id,
                    'start_at' => $log->job->reminder->appointment->start_at?->toIso8601String(),
                    'status' => $log->job->reminder->appointment->status?->value,
                ] : null,
            ]);

        return response()->json([
            'data' => [
                'reminders' => $reminders,
                'logs' => $logs,
            ],
        ]);
    }

    /**
     * SMS alıcısının adı ve hasta yakınlığı; numara hasta kişileriyle
     * eşleşiyorsa kişi kaydından, değilse gönderim kaydındaki addan gelir.
     *
     * @param  Collection<string, PatientContact>  $contactsByPhone
     * @return array{recipient_name: string|null, recipient_relationship: string|null}
     */
    private function recipientDetails(?string $phone, ?string $name, Collection $contactsByPhone): array
    {
        $normalized = preg_replace('/\D+/', '', (string) $phone);
        $contact = $normalized !== '' ? $contactsByPhone->get($normalized) : null;

        return [
            'recipient_name' => $contact?->name ?? $name,
            'recipient_relationship' => $contact?->relation,
        ];
    }

    /**
     * Hasta profil yanıtı: iletişim, adres, etiket, izin ve işaretleyen
     * kullanıcı bilgileriyle birlikte (show/update/restriction ortak).
     */
    private function profileResource(Patient $patient): PatientResource
    {
        return new PatientResource(
            $patient->load(['contacts' => fn ($q) => $q->orderByDesc('is_primary')->orderBy('id'), 'addresses', 'tags', 'consents', 'restrictedBy:id,name'])
        );
    }

    private function maskPhone(?string $phone): ?string
    {
        if (! $phone) {
            return null;
        }

        return mb_substr($phone, 0, 4).'***'.mb_substr($phone, -2);
    }
}
