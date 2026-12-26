<?php

namespace App\Modules\Reports\Http\Controllers;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Audit\Services\AuditEventPresenter;
use App\Modules\Audit\Services\AuditService;
use App\Modules\Cms\Models\SiteSetting;
use App\Modules\Reports\Services\StaffWorkloadService;
use App\Modules\Users\Models\Employee;
use App\Modules\Users\Models\Role;
use App\Modules\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Personel profili ve iş yükü raporları. Yetki: reports.staff.view (kendi)
 * / reports.staff.view_all (tümü) / reports.staff.export (dışa aktarım).
 */
class StaffReportController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly StaffWorkloadService $reports,
        private readonly AuditService $audit,
        private readonly AuditEventPresenter $auditPresenter,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('reports.staff.view');

        $user = $request->user();
        $canViewAll = $user->hasPermission('reports.staff.view_all');
        $canManage = $user->hasPermission('users.update');
        $canCreate = $user->hasPermission('users.create');
        $isSuperAdmin = $user->hasRole('super_admin');
        $userColumns = ['id', 'name', 'email', 'display_color', 'avatar_path', 'is_active'];
        $userLoader = fn ($query) => $query->select($userColumns)->with('roles:id,slug,name');

        if ($canViewAll) {
            $employees = Employee::query()
                ->with(['user' => $userLoader])
                ->where('is_active', true)
                ->orderBy('id')
                ->get();
        } else {
            $own = $user->employee;
            $employees = collect($own ? [$own->load(['user' => $userLoader])] : []);
        }

        $payload = [
            'data' => $employees->map(function (Employee $employee) use ($canViewAll, $isSuperAdmin): array {
                $item = [
                    'id' => $employee->id,
                    'name' => $employee->display_name,
                    'job_title' => $employee->job_title,
                    'employee_no' => $employee->employee_no,
                    'color' => $employee->user?->display_color,
                    'avatar_url' => $employee->user?->avatar_path
                        ? SiteSetting::localizeMediaUrl(Storage::disk('public')->url($employee->user->avatar_path))
                        : null,
                    'has_account' => $employee->user_id !== null,
                ];

                // Saatlik ücret yalnızca süper admin yanıtına eklenir (D-069).
                if ($isSuperAdmin) {
                    $item['hourly_rate'] = $employee->hourly_rate;
                }

                // Bağlı panel hesabı bilgisi yalnızca tüm personeli gören yöneticilere döner.
                if ($canViewAll) {
                    $item['account'] = $employee->user ? [
                        'id' => $employee->user->id,
                        'name' => $employee->user->name,
                        'email' => $employee->user->email,
                        'is_active' => $employee->user->is_active,
                        'roles' => $employee->user->roles->pluck('name')->values()->all(),
                    ] : null;
                }

                return $item;
            })->values(),
            'can_view_all' => $canViewAll,
            'can_manage' => $canManage,
            'can_create' => $canCreate,
            'can_view_wage' => $canViewAll && $isSuperAdmin,
        ];

        // Yeni personel kaydına bağlanabilecek (personel kaydı olmayan, aktif) kullanıcılar.
        if ($canViewAll) {
            $payload['available_users'] = User::query()
                ->where('is_active', true)
                ->whereDoesntHave('employee')
                ->orderBy('name')
                ->get(['id', 'name', 'email'])
                ->map(fn (User $candidate) => [
                    'user_id' => $candidate->id,
                    'name' => $candidate->name,
                    'email' => $candidate->email,
                ])
                ->all();
        }

        // Yeni panel hesabına atanabilecek roller (super_admin yalnızca süper admin için).
        if ($canCreate) {
            $roles = Role::query()->orderBy('name')->get(['id', 'slug', 'name']);

            if (! $isSuperAdmin) {
                $roles = $roles->reject(fn (Role $role) => $role->slug === 'super_admin')->values();
            }

            $payload['available_roles'] = $roles
                ->map(fn (Role $role) => ['slug' => $role->slug, 'name' => $role->name])
                ->all();
        }

        return response()->json($payload);
    }

    public function show(Request $request, Employee $employee): JsonResponse
    {
        $this->authorize('reports.staff.view');
        abort_unless($this->reports->canAccess($request->user(), $employee), 403);

        [$from, $to] = $this->range($request);

        return response()->json([
            'data' => $this->reports->profile($employee, $from, $to, $request->user()),
            'clinic' => $this->reports->clinicTotals($from, $to),
        ]);
    }

    public function history(Request $request, Employee $employee): JsonResponse
    {
        $this->authorize('reports.staff.view');
        abort_unless($this->reports->canAccess($request->user(), $employee), 403);

        $events = AuditLog::query()
            ->where('actor_type', User::class)
            ->where('actor_id', $employee->user_id)
            ->orderByDesc('created_at')
            ->limit(100)
            ->get()
            ->map(fn (AuditLog $log) => [
                'id' => 'audit-'.$log->id,
                'action' => $log->action,
                'action_label' => $this->auditPresenter->actionLabel($log->action),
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

    public function daily(Request $request, Employee $employee, string $date): JsonResponse
    {
        $this->authorize('reports.staff.view');
        abort_unless($this->reports->canAccess($request->user(), $employee), 403);

        abort_unless(preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1, 422, 'Geçersiz tarih.');

        return response()->json(['data' => $this->reports->dailyDetail($employee, $date)]);
    }

    public function export(Request $request, Employee $employee): StreamedResponse
    {
        $this->authorize('reports.staff.export');
        abort_unless($this->reports->canAccess($request->user(), $employee), 403);

        [$from, $to] = $this->range($request);
        $rows = $this->reports->exportRows($employee, $from, $to);

        $this->audit->record('reports.staff.export', $employee, [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
        ], actor: $request->user());

        $filename = sprintf('personel-%d-%s_%s.csv', $employee->id, $from->toDateString(), $to->toDateString());

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // Excel UTF-8
            foreach ($rows as $row) {
                fputcsv($out, $row, ';');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function updateProfile(Request $request, Employee $employee): JsonResponse
    {
        $this->authorize('users.update');

        // Saatlik ücret yalnızca süper admin tarafından görülür ve düzenlenir.
        if (array_key_exists('hourly_rate', $request->all()) && ! $request->user()->hasRole('super_admin')) {
            abort(403, 'Saatlik ücret yalnızca süper admin tarafından düzenlenebilir.');
        }

        $targetUser = $employee->user;

        // Şifre değiştirme yetkisi: personel kaydına bağlı kullanıcı olmalı;
        // süper admin hesabının şifresini yalnızca süper admin değiştirebilir.
        if (filled($request->input('password'))) {
            if ($targetUser === null) {
                throw ValidationException::withMessages([
                    'password' => ['Bu personel kaydına bağlı panel kullanıcısı yok. Önce Kullanıcılar sayfasından bir kullanıcı bağlayın.'],
                ]);
            }

            if ($targetUser->hasRole('super_admin') && ! $request->user()->hasRole('super_admin')) {
                abort(403, 'Süper admin hesabının şifresi yalnızca süper admin tarafından değiştirilebilir.');
            }
        }

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'email' => ['sometimes', 'email', 'max:160', Rule::unique('users', 'email')->ignore($employee->user_id)],
            'phone' => ['nullable', 'string', 'max:40'],
            'job_title' => ['nullable', 'string', 'max:120'],
            'specialty' => ['nullable', 'string', 'max:120'],
            'default_duration_minutes' => ['nullable', 'integer', 'min:5', 'max:480'],
            'hire_date' => ['nullable', 'date'],
            'employment_status' => ['nullable', Rule::in([Employee::STATUS_ACTIVE, Employee::STATUS_INACTIVE, Employee::STATUS_ON_LEAVE])],
            'work_days' => ['nullable', 'array'],
            'work_days.*' => ['integer', 'between:1,7'],
            'work_start' => ['nullable', 'date_format:H:i'],
            'work_end' => ['nullable', 'date_format:H:i'],
            'is_active' => ['sometimes', 'boolean'],
            'hourly_rate' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            // Boş bırakılırsa mevcut şifre korunur; doldurulursa onay alanı zorunludur.
            'password' => ['sometimes', 'nullable', 'string', 'min:8', 'max:72', 'confirmed'],
        ], [
            'password.string' => 'Şifre metin olmalıdır.',
            'password.min' => 'Şifre en az 8 karakter olmalıdır.',
            'password.max' => 'Şifre en fazla 72 karakter olabilir.',
            'password.confirmed' => 'Şifre ve şifre tekrarı eşleşmiyor.',
        ]);

        $passwordChanged = false;
        $actor = $request->user();

        DB::transaction(function () use ($employee, $data, $actor, &$passwordChanged): void {
            $targetUser = $employee->user;

            if ($targetUser !== null) {
                $targetUser->forceFill(array_filter([
                    'name' => $data['name'] ?? null,
                    'email' => $data['email'] ?? null,
                    'phone' => array_key_exists('phone', $data) ? $data['phone'] : null,
                ], fn ($value) => $value !== null))->save();

                $newPassword = $data['password'] ?? null;

                if (is_string($newPassword) && $newPassword !== '') {
                    $targetUser->forceFill(['password' => $newPassword])->save();
                    $passwordChanged = true;

                    // Şifre değişince eski oturumlar kapanır; kişi kendi şifresini
                    // değiştiriyorsa mevcut oturumu açık kalır.
                    $currentToken = $actor?->currentAccessToken();
                    $currentTokenId = $currentToken instanceof PersonalAccessToken ? $currentToken->getKey() : null;

                    $targetUser->tokens()
                        ->when(
                            (int) $targetUser->id === (int) $actor?->id && $currentTokenId !== null,
                            fn ($query) => $query->where('id', '!=', $currentTokenId),
                        )
                        ->delete();
                }
            }

            $employee->forceFill(array_filter([
                'job_title' => $data['job_title'] ?? null,
                'specialty' => $data['specialty'] ?? null,
                'hire_date' => $data['hire_date'] ?? null,
                'employment_status' => $data['employment_status'] ?? null,
                'work_days' => $data['work_days'] ?? null,
                'work_start' => $data['work_start'] ?? null,
                'work_end' => $data['work_end'] ?? null,
            ], fn ($value) => $value !== null) + (isset($data['is_active']) ? ['is_active' => (bool) $data['is_active']] : []))->save();

            if (array_key_exists('default_duration_minutes', $data)) {
                $employee->forceFill(['default_duration_minutes' => $data['default_duration_minutes']])->save();
            }

            if (array_key_exists('hourly_rate', $data)) {
                $employee->forceFill(['hourly_rate' => $data['hourly_rate']])->save();
            }
        });

        $this->audit->record('reports.staff.profile_update', $employee, [
            'fields' => array_keys($data),
            'password_changed' => $passwordChanged,
        ], actor: $request->user());

        $employee->load('user');

        return response()->json(['data' => [
            'id' => $employee->id,
            'name' => $employee->display_name,
            'password_changed' => $passwordChanged,
        ]]);
    }

    public function destroy(Request $request, Employee $employee): JsonResponse
    {
        $this->authorize('users.update');

        $employee->loadMissing('user');

        // Süper admin hesabına bağlı personel kaydını yalnızca süper admin silebilir.
        if ($employee->user?->hasRole('super_admin') && ! $request->user()->hasRole('super_admin')) {
            abort(403, 'Süper admin hesabına bağlı personel kaydı yalnızca süper admin tarafından silinebilir.');
        }

        if ((int) $employee->user_id === (int) $request->user()->id) {
            throw ValidationException::withMessages([
                'employee' => ['Kendi personel kaydınızı silemezsiniz.'],
            ]);
        }

        $metadata = [
            'employee_id' => $employee->id,
            'employee_no' => $employee->employee_no,
            'name' => $employee->display_name,
            'user_id' => $employee->user_id,
        ];

        // Soft delete: geçmiş randevu/puantaj bağlantıları korunur, personel listeden kalkar.
        $employee->delete();

        $this->audit->record('reports.staff.delete', $employee, $metadata, actor: $request->user());

        return response()->json(['message' => 'Personel kaydı silindi.']);
    }

    public function uploadPhoto(Request $request, Employee $employee): JsonResponse
    {
        $this->authorize('users.update');

        $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        // Personel fotoğrafı hassas sağlık verisi değildir → public disk.
        $previous = $employee->user?->avatar_path;
        $path = $request->file('photo')->store('staff', 'public');

        $employee->user?->forceFill(['avatar_path' => $path])->save();

        if ($previous && $previous !== $path) {
            Storage::disk('public')->delete($previous);
        }

        $this->audit->record('reports.staff.photo_update', $employee, actor: $request->user());

        return response()->json(['data' => [
            'avatar_url' => SiteSetting::localizeMediaUrl(Storage::disk('public')->url($path)),
        ]]);
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function range(Request $request): array
    {
        $timezone = config('littclinic.timezone', 'Europe/Istanbul');

        $from = $request->query('date_from')
            ? CarbonImmutable::parse((string) $request->query('date_from'), $timezone)->startOfDay()
            : CarbonImmutable::now($timezone)->subDays(29)->startOfDay();

        $to = $request->query('date_to')
            ? CarbonImmutable::parse((string) $request->query('date_to'), $timezone)->endOfDay()
            : CarbonImmutable::now($timezone)->endOfDay();

        abort_if($from->gt($to), 422, 'Başlangıç tarihi bitişten sonra olamaz.');

        // En fazla 366 gün (büyük sorgu koruması)
        abort_if($from->diffInDays($to) > 366, 422, 'Tarih aralığı en fazla 366 gün olabilir.');

        return [$from, $to];
    }
}
