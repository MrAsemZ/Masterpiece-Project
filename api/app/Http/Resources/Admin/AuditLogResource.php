<?php

namespace App\Http\Resources\Admin;

use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AuditLogResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'user' => $this->whenLoaded('user', fn (): ?array => $this->user === null ? null : [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
                'status' => $this->user->status,
            ]),
            'actor' => $this->actor,
            'actor_id' => $this->actor_id,
            'acting_as_admin_id' => $this->acting_as_admin_id,
            'action' => $this->action,
            'subject_type' => $this->subject_type,
            'subject_id' => $this->subject_id,
            'before_values' => $this->before_values === null ? null : app(AuditLogger::class)->withoutSecrets($this->before_values),
            'after_values' => $this->after_values === null ? null : app(AuditLogger::class)->withoutSecrets($this->after_values),
            'ip' => $this->ip,
            'created_at' => $this->created_at,
        ];
    }
}
