<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class PrintApiKey extends Model
{
    // Existing keys have no reliable usage history before the migration.
    protected $attributes = ['tracked_since_creation' => true];

    protected $fillable = [
        'label',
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
        'last_used_at' => 'datetime',
        'tracked_since_creation' => 'boolean',
        'scopes' => 'array',
        'expires_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    public function createdJobs(): HasMany
    {
        return $this->hasMany(PrintJob::class, 'site_api_key_id');
    }

    public function printedJobs(): HasMany
    {
        return $this->hasMany(PrintJob::class, 'agent_api_key_id')->where('status', 'printed');
    }

    public function recordUsage(): void
    {
        $now = now();
        $cutoff = $now->copy()->subMinute();
        if ($this->last_used_at?->gt($cutoff)) {
            return;
        }

        static::whereKey($this->id)
            ->where(fn ($query) => $query->whereNull('last_used_at')->orWhere('last_used_at', '<=', $cutoff))
            ->update(['last_used_at' => $now]);
    }

    public function usageStatus(): string
    {
        return match (true) {
            $this->revoked_at !== null => '🔴 Відкликано',
            $this->expires_at?->isPast() === true => '🔴 Термін минув',
            ! $this->last_used_at => $this->tracked_since_creation ? '⚪ Не використовувався' : '⚪ Немає даних',
            $this->last_used_at->gte(now()->subMinutes(5)) => '🟢 За останні 5 хв',
            $this->last_used_at->lt(now()->subDays(7)) => '🟡 Понад 7 днів тому',
            default => '🔵 За останні 7 днів',
        };
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(PrintTenant::class, 'tenant_id');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(PrintAgent::class, 'agent_id');
    }
}
