<?php

namespace App\Modules\Patients\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PatientContactResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'relation' => $this->relation,
            'name' => $this->name,
            'phone' => $this->phone,
            'email' => $this->email,
            'sms_consent' => $this->sms_consent,
            'whatsapp_consent' => $this->whatsapp_consent,
            'consent_at' => $this->consent_at?->toIso8601String(),
            'consent_source' => $this->consent_source,
            'is_active' => $this->is_active,
            'is_primary' => $this->is_primary,
        ];
    }
}
