<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class PrintApiKey extends Model
{
    protected $fillable = [
        'tenant_id',
        'target_agent_id',
        'agent_id',
        'key_type',
        'key_prefix',
        'key_hash',
        'scopes',
        'expires_at',
        'revoked_at',
    ];

    public function targetAgent(): BelongsTo
    {
        return $this->belongsTo(PrintAgent::class, 'target_agent_id');
    }

    protected $casts = [
        'scopes' => 'array',
        'expires_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(PrintTenant::class, 'tenant_id');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(PrintAgent::class, 'agent_id');
    }
}
