<?php

namespace App\Modules\Notifications\Http\Controllers;

use App\Modules\Audit\Services\AuditService;
use App\Modules\Notifications\Http\Requests\ReminderStoreRequest;
use App\Modules\Notifications\Models\UserReminder;
use App\Modules\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Kişiye özel panel içi hatırlatıcılar.
 *
 * - Herhangi bir panel kullanıcısı, aktif bir kullanıcı için tarih/saat bazlı
 *   hatırlatıcı oluşturabilir.
 * - Zamanı gelen hatırlatıcılar yalnızca hedef kullanıcının ekranında modal
 *   olarak gösterilir; hedef kullanıcı "Tamam" ile kapatınca dismissed_at yazılır.
 */
class ReminderController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly AuditService $audit) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $now = now();

        $base = UserReminder::query()->with(['target:id,name', 'creator:id,name']);

        $due = (clone $base)
            ->where('user_id', $user->id)
            ->whereNull('dismissed_at')
            ->where('remind_at', '<=', $now)
            ->orderBy('remind_at')
            ->orderBy('id')
            ->limit(50)
            ->get();

        $upcoming = (clone $base)
            ->where('user_id', $user->id)
            ->whereNull('dismissed_at')
            ->where('remind_at', '>', $now)
            ->orderBy('remind_at')
            ->orderBy('id')
            ->limit(50)
            ->get();

        $created = (clone $base)
            ->where('created_by', $user->id)
            ->whereNull('dismissed_at')
            ->orderBy('remind_at')
            ->orderBy('id')
            ->limit(100)
            ->get();

        $users = User::query()
            ->with('employee:id,user_id,job_title')
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (User $item) => [
                'id' => $item->id,
                'name' => $item->name,
                'job_title' => $item->employee?->job_title,
            ])
            ->values();

        return response()->json([
            'data' => [
                'due' => $due->map(fn (UserReminder $reminder) => $this->payload($reminder, true))->all(),
                'upcoming' => $upcoming->map(fn (UserReminder $reminder) => $this->payload($reminder))->all(),
                'created' => $created->map(fn (UserReminder $reminder) => $this->payload($reminder, $reminder->remind_at?->lte($now) ?? false))->all(),
                'users' => $users,
            ],
        ]);
    }

    public function store(ReminderStoreRequest $request): JsonResponse
    {
        $data = $request->validated();
        $timezone = config('littclinic.timezone', 'Europe/Istanbul');

        $reminder = UserReminder::query()->create([
            'user_id' => (int) $data['user_id'],
            'created_by' => $request->user()->id,
            'title' => trim((string) $data['title']),
            'remind_at' => CarbonImmutable::parse((string) $data['remind_at'], $timezone)->utc(),
        ]);

        $this->audit->record('reminder.create', $reminder, [
            'user_id' => $reminder->user_id,
            'remind_at' => $reminder->remind_at?->toIso8601String(),
        ], actor: $request->user());

        return response()->json([
            'data' => $this->payload($reminder->load(['target:id,name', 'creator:id,name'])),
        ], 201);
    }

    /**
     * Hedef kullanıcı hatırlatıcıyı gördü/tamamladı.
     */
    public function dismiss(Request $request, UserReminder $reminder): JsonResponse
    {
        abort_unless((int) $reminder->user_id === (int) $request->user()->id, 403, 'Bu hatırlatıcı size ait değil.');

        if ($reminder->dismissed_at === null) {
            $reminder->forceFill(['dismissed_at' => now()])->save();
        }

        return response()->json([
            'data' => $this->payload($reminder->load(['target:id,name', 'creator:id,name']), true),
        ]);
    }

    public function destroy(Request $request, UserReminder $reminder): JsonResponse
    {
        $user = $request->user();
        $allowed = (int) $reminder->created_by === (int) $user->id || (int) $reminder->user_id === (int) $user->id;

        abort_unless($allowed, 403, 'Bu hatırlatıcıyı silme yetkiniz yok.');

        $reminderId = $reminder->id;
        $reminder->delete();

        $this->audit->record('reminder.delete', null, [
            'reminder_id' => $reminderId,
            'user_id' => $reminder->user_id,
        ], actor: $user);

        return response()->json(['message' => 'Hatırlatıcı silindi.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(UserReminder $reminder, bool $isDue = false): array
    {
        return [
            'id' => $reminder->id,
            'user_id' => $reminder->user_id,
            'target_name' => $reminder->target?->name,
            'created_by' => $reminder->created_by,
            'creator_name' => $reminder->creator?->name,
            'title' => $reminder->title,
            'remind_at' => $reminder->remind_at?->toIso8601String(),
            'dismissed_at' => $reminder->dismissed_at?->toIso8601String(),
            'is_due' => $isDue,
        ];
    }
}
