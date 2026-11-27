<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    protected $table = 'audit_log';

    public $timestamps = false;

    protected $fillable = [
        'user_id', 'actor', 'actor_id', 'acting_as_admin_id', 'action',
        'subject_type', 'subject_id', 'before_values', 'after_values',
        'ip', 'user_agent', 'request_id', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'before_values' => 'array',
            'after_values' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
