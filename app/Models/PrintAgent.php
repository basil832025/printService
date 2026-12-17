<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class PrintAgent extends Model
{
    protected $fillable = [
        'tenant_id',
        'name',
        'machine_uid',
        'status',
        'os_info',
        'version',
        'last_seen_at',
    ];

    protected $casts = [
        'last_seen_at' => 'datetime',
    ];

    public const ONLINE_MINUTES = 5;

    public function connectionStatus(): string
    {
        return $this->last_seen_at?->gte(now()->subMinutes(self::ONLINE_MINUTES)) ? 'online' : 'offline';
    }

    public function recordContact(): void
    {
        $now = now();
        if (! $this->last_seen_at || $this->last_seen_at->lte($now->copy()->subMinute())) {
            $this->update(['status' => 'online', 'last_seen_at' => $now]);
        }
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(PrintTenant::class, 'tenant_id');
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(PrintJob::class, 'reserved_by_agent_id');
    }
}
