<?php

namespace App\Modules\Notifications\Http\Controllers;

use App\Modules\Notifications\Models\NotificationLog;
use App\Modules\Notifications\Models\NotificationTemplate;
use App\Modules\Notifications\Services\NotificationService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;

class NotificationController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly NotificationService $service) {}

    /**
     * Gönderim geçmişi (sağlayıcı yanıtı/teslimat durumu dahil).
     */
    public function logs(Request $request): JsonResponse
    {
        $this->authorize('notifications.logs.view');

        $query = NotificationLog::query()
            ->with(['job:id,recipient_phone,recipient_name,rendered_body,status,attempts'])
            ->orderByDesc('id');

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($channel = $request->query('channel')) {
            $query->where('channel', $channel);
        }

        return response()->json([
            'data' => $query->limit(100)->get()->map(fn (NotificationLog $log) => [
                'id' => $log->id,
                'job_id' => $log->notification_job_id,
                'channel' => $log->channel,
                'provider' => $log->provider,
                'provider_message_id' => $log->provider_message_id,
                'status' => $log->status,
                'error_code' => $log->error_code,
                'error_message' => $log->error_message,
                'recipient' => $this->maskPhone($log->job?->recipient_phone),
                'recipient_name' => $log->job?->recipient_name,
                'body' => $log->job?->rendered_body,
                'sent_at' => $log->sent_at?->toIso8601String(),
                'delivered_at' => $log->delivered_at?->toIso8601String(),
                'created_at' => $log->created_at?->toIso8601String(),
            ]),
        ]);
    }

    public function templates(): JsonResponse
    {
        $this->authorize('notifications.logs.view');

        return response()->json([
            'data' => NotificationTemplate::query()->orderBy('code')->get(),
            'allowed_variables' => config('notifications.allowed_variables'),
        ]);
    }

    public function updateTemplate(Request $request, NotificationTemplate $template): JsonResponse
    {
        $this->authorize('notifications.templates.manage');

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'body' => ['sometimes', 'string', 'max:800'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (isset($data['body'])) {
            preg_match_all('/\{([a-z_]+)\}/', $data['body'], $matches);

            $unsupported = array_diff(array_unique($matches[1]), config('notifications.allowed_variables', []));

            if ($unsupported !== []) {
                throw ValidationException::withMessages([
                    'body' => ['Desteklenmeyen şablon değişkeni: '.implode(', ', $unsupported)],
                ]);
            }
        }

        $template->update($data);

        return response()->json(['data' => $template->fresh()]);
    }

    /**
     * Sağlayıcı bağlantı durumu — secret değerler ASLA dönmez.
     */
    public function status(): JsonResponse
    {
        $this->authorize('notifications.logs.view');

        return response()->json(['data' => $this->service->status()]);
    }

    public function testSend(Request $request): JsonResponse
    {
        $this->authorize('notifications.templates.manage');

        $data = $request->validate([
            'phone' => ['required', 'string', 'max:30'],
            'body' => ['nullable', 'string', 'max:800'],
        ]);

        $result = $this->service->sendTest($data['phone'], $data['body'] ?? 'LittClinic test mesaji.');

        return response()->json(['data' => $result], 201);
    }

    private function maskPhone(?string $phone): ?string
    {
        if (! $phone) {
            return null;
        }

        return mb_substr($phone, 0, 4).'***'.mb_substr($phone, -2);
    }
}
