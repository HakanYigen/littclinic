<?php

namespace App\Modules\Users\Http\Controllers;

use App\Modules\Audit\Services\AuditService;
use App\Modules\Users\Http\Resources\UserResource;
use App\Modules\Users\Models\Employee;
use App\Modules\Users\Models\Role;
use App\Modules\Users\Models\User;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    use AuthorizesRequests;

    public function index(): JsonResponse
    {
        $this->authorize('users.view');

        $users = User::query()
            ->with(['roles:id,slug', 'employee:id,user_id,employee_no,job_title,is_active'])
            ->orderBy('name')
            ->paginate(20);

        return UserResource::collection($users)
            ->additional([
                'meta' => [
                    'current_page' => $users->currentPage(),
                    'last_page' => $users->lastPage(),
                    'total' => $users->total(),
                ],
            ])
            ->response();
    }

    /**
     * Kullanıcıyı aktif/pasif yapar. Pasif kullanıcı giriş yapamaz ve mevcut
     * token'ları iptal edilir; admin yeniden aktifleştirince giriş yapabilir.
     */
    public function updateStatus(Request $request, User $user, AuditService $audit): JsonResponse
    {
        $this->authorize('users.deactivate');

        $data = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        if ($user->hasRole('super_admin') && ! $request->user()->hasRole('super_admin')) {
            abort(403, 'Süper admin hesabı yalnızca süper admin tarafından değiştirilebilir.');
        }

        $isActive = (bool) $data['is_active'];

        if ($user->id === $request->user()->id && ! $isActive) {
            throw ValidationException::withMessages([
                'is_active' => ['Kendi hesabınızı pasife alamazsınız.'],
            ]);
        }

        $user->forceFill(['is_active' => $isActive])->save();

        if (! $isActive) {
            $user->tokens()->delete();
        }

        $audit->record($isActive ? 'users.activate' : 'users.deactivate', $user, actor: $request->user());

        return response()->json([
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'is_active' => $user->is_active,
            ],
        ]);
    }

    /**
     * Panelde atanabilir sistem rollerini listeler.
     */
    public function roles(): JsonResponse
    {
        $this->authorize('users.roles.manage');

        return response()->json([
            'data' => Role::query()->orderBy('name')->get(['id', 'slug', 'name', 'description']),
        ]);
    }

    /**
     * Kullanıcının rollerini yalnızca yönetici rolleri değiştirebilir.
     */
    public function updateRoles(Request $request, User $user, AuditService $audit): JsonResponse
    {
        $this->authorize('users.roles.manage');

        $data = $request->validate([
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', 'exists:roles,slug'],
        ]);

        if ((! $request->user()->hasRole('super_admin')) && (
            $user->hasRole('super_admin') || in_array('super_admin', $data['roles'], true)
        )) {
            abort(403, 'Süper admin rolü yalnızca süper admin tarafından atanabilir veya kaldırılabilir.');
        }

        if ($user->id === $request->user()->id && ! in_array('super_admin', $data['roles'], true) && ! in_array('business_admin', $data['roles'], true)) {
            throw ValidationException::withMessages([
                'roles' => ['Kendi yönetici rolünüzü kaldıramazsınız.'],
            ]);
        }

        $user->roles()->sync(Role::query()->whereIn('slug', $data['roles'])->pluck('id'));
        $user->load('roles:id,slug');

        $audit->record('users.roles.update', $user, actor: $request->user(), metadata: ['roles' => $data['roles']]);

        return response()->json(['data' => UserResource::make($user)]);
    }

    /**
     * Panel kullanıcısını bir personel kaydına bağlar (veya bağlantıyı kaldırır).
     * Puantaj giriş/çıkışı kullanıcının bağlı olduğu personel kaydı üzerinden yürür.
     */
    public function updateEmployee(Request $request, User $user, AuditService $audit): JsonResponse
    {
        $this->authorize('users.update');

        $data = $request->validate([
            'employee_id' => ['nullable', 'integer', 'exists:employees,id'],
        ]);

        $employeeId = $data['employee_id'] ?? null;
        $previousEmployeeId = $user->employee?->id;

        DB::transaction(function () use ($user, $employeeId): void {
            $target = null;

            if ($employeeId !== null) {
                $target = Employee::query()->lockForUpdate()->findOrFail($employeeId);

                if ($target->user_id !== null && (int) $target->user_id !== (int) $user->id) {
                    throw ValidationException::withMessages([
                        'employee_id' => ['Bu personel kaydı başka bir kullanıcıya bağlı. Önce o kullanıcının personel bağlantısını kaldırın.'],
                    ]);
                }
            }

            // Bir kullanıcı yalnızca tek personel kaydına bağlı olabilir.
            Employee::query()
                ->where('user_id', $user->id)
                ->when($target !== null, fn ($query) => $query->whereKeyNot($target->id))
                ->update(['user_id' => null]);

            if ($target !== null) {
                $target->forceFill(['user_id' => $user->id])->save();
            }
        });

        $user->refresh();
        $user->load(['roles:id,slug', 'employee:id,user_id,employee_no,job_title,is_active']);

        $employeeId !== null
            ? $audit->record('users.employee.link', $user, actor: $request->user(), metadata: ['employee_id' => $employeeId])
            : $audit->record('users.employee.unlink', $user, actor: $request->user(), metadata: ['previous_employee_id' => $previousEmployeeId]);

        return response()->json(['data' => UserResource::make($user)]);
    }
}
