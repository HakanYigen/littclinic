<?php

namespace App\Modules\Appointments\Http\Controllers;

use App\Modules\Appointments\Models\SchedulingConflict;
use App\Shared\Models\Setting;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;

class SchedulingController extends Controller
{
    use AuthorizesRequests;

    /**
     * Açık (çözülmemiş) çakışma kayıtları — takvimde belirgin gösterim için.
     */
    public function conflicts(Request $request): JsonResponse
    {
        $this->authorize('appointments.view');

        $conflicts = SchedulingConflict::query()
            ->with(['existingAppointment.patient:id,first_name,last_name'])
            ->where('resolved', false)
            ->orderByDesc('starts_at')
            ->limit(100)
            ->get();

        return response()->json([
            'data' => $conflicts->map(fn (SchedulingConflict $conflict) => [
                'id' => $conflict->id,
                'resource_type' => $conflict->resource_type->value,
                'resource_label' => $conflict->resource_type->label(),
                'resource_id' => $conflict->resource_id,
                'existing_appointment' => $conflict->existingAppointment ? [
                    'id' => $conflict->existingAppointment->id,
                    'patient_name' => $conflict->existingAppointment->patient?->full_name,
                    'starts_at' => $conflict->existingAppointment->start_at?->toIso8601String(),
                    'ends_at' => $conflict->existingAppointment->end_at?->toIso8601String(),
                ] : null,
                'proposed_appointment_id' => $conflict->proposed_appointment_id,
                'starts_at' => $conflict->starts_at?->toIso8601String(),
                'ends_at' => $conflict->ends_at?->toIso8601String(),
            ]),
        ]);
    }

    /**
     * Çakışma kaydını "çözüldü" olarak kapatır (kayıt silinmez, iz kalır).
     */
    public function resolveConflict(Request $request, SchedulingConflict $conflict): JsonResponse
    {
        $this->authorize('appointments.update');

        if (! $conflict->resolved) {
            $conflict->forceFill(['resolved' => true])->save();
        }

        return response()->json([
            'data' => [
                'id' => $conflict->id,
                'resolved' => $conflict->resolved,
            ],
        ]);
    }

    /**
     * Çizelgeleme ayarları (yönetim paneli).
     */
    public function settings(Request $request): JsonResponse
    {
        $this->authorize('settings.manage');

        return response()->json([
            'data' => [
                'business_hours' => [
                    'start' => Setting::get('scheduling.business_hours.start', '08:00'),
                    'end' => Setting::get('scheduling.business_hours.end', '18:00'),
                ],
                'slot_step_minutes' => (int) Setting::get('scheduling.slot_step_minutes', 15),
                'default_travel_minutes' => (int) Setting::get('transport.default_travel_minutes', 30),
                'buffer_minutes' => (int) Setting::get('transport.buffer_minutes', 10),
                'cancel_reason_required' => (bool) Setting::get('appointments.cancel_reason_required', false),
                'reminder_hours_before' => implode(',', $this->reminderHours()),
            ],
        ]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $this->authorize('settings.manage');

        $validated = $request->validate([
            'business_hours.start' => ['nullable', 'date_format:H:i'],
            'business_hours.end' => ['nullable', 'date_format:H:i'],
            'slot_step_minutes' => ['nullable', 'integer', 'min:5', 'max:120'],
            'default_travel_minutes' => ['nullable', 'integer', 'min:1', 'max:600'],
            'buffer_minutes' => ['nullable', 'integer', 'min:0', 'max:120'],
            'cancel_reason_required' => ['nullable', 'boolean'],
            'reminder_hours_before' => ['nullable'],
        ]);

        $keys = [
            'business_hours.start' => 'scheduling.business_hours.start',
            'business_hours.end' => 'scheduling.business_hours.end',
            'slot_step_minutes' => 'scheduling.slot_step_minutes',
            'default_travel_minutes' => 'transport.default_travel_minutes',
            'buffer_minutes' => 'transport.buffer_minutes',
            'cancel_reason_required' => 'appointments.cancel_reason_required',
            'reminder_hours_before' => 'notifications.reminder_hours_before',
        ];

        if ($request->exists('reminder_hours_before')) {
            $hours = $this->parseReminderHours($request->input('reminder_hours_before'));

            if ($hours === []) {
                throw ValidationException::withMessages([
                    'reminder_hours_before' => ['En az bir geçerli hatırlatma süresi girin (1–168 saat). Örn. 24,2'],
                ]);
            }

            $validated['reminder_hours_before'] = implode(',', $hours);
            Setting::set('notifications.reminder_hours_before', $validated['reminder_hours_before']);

            unset($keys['reminder_hours_before']);
        }

        foreach ($keys as $inputKey => $settingKey) {
            if ($request->exists($inputKey)) {
                Setting::set($settingKey, data_get($validated, $inputKey));
            }
        }

        return response()->json(['data' => $validated]);
    }

    /**
     * @return array<int, int>
     */
    private function reminderHours(): array
    {
        $hours = $this->parseReminderHours(Setting::get('notifications.reminder_hours_before'));

        return $hours !== [] ? $hours : [24, 2];
    }

    /**
     * "24,2" | 24 | [24, 2] → [24, 2] (1–168 arası, tekil, büyükten küçüğe).
     *
     * @return array<int, int>
     */
    private function parseReminderHours(mixed $raw): array
    {
        if ($raw === null || $raw === '') {
            return [];
        }

        $values = is_array($raw) ? $raw : explode(',', (string) $raw);
        $hours = [];

        foreach ($values as $value) {
            $hour = is_numeric(trim((string) $value)) ? (int) $value : 0;

            if ($hour >= 1 && $hour <= 168) {
                $hours[] = $hour;
            }
        }

        $hours = array_values(array_unique($hours));
        rsort($hours, SORT_NUMERIC);

        return $hours;
    }
}
