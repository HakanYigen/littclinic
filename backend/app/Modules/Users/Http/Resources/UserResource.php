<?php

namespace App\Modules\Users\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'display_color' => $this->display_color,
            'is_active' => $this->is_active,
            'mfa_enabled' => $this->mfa_enabled_at !== null,
            'roles' => $this->whenLoaded('roles', fn () => $this->roles->pluck('slug')),
            'employee' => $this->whenLoaded('employee', fn () => $this->employee ? [
                'id' => $this->employee->id,
                'employee_no' => $this->employee->employee_no,
                'job_title' => $this->employee->job_title,
                'is_active' => $this->employee->is_active,
            ] : null),
        ];
    }
}
