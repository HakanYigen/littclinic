<?php

namespace App\Modules\Cms\Services;

use App\Modules\Cms\Models\ContactMessage;
use Illuminate\Http\Request;

class ContactMessageService
{
    /**
     * İletişim formu: honeypot doluysa sessizce yut (bot); değilse kaydet.
     *
     * @param  array<string, mixed>  $data
     */
    public function submit(array $data, Request $request): ?ContactMessage
    {
        if (filled($data['website'] ?? null)) {
            return null;
        }

        return ContactMessage::query()->create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'message' => $data['message'],
            'status' => ContactMessage::STATUS_NEW,
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
        ]);
    }
}
