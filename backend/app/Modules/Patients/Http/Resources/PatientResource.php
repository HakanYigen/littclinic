<?php

namespace App\Modules\Patients\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PatientResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $request->user();

        return [
            'id' => $this->id,
            'patient_no' => $this->patient_no,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'full_name' => $this->full_name,
            'birth_date' => $this->birth_date?->toDateString(),
            'gender' => $this->gender,
            'phone_primary' => $this->phone_primary,
            'email' => $this->email,
            'notes' => $this->notes,
            'status' => $this->status,
            'is_restricted' => (bool) $this->is_restricted,
            'restriction_reason' => $this->restriction_reason,
            'restricted_at' => $this->restricted_at?->toIso8601String(),
            'restricted_by' => $this->whenLoaded('restrictedBy', fn () => $this->restrictedBy ? [
                'id' => $this->restrictedBy->id,
                'name' => $this->restrictedBy->name,
            ] : null),
            'created_at' => $this->created_at?->toIso8601String(),
            'contacts' => PatientContactResource::collection($this->whenLoaded('contacts')),
            'addresses' => $this->whenLoaded('addresses'),
            'tags' => $this->whenLoaded('tags', fn () => $this->tags->map(fn ($tag) => [
                'id' => $tag->id,
                'name' => $tag->name,
                'color' => $tag->color,
            ])),
            'consents' => $this->whenLoaded('consents'),
            // Yetki görünürlüğü: hassas sekme/finans erişimi frontend'de buna göre.
            'can' => [
                'update' => $user?->can('update', $this->resource) ?? false,
                'archive' => $user?->can('archive', $this->resource) ?? false,
                'delete' => $user?->can('delete', $this->resource) ?? false,
                'view_finance' => $user?->can('viewFinance', $this->resource) ?? false,
                'manage_documents' => $user?->can('manageDocuments', $this->resource) ?? false,
                'manage_contacts' => $user?->can('manageContacts', $this->resource) ?? false,
                'manage_sensitive_notes' => $user?->can('manageSensitiveNotes', $this->resource) ?? false,
            ],
        ];
    }
}
