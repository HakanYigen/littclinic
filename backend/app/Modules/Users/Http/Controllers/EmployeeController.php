<?php

namespace App\Modules\Users\Http\Controllers;

use App\Modules\Audit\Services\AuditService;
use App\Modules\Users\Models\Employee;
use App\Modules\Users\Models\Role;
use App\Modules\Users\Models\User;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EmployeeController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): JsonResponse
    {
        $this->authorize('appointments.view');

        $query = Employee::query()
            ->with('user:id,name,email,display_color')
            ->where('is_active', true)
            ->where('employment_status', '!=', Employee::STATUS_INACTIVE)
            ->orderBy('id');

        // Randevu personel seçimi için: bağlı panel kullanıcısı olmayan (adsız)
        // kayıtlar seçilemez. Varsayılan listede Kullanıcılar → personel bağlama
        // ekranı için korunurlar.
        if ($request->boolean('assignable')) {
            $query->whereNotNull('user_id');
        }

        if ($request->query('q')) {
            $query->whereHas('user', fn ($q) => $q->where('name', 'like', '%'.$request->string('q').'%'));
        }

        return response()->json([
            'data' => $query->get()->map(fn (Employee $employee) => [
                'id' => $employee->id,
                'name' => $employee->display_name,
                'color' => $employee->user?->display_color,
                'user_id' => $employee->user_id,
                'linked_user' => $employee->user ? [
                    'id' => $employee->user->id,
                    'name' => $employee->user->name,
                    'email' => $employee->user->email,
                ] : null,
                'job_title' => $employee->job_title,
                'specialty' => $employee->specialty,
                'default_duration_minutes' => $employee->default_duration_minutes,
                'is_active' => $employee->is_active,
                'work_days' => $employee->work_days,
                'work_start' => $employee->work_start,
                'work_end' => $employee->work_end,
            ]),
        ]);
    }

    /**
     * Personel kaydı + panel hesabı birlikte oluşturulur:
     * - `account_mode=new`: yeni kullanıcı hesabı (e-posta, şifre, roller) açılır,
     * - `account_mode=existing`: personel kaydı olmayan mevcut kullanıcı bağlanır.
     * Saatlik ücret yalnızca süper admin tarafından belirlenebilir.
     */
    public function store(Request $request, AuditService $audit): JsonResponse
    {
        $this->authorize('users.create');

        $actor = $request->user();

        if (array_key_exists('hourly_rate', $request->all()) && ! $actor->hasRole('super_admin')) {
            abort(403, 'Saatlik ücret yalnızca süper admin tarafından belirlenebilir.');
        }

        $data = $request->validate([
            'name' => ['required_if:account_mode,new', 'nullable', 'string', 'max:120'],
            'job_title' => ['nullable', 'string', 'max:120'],
            'specialty' => ['nullable', 'string', 'max:120'],
            'default_duration_minutes' => ['nullable', 'integer', 'min:5', 'max:480'],
            'employee_no' => ['nullable', 'string', 'max:40', 'unique:employees,employee_no'],
            'hire_date' => ['nullable', 'date'],
            'hourly_rate' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'account_mode' => ['required', Rule::in(['new', 'existing'])],
            'email' => ['required_if:account_mode,new', 'nullable', 'email', 'max:160', 'unique:users,email'],
            'password' => ['required_if:account_mode,new', 'nullable', 'string', 'min:8', 'max:72', 'confirmed'],
            'roles' => ['required_if:account_mode,new', 'nullable', 'array'],
            'roles.*' => ['string', 'exists:roles,slug'],
            'user_id' => ['required_if:account_mode,existing', 'nullable', 'integer', 'exists:users,id'],
        ]);

        $roles = collect();

        if ($data['account_mode'] === 'new') {
            $roleSlugs = array_values(array_unique($data['roles'] ?? []));

            if ($roleSlugs === []) {
                throw ValidationException::withMessages([
                    'roles' => ['En az bir rol seçmelisiniz.'],
                ]);
            }

            $roles = Role::query()->whereIn('slug', $roleSlugs)->get();

            if ($roles->contains('slug', 'super_admin') && ! $actor->hasRole('super_admin')) {
                abort(403, 'Süper admin rolü yalnızca süper admin tarafından atanabilir.');
            }
        }

        $linkedUser = null;

        if ($data['account_mode'] === 'existing') {
            $linkedUser = User::query()->findOrFail($data['user_id']);

            if ($linkedUser->employee()->exists()) {
                throw ValidationException::withMessages([
                    'user_id' => ['Bu kullanıcı zaten bir personel kaydına bağlı.'],
                ]);
            }
        }

        $employee = DB::transaction(function () use ($data, $roles, $linkedUser): Employee {
            if ($data['account_mode'] === 'new') {
                $user = User::query()->create([
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'password' => $data['password'],
                    'is_active' => true,
                    'display_color' => null,
                ]);

                $user->roles()->sync($roles->pluck('id')->all());
            } else {
                $user = $linkedUser;
            }

            $employee = Employee::query()->create([
                'user_id' => $user->id,
                'employee_no' => $data['employee_no'] ?? 'EMP-'.uniqid(),
                'job_title' => $data['job_title'] ?? null,
                'specialty' => $data['specialty'] ?? null,
                'default_duration_minutes' => $data['default_duration_minutes'] ?? null,
                'hourly_rate' => $data['hourly_rate'] ?? null,
                'hire_date' => $data['hire_date'] ?? null,
                'employment_status' => Employee::STATUS_ACTIVE,
                'is_active' => true,
            ]);

            return $employee->load('user');
        });

        $audit->record('reports.staff.create', $employee, [
            'employee_id' => $employee->id,
            'employee_no' => $employee->employee_no,
            'user_id' => $employee->user_id,
            'account_mode' => $data['account_mode'],
            'roles' => $roles->pluck('slug')->all(),
            'hourly_rate_set' => ($data['hourly_rate'] ?? null) !== null,
        ], actor: $actor);

        $message = $data['account_mode'] === 'new'
            ? 'Personel ve panel hesabı oluşturuldu.'
            : 'Personel, mevcut kullanıcıya bağlandı.';

        return response()->json([
            'data' => [
                'id' => $employee->id,
                'name' => $employee->display_name,
                'employee_no' => $employee->employee_no,
                'user' => [
                    'id' => $employee->user->id,
                    'name' => $employee->user->name,
                    'email' => $employee->user->email,
                ],
            ],
            'message' => $message,
        ], 201);
    }

    public function update(Request $request, Employee $employee): JsonResponse
    {
        $this->authorize('users.update');

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'job_title' => ['nullable', 'string', 'max:120'],
            'specialty' => ['nullable', 'string', 'max:120'],
            'default_duration_minutes' => ['nullable', 'integer', 'min:5', 'max:480'],
            'work_days' => ['nullable', 'array'],
            'work_days.*' => ['integer', 'min:1', 'max:7'],
            'work_start' => ['nullable', 'date_format:H:i'],
            'work_end' => ['nullable', 'date_format:H:i'],
        ]);

        if (isset($data['name'])) {
            $employee->user?->forceFill(['name' => $data['name']])->save();
        }

        $employee->forceFill([
            'job_title' => $data['job_title'] ?? $employee->job_title,
            'specialty' => $data['specialty'] ?? $employee->specialty,
            'default_duration_minutes' => array_key_exists('default_duration_minutes', $data)
                ? $data['default_duration_minutes']
                : $employee->default_duration_minutes,
            'work_days' => array_key_exists('work_days', $data) ? $data['work_days'] : $employee->work_days,
            'work_start' => array_key_exists('work_start', $data) ? $data['work_start'] : $employee->work_start,
            'work_end' => array_key_exists('work_end', $data) ? $data['work_end'] : $employee->work_end,
        ])->save();

        return response()->json(['data' => $employee->fresh('user')]);
    }
}
