<?php

namespace App\Modules\Patients\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PatientNoteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'content' => $this->content,
            'is_sensitive' => $this->is_sensitive,
            'author' => $this->whenLoaded('author', fn () => [
                'id' => $this->author->id,
                'name' => $this->author->name,
                'display_color' => $this->author->display_color,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
