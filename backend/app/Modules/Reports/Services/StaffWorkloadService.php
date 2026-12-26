<?php

namespace App\Modules\Reports\Services;

use App\Modules\Appointments\Enums\AppointmentStatus;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Cms\Models\SiteSetting;
use App\Modules\Users\Models\Employee;
use App\Modules\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Personel profili ve iş yükü raporları.
 *
 * Kurallar (şartname):
 * - Randevu sayısı ile farklı hasta sayısı ayrıdır; aynı hasta aynı gün iki
 *   seans alırsa 2 seans / 1 farklı hasta.
 * - İptal ve gelmeyen hastalar tamamlanan seans sayısına eklenmez.
 * - Gelecek randevular gerçekleşmiş hizmet sayılmaz.
 * - Çok personelli randevu her personelin profiline yansır; klinik toplamda
 *   randevu id'si ile tekilleştirilir.
 * - Gün sınırları iş zaman diliminde (Europe/Istanbul) hesaplanır.
 * - Maaş/komisyon hesaplanmaz (kapsam dışı).
 */
class StaffWorkloadService
{
    public function canAccess(User $user, Employee $employee): bool
    {
        if ($user->hasPermission('reports.staff.view_all')) {
            return true;
        }

        if (! $user->hasPermission('reports.staff.view')) {
            return false;
        }

        return (int) $user->employee?->id === (int) $employee->id;
    }

    /**
     * @return array<string, mixed>
     */
    public function profile(Employee $employee, CarbonImmutable $from, CarbonImmutable $to, ?User $viewer = null): array
    {
        $employee->load(['user', 'department:id,name']);

        $appointments = $this->appointments($employee, $from, $to);
        $daily = $this->dailyRows($appointments);
        $services = $this->serviceDistribution($appointments);

        $completed = $appointments->filter(fn (Appointment $a) => $a->status === AppointmentStatus::Completed);
        $completedMinutes = (int) $completed->sum(fn (Appointment $a) => $a->start_at->diffInMinutes($a->end_at));
        $activeDays = $completed->groupBy(fn (Appointment $a) => $this->dayKey($a))->count();

        $summary = [
            'total_appointments' => $appointments->count(),
            'completed' => $completed->count(),
            'cancelled' => $appointments->filter(fn (Appointment $a) => $a->status === AppointmentStatus::Cancelled)->count(),
            'no_show' => $appointments->filter(fn (Appointment $a) => $a->status === AppointmentStatus::NoShow)->count(),
            'upcoming' => $appointments->filter(fn (Appointment $a) => in_array($a->status, [AppointmentStatus::Scheduled, AppointmentStatus::Confirmed], true) && $a->start_at->isFuture())->count(),
            'distinct_patients' => $completed->pluck('patient_id')->unique()->count(),
            'total_completed_minutes' => $completedMinutes,
            'daily_average_completed' => $activeDays > 0 ? round($completed->count() / $activeDays, 2) : 0,
        ];

        return [
            'profile' => $this->profilePayload($employee, $viewer),
            'range' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'summary' => $summary,
            'daily' => $daily,
            'services' => $services,
            'charts' => [
                'daily_completed' => collect($daily)->map(fn ($row) => ['date' => $row['date'], 'count' => $row['completed']])->values()->all(),
                'weekly_totals' => $this->weeklyTotals($appointments),
                'monthly_totals' => $this->monthlyTotals($appointments),
                'location_split' => [
                    'center' => $completed->filter(fn (Appointment $a) => $a->location_type->value === 'center')->count(),
                    'home' => $completed->filter(fn (Appointment $a) => $a->location_type->value === 'home')->count(),
                ],
                'hour_density' => $completed
                    ->groupBy(fn (Appointment $a) => $a->start_at->setTimezone(config('littclinic.timezone'))->format('H'))
                    ->map->count()
                    ->sortKeys()
                    ->all(),
            ],
            'upcoming' => $appointments
                ->filter(fn (Appointment $a) => $a->start_at->isFuture() && in_array($a->status, [AppointmentStatus::Scheduled, AppointmentStatus::Confirmed], true))
                ->sortBy('start_at')
                ->take(10)
                ->map(fn (Appointment $a) => $this->appointmentPayload($a))
                ->values()
                ->all(),
        ];
    }

    /**
     * Bir günün detaylı randevu listesi.
     *
     * @return array<string, mixed>
     */
    public function dailyDetail(Employee $employee, string $date): array
    {
        $timezone = config('littclinic.timezone', 'Europe/Istanbul');
        $day = CarbonImmutable::parse($date, $timezone);

        $appointments = $this->appointments($employee, $day->startOfDay(), $day->endOfDay())
            ->sortBy('start_at')
            ->map(fn (Appointment $a) => $this->appointmentPayload($a))
            ->values();

        return [
            'date' => $date,
            'appointments' => $appointments,
        ];
    }

    /**
     * CSV dışa aktarım satırları (ekrandaki filtrelerle aynı sonuçlar).
     *
     * @return array<int, array<int, string>>
     */
    public function exportRows(Employee $employee, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $appointments = $this->appointments($employee, $from, $to);

        $rows = [[
            'Personel', 'Tarih', 'Toplam Randevu', 'Tamamlanan', 'İptal', 'Gelmeyen',
            'Farklı Hasta', 'Toplam Süre (dk)', 'Hizmetler',
        ]];

        foreach ($this->dailyRows($appointments) as $day) {
            $rows[] = [
                $employee->display_name,
                $day['date'],
                (string) $day['total'],
                (string) $day['completed'],
                (string) $day['cancelled'],
                (string) $day['no_show'],
                (string) $day['distinct_patients'],
                (string) $day['completed_minutes'],
                $day['service_names'],
            ];
        }

        return $rows;
    }

    /**
     * Klinik genel toplamı: aynı randevu birden fazla personelde olsa da bir kez sayılır.
     *
     * @return array<string, int>
     */
    public function clinicTotals(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $appointments = Appointment::query()
            ->whereBetween('start_at', [$from->utc(), $to->utc()])
            ->get();

        return [
            'total_appointments' => $appointments->unique('id')->count(),
            'completed' => $appointments->where('status', AppointmentStatus::Completed)->unique('id')->count(),
            'distinct_patients' => $appointments->where('status', AppointmentStatus::Completed)->pluck('patient_id')->unique()->count(),
        ];
    }

    /**
     * @return Collection<int, Appointment>
     */
    private function appointments(Employee $employee, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return Appointment::query()
            ->whereHas('employees', fn ($query) => $query->where('employees.id', $employee->id))
            ->whereBetween('start_at', [$from->utc(), $to->utc()])
            ->with(['patient:id,first_name,last_name', 'services:id,name,duration_minutes', 'employees.user:id,name'])
            ->orderBy('start_at')
            ->get();
    }

    /**
     * @param  Collection<int, Appointment>  $appointments
     * @return array<int, array<string, mixed>>
     */
    private function dailyRows(Collection $appointments): array
    {
        return $appointments
            ->groupBy(fn (Appointment $a) => $this->dayKey($a))
            ->map(function (Collection $group, string $date): array {
                $completed = $group->filter(fn (Appointment $a) => $a->status === AppointmentStatus::Completed);

                return [
                    'date' => $date,
                    'total' => $group->count(),
                    'completed' => $completed->count(),
                    'cancelled' => $group->filter(fn (Appointment $a) => $a->status === AppointmentStatus::Cancelled)->count(),
                    'no_show' => $group->filter(fn (Appointment $a) => $a->status === AppointmentStatus::NoShow)->count(),
                    'distinct_patients' => $completed->pluck('patient_id')->unique()->count(),
                    'completed_minutes' => (int) $completed->sum(fn (Appointment $a) => $a->start_at->diffInMinutes($a->end_at)),
                    'service_names' => $group->flatMap(fn (Appointment $a) => $a->services->pluck('name'))->unique()->implode(', '),
                ];
            })
            ->sortKeysDesc()
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, Appointment>  $appointments
     * @return array<int, array<string, mixed>>
     */
    private function serviceDistribution(Collection $appointments): array
    {
        $completed = $appointments->filter(fn (Appointment $a) => $a->status === AppointmentStatus::Completed);
        $rows = [];

        foreach ($completed as $appointment) {
            $services = $appointment->services;

            if ($services->isEmpty()) {
                continue;
            }

            // Çok hizmetli randevuda süre hizmet sayısına bölünür (mükerrer sayım yok).
            $share = $appointment->start_at->diffInMinutes($appointment->end_at) / $services->count();

            foreach ($services as $service) {
                $rows[$service->id] ??= [
                    'service_id' => $service->id,
                    'name' => $service->name,
                    'completed_sessions' => 0,
                    'total_minutes' => 0,
                    'center_count' => 0,
                    'home_count' => 0,
                ];

                $rows[$service->id]['completed_sessions']++;
                $rows[$service->id]['total_minutes'] += (int) round($share);
                $appointment->location_type->value === 'home'
                    ? $rows[$service->id]['home_count']++
                    : $rows[$service->id]['center_count']++;
            }
        }

        return array_values($rows);
    }

    /**
     * @param  Collection<int, Appointment>  $appointments
     * @return array<int, array{week: string, count: int}>
     */
    private function weeklyTotals(Collection $appointments): array
    {
        return $appointments
            ->filter(fn (Appointment $a) => $a->status === AppointmentStatus::Completed)
            ->groupBy(fn (Appointment $a) => $a->start_at->setTimezone(config('littclinic.timezone'))->format('o-\WW'))
            ->map(fn (Collection $group, string $week) => ['week' => $week, 'count' => $group->count()])
            ->sortKeys()
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, Appointment>  $appointments
     * @return array<int, array{month: string, count: int}>
     */
    private function monthlyTotals(Collection $appointments): array
    {
        return $appointments
            ->filter(fn (Appointment $a) => $a->status === AppointmentStatus::Completed)
            ->groupBy(fn (Appointment $a) => $a->start_at->setTimezone(config('littclinic.timezone'))->format('Y-m'))
            ->map(fn (Collection $group, string $month) => ['month' => $month, 'count' => $group->count()])
            ->sortKeys()
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function appointmentPayload(Appointment $appointment): array
    {
        $timezone = config('littclinic.timezone', 'Europe/Istanbul');

        return [
            'id' => $appointment->id,
            'start_at' => $appointment->start_at?->toIso8601String(),
            'time' => $appointment->start_at?->setTimezone($timezone)->format('H:i'),
            'end_time' => $appointment->end_at?->setTimezone($timezone)->format('H:i'),
            'duration_minutes' => $appointment->start_at->diffInMinutes($appointment->end_at),
            'status' => ['value' => $appointment->status->value, 'label' => $appointment->status->label()],
            'patient' => [
                'id' => $appointment->patient_id,
                'full_name' => $appointment->patient?->full_name,
            ],
            'services' => $appointment->services->map(fn ($service) => ['id' => $service->id, 'name' => $service->name])->values(),
            'location' => $appointment->location_type->value,
            'other_employees' => $appointment->employees->map(fn ($employee) => $employee->display_name)->values(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function profilePayload(Employee $employee, ?User $viewer = null): array
    {
        $account = $employee->user;

        $payload = [
            'id' => $employee->id,
            'name' => $employee->display_name,
            'email' => $account?->email,
            'phone' => $account?->phone,
            'has_account' => $account !== null,
            'account_active' => (bool) $account?->is_active,
            'can_change_password' => $account !== null
                && $viewer !== null
                && $viewer->hasPermission('users.update')
                && (! $account->hasRole('super_admin') || $viewer->hasRole('super_admin')),
            'avatar_url' => $employee->user?->avatar_path
                ? SiteSetting::localizeMediaUrl(Storage::disk('public')->url($employee->user->avatar_path))
                : null,
            'display_color' => $employee->user?->display_color,
            'job_title' => $employee->job_title,
            'specialty' => $employee->specialty,
            'default_duration_minutes' => $employee->default_duration_minutes,
            'department' => $employee->department?->name,
            'hire_date' => $employee->hire_date?->toDateString(),
            'employment_status' => $employee->employment_status,
            'is_active' => $employee->is_active,
            'work_days' => $employee->work_days,
            'work_start' => $employee->work_start,
            'work_end' => $employee->work_end,
        ];

        // Saatlik ücret yalnızca süper admin tarafından görülür.
        if ($viewer?->hasRole('super_admin')) {
            $payload['hourly_rate'] = $employee->hourly_rate;
        }

        return $payload;
    }

    private function dayKey(Appointment $appointment): string
    {
        return $appointment->start_at->setTimezone(config('littclinic.timezone', 'Europe/Istanbul'))->toDateString();
    }
}
