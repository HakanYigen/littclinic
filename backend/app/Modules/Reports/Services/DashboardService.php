<?php

namespace App\Modules\Reports\Services;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Attendance\Models\EmployeeAttendance;
use App\Modules\Finance\Models\CashClosing;
use App\Modules\Finance\Models\CashTransaction;
use App\Modules\Finance\Models\PatientInvoice;
use App\Modules\Finance\Models\PatientPayment;
use App\Modules\Finance\Models\SupplierPayment;
use App\Modules\Finance\Services\CashService;
use App\Modules\Laboratory\Models\LabSpecimen;
use App\Modules\Notifications\Models\NotificationJob;
use App\Modules\Notifications\Models\NotificationLog;
use App\Modules\Printing\Models\PrintJob;
use App\Modules\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Rol bazlı dashboard: her kullanıcı yalnızca yetkili olduğu kartları görür.
 * Değerler gerçek sorgulardan gelir; sabit demo rakam yoktur.
 */
class DashboardService
{
    public function for(User $user): array
    {
        $timezone = config('littclinic.timezone', 'Europe/Istanbul');
        $now = CarbonImmutable::now($timezone);
        $start = $now->startOfDay()->utc();
        $end = $now->endOfDay()->utc();

        $cards = [];
        $actions = [];

        $openInvoices = collect();
        if ($user->hasPermission('patients.finance.view')) {
            $openInvoices = PatientInvoice::query()
                ->with('patient:id,first_name,last_name,patient_no')
                ->where('status', '<>', 'cancelled')
                ->get()
                ->filter(fn (PatientInvoice $invoice) => (float) $invoice->total_amount - (float) $invoice->paid_amount > 0);
        }

        if ($user->hasPermission('appointments.view')) {
            $counts = Appointment::query()
                ->whereBetween('start_at', [$start, $end])
                ->selectRaw('status, COUNT(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status');

            $cards[] = $this->card(
                'appointments_today',
                'Bugünkü Randevular',
                (string) $counts->sum(),
                '',
                [
                    ['label' => 'Planlandı', 'value' => (string) ($counts['scheduled'] ?? 0)],
                    ['label' => 'Tamamlandı', 'value' => (string) ($counts['completed'] ?? 0)],
                    ['label' => 'İptal', 'value' => (string) ($counts['cancelled'] ?? 0)],
                    ['label' => 'Gelmedi', 'value' => (string) ($counts['no_show'] ?? 0)],
                ],
                '/randevular',
            );
        }

        if ($user->hasPermission('finance.payments.view')) {
            $collections = PatientPayment::query()
                ->where('status', 'completed')
                ->whereBetween('paid_at', [$start, $end])
                ->get();

            $cards[] = $this->card(
                'collections_today',
                'Bugünkü Tahsilat',
                number_format((float) $collections->sum('amount'), 2, '.', ''),
                '₺',
                [['label' => 'İşlem', 'value' => (string) $collections->count()]],
                '/kasa',
            );
        }

        if ($user->hasPermission('finance.expenses.view')) {
            $expenses = SupplierPayment::query()
                ->where('status', 'completed')
                ->whereBetween('paid_at', [$start, $end])
                ->sum('amount');

            $cards[] = $this->card('expenses_today', 'Bugünkü Gider', number_format((float) $expenses, 2, '.', ''), '₺', [], '/kasa');
        }

        if ($user->hasPermission('finance.cash.view')) {
            $summary = app(CashService::class)->summary($now);

            $cards[] = $this->card('cash_expected', 'Beklenen Kasa', $summary['expected_cash'], '₺', [
                ['label' => 'Nakit giriş', 'value' => $summary['cash_in']],
                ['label' => 'Nakit çıkış', 'value' => $summary['cash_out']],
            ], '/kasa');
        }

        if ($user->hasPermission('lab_orders.view')) {
            $specimens = LabSpecimen::query()
                ->selectRaw('status, COUNT(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status');

            $cards[] = $this->card('lab_pending', 'Laboratuvar Bekleyen', (string) (($specimens['ready_for_collection'] ?? 0) + ($specimens['collected'] ?? 0)), 'numune', [
                ['label' => 'Kan alma bekliyor', 'value' => (string) ($specimens['ready_for_collection'] ?? 0)],
                ['label' => 'Alındı', 'value' => (string) ($specimens['collected'] ?? 0)],
                ['label' => 'Teslim', 'value' => (string) ($specimens['handed_over'] ?? 0)],
            ], '/laboratuvar');
        }

        if ($user->hasPermission('printing.jobs.view')) {
            $failed = PrintJob::query()->where('status', 'failed')->count();
            $queued = PrintJob::query()->whereIn('status', ['queued', 'claimed'])->count();

            $cards[] = $this->card('print_queue', 'Baskı Kuyruğu', (string) $queued, 'bekleyen', [
                ['label' => 'Hatalı iş', 'value' => (string) $failed],
            ], '/laboratuvar');
        }

        if ($user->hasPermission('attendance.manage')) {
            $open = EmployeeAttendance::query()->whereNull('clock_out_at')->count();

            $cards[] = $this->card('staff_clocked_in', 'İçerideki Personel', (string) $open, 'kişi', [], '/puantaj');
        }

        if ($user->hasPermission('patients.finance.view')) {
            $remaining = $openInvoices->sum(fn (PatientInvoice $invoice) => max(0, (float) $invoice->total_amount - (float) $invoice->paid_amount));

            $cards[] = $this->card('patient_balance', 'Hasta Açık Bakiyesi', number_format($remaining, 2, '.', ''), '₺', [], '/hastalar');
        }

        // Kendi durumu (herkes): açık vardiya + bugünkü kendi randevuları
        if ($user->hasPermission('attendance.self.clock') && $user->employee) {
            $open = EmployeeAttendance::query()
                ->where('employee_id', $user->employee->id)
                ->whereNull('clock_out_at')
                ->first();

            $cards[] = $this->card('my_attendance', 'Vardiyam', $open ? 'Açık' : 'Kapalı', '', [
                ['label' => 'Giriş', 'value' => $open?->clock_in_at?->setTimezone($timezone)->format('H:i') ?? '—'],
            ], '/puantaj');
        }

        if ($user->employee && $user->hasPermission('appointments.view')) {
            $mine = Appointment::query()
                ->whereBetween('start_at', [$start, $end])
                ->whereHas('employees', fn ($query) => $query->where('employees.id', $user->employee->id))
                ->count();

            $cards[] = $this->card('my_appointments_today', 'Bugünkü Randevularım', (string) $mine, '', [], '/randevular');
        }

        if ($user->hasPermission('settings.manage')) {
            $cards[] = $this->card('queue', 'Kuyruk', (string) DB::table('jobs')->count(), 'bekleyen', [
                ['label' => 'Başarısız', 'value' => (string) DB::table('failed_jobs')->count()],
            ], null);
        }

        if ($user->hasPermission('appointments.view')) {
            $overdueQuery = Appointment::query()
                ->whereIn('status', ['scheduled', 'confirmed'])
                ->where('start_at', '<', $now->utc())
                ->where('start_at', '>=', $now->subDays(7)->utc());

            $overdueCount = (clone $overdueQuery)->count();

            if ($overdueCount > 0) {
                $items = (clone $overdueQuery)
                    ->with('patient:id,first_name,last_name,patient_no')
                    ->orderBy('start_at')
                    ->limit(5)
                    ->get()
                    ->map(fn (Appointment $appointment) => $this->appointmentActionItem($appointment))
                    ->all();

                $actions[] = $this->action(
                    'overdue_appointments',
                    'Geciken randevular',
                    $overdueCount,
                    'danger',
                    'Saati geçmiş ancak hâlâ planlı/onaylı randevular (son 7 gün).',
                    '/randevular',
                    null,
                    null,
                    $items,
                );
            }

            $pendingQuery = Appointment::query()
                ->where('status', 'scheduled')
                ->where('start_at', '>=', $now->utc());

            $pendingCount = (clone $pendingQuery)->count();

            if ($pendingCount > 0) {
                $items = (clone $pendingQuery)
                    ->with('patient:id,first_name,last_name,patient_no')
                    ->orderBy('start_at')
                    ->limit(5)
                    ->get()
                    ->map(fn (Appointment $appointment) => $this->appointmentActionItem($appointment))
                    ->all();

                $actions[] = $this->action(
                    'pending_appointments',
                    'Onay bekleyen randevular',
                    $pendingCount,
                    'warning',
                    'Gelecekteki planlı randevular onay bekliyor.',
                    '/randevular',
                    null,
                    null,
                    $items,
                );
            }
        }

        if ($user->hasPermission('lab_orders.view')) {
            $waitingQuery = LabSpecimen::query()
                ->where('status', 'ready_for_collection')
                ->where('created_at', '<', $now->subHours(2)->utc());

            $waitingCount = (clone $waitingQuery)->count();

            if ($waitingCount > 0) {
                $items = (clone $waitingQuery)
                    ->with('order.patient:id,first_name,last_name,patient_no')
                    ->orderBy('created_at')
                    ->limit(5)
                    ->get()
                    ->map(fn (LabSpecimen $specimen) => [
                        'label' => $specimen->specimen_no,
                        'meta' => $specimen->order?->patient?->full_name,
                        'value' => null,
                        'unit' => null,
                        'link' => '/laboratuvar',
                    ])
                    ->all();

                $actions[] = $this->action(
                    'lab_waiting',
                    'Kan alma bekleyen numuneler',
                    $waitingCount,
                    'danger',
                    '2 saatten uzun süredir kan alma bekleyen numuneler.',
                    '/laboratuvar',
                    null,
                    null,
                    $items,
                );
            }
        }

        if ($user->hasPermission('notifications.logs.view')) {
            $failedJobs = NotificationJob::query()->where('status', 'failed')->count();

            if ($failedJobs > 0) {
                $notConfigured = NotificationLog::query()->where('status', 'not_configured')->count();

                $items = NotificationJob::query()
                    ->where('status', 'failed')
                    ->orderByDesc('id')
                    ->limit(5)
                    ->get()
                    ->map(fn (NotificationJob $job) => [
                        'label' => $job->recipient_name ?? $this->maskPhone($job->recipient_phone) ?? 'Alıcı',
                        'meta' => strtoupper((string) $job->channel).' · '.($job->error_message ?? 'Gönderim başarısız'),
                        'value' => null,
                        'unit' => null,
                        'link' => '/bildirimler',
                    ])
                    ->all();

                $actions[] = $this->action(
                    'failed_notifications',
                    'Başarısız SMS/WhatsApp',
                    $failedJobs,
                    'warning',
                    $notConfigured > 0
                        ? $notConfigured.' sağlayıcı yapılandırma kaydı da bulunuyor.'
                        : 'SMS/WhatsApp gönderimi başarısız olan işler.',
                    '/bildirimler',
                    null,
                    null,
                    $items,
                );
            }
        }

        if ($user->hasPermission('finance.cash.view')) {
            $closing = CashClosing::query()
                ->whereDate('closing_date', $now->toDateString())
                ->first();

            $hasTransactions = CashTransaction::query()
                ->whereBetween('occurred_at', [$start, $end])
                ->exists();

            if (! $closing && $hasTransactions) {
                $actions[] = $this->action(
                    'cash_closing_missing',
                    'Kasa kapanışı yapılmadı',
                    1,
                    'warning',
                    'Bugünkü kasa hareketleri için gün sonu kapanışı yapılmadı.',
                    '/kasa',
                );
            } elseif ($closing && $closing->status === CashClosing::STATUS_CLOSED) {
                $actions[] = $this->action(
                    'cash_closing_pending',
                    'Kasa kapanışı onay bekliyor',
                    1,
                    'info',
                    'Gün sonu kapanışı kapatıldı, onay bekliyor.',
                    '/kasa',
                );
            }
        }

        if ($user->hasPermission('attendance.manage')) {
            $staleQuery = EmployeeAttendance::query()
                ->whereNull('clock_out_at')
                ->where('clock_in_at', '<', $now->subHours(12)->utc());

            $staleCount = (clone $staleQuery)->count();

            if ($staleCount > 0) {
                $items = (clone $staleQuery)
                    ->with('employee.user:id,name')
                    ->orderBy('clock_in_at')
                    ->limit(5)
                    ->get()
                    ->map(fn (EmployeeAttendance $attendance) => [
                        'label' => $attendance->employee?->display_name ?? 'Personel',
                        'meta' => $attendance->clock_in_at?->setTimezone($timezone)->format('d.m H:i'),
                        'value' => null,
                        'unit' => null,
                        'link' => '/puantaj',
                    ])
                    ->all();

                $actions[] = $this->action(
                    'stale_shifts',
                    'Açık vardiyası unutulmuş personel',
                    $staleCount,
                    'warning',
                    '12 saatten uzun süredir çıkış yapılmamış vardiyalar.',
                    '/puantaj',
                    null,
                    null,
                    $items,
                );
            }
        }

        if ($user->hasPermission('patients.finance.view') && $openInvoices->isNotEmpty()) {
            $patientCount = $openInvoices->pluck('patient_id')->unique()->count();
            $total = $openInvoices->sum(fn (PatientInvoice $invoice) => max(0, (float) $invoice->total_amount - (float) $invoice->paid_amount));

            $items = $openInvoices
                ->groupBy('patient_id')
                ->map(function ($invoices) {
                    $first = $invoices->first();
                    $balance = $invoices->sum(fn (PatientInvoice $invoice) => max(0, (float) $invoice->total_amount - (float) $invoice->paid_amount));

                    return [
                        'label' => $first->patient?->full_name ?? 'Hasta',
                        'meta' => $first->patient?->patient_no,
                        'value' => number_format((float) $balance, 2, '.', ''),
                        'unit' => '₺',
                        'link' => '/hastalar/'.$first->patient_id,
                    ];
                })
                ->sortByDesc(fn (array $item) => (float) $item['value'])
                ->take(5)
                ->values()
                ->all();

            $actions[] = $this->action(
                'open_balances',
                'Açık bakiyeli hastalar',
                $patientCount,
                'warning',
                'Tahsil edilmemiş hasta bakiyeleri.',
                '/hastalar',
                number_format((float) $total, 2, '.', ''),
                '₺',
                $items,
            );
        }

        $nextPatients = [];

        if ($user->hasPermission('appointments.view')) {
            $nextPatients = Appointment::query()
                ->whereIn('status', ['scheduled', 'confirmed'])
                ->whereBetween('start_at', [$now->utc(), $end])
                ->with([
                    'patient:id,first_name,last_name,patient_no',
                    'services:id,name',
                    'employees.user:id,name,display_color',
                ])
                ->orderBy('start_at')
                ->limit(4)
                ->get()
                ->map(fn (Appointment $appointment) => [
                    'id' => $appointment->id,
                    'time' => $appointment->start_at->setTimezone($timezone)->format('H:i'),
                    'patient' => $appointment->patient?->full_name ?? 'Hasta',
                    'patient_id' => $appointment->patient_id,
                    'patient_no' => $appointment->patient?->patient_no,
                    'service' => $appointment->services->first()?->name,
                    'employee' => $appointment->employees->first()?->display_name,
                    'employee_color' => $appointment->employees->first()?->user?->display_color,
                    'status' => $appointment->status->value,
                ])
                ->all();
        }

        return [
            'date' => $now->toDateString(),
            'timezone' => $timezone,
            'user' => ['id' => $user->id, 'name' => $user->name, 'roles' => $user->roles()->pluck('slug')],
            'cards' => $cards,
            'actions' => $actions,
            'next_patients' => $nextPatients,
        ];
    }

    /**
     * @param  array<int, array{label: string, value: string}>  $meta
     * @return array<string, mixed>
     */
    private function card(string $key, string $title, string $value, string $unit, array $meta, ?string $link): array
    {
        return [
            'key' => $key,
            'title' => $title,
            'value' => $value,
            'unit' => $unit,
            'meta' => $meta,
            'link' => $link,
        ];
    }

    /**
     * @param  array<int, array{label: string, meta: string|null, value: string|null, unit: string|null, link: string|null}>  $items
     * @return array<string, mixed>
     */
    private function action(
        string $key,
        string $title,
        int $count,
        string $severity,
        string $description,
        ?string $link = null,
        ?string $value = null,
        ?string $unit = null,
        array $items = [],
    ): array {
        return compact('key', 'title', 'count', 'severity', 'description', 'link', 'value', 'unit', 'items');
    }

    /**
     * @return array{label: string, meta: string|null, value: null, unit: null, link: string}
     */
    private function appointmentActionItem(Appointment $appointment): array
    {
        return [
            'label' => $appointment->patient?->full_name ?? 'Hasta',
            'meta' => $appointment->start_at?->setTimezone(config('littclinic.timezone'))->format('d.m H:i'),
            'value' => null,
            'unit' => null,
            'link' => '/randevular?appointment='.$appointment->id,
        ];
    }

    private function maskPhone(?string $phone): ?string
    {
        if (! $phone) {
            return null;
        }

        return mb_substr($phone, 0, 4).'***'.mb_substr($phone, -2);
    }
}
