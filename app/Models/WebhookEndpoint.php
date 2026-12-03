<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WebhookEndpoint extends Model
{
    /** @var list<string> */
    public const AVAILABLE_EVENTS = [
        'draft',
        'pending_approval',
        'approved',
        'rejected',
        'partially_received',
        'completed',
        'cancelled',
        '*',
    ];

    /** @var array<string, string> */
    public const EVENT_LABELS = [
        'draft' => 'Draft Dibuat / Revisi (draft)',
        'pending_approval' => 'Menunggu Persetujuan (pending_approval)',
        'approved' => 'Disetujui (approved)',
        'rejected' => 'Ditolak (rejected)',
        'partially_received' => 'Diterima Sebagian (partially_received)',
        'completed' => 'Selesai Diterima (completed)',
        'cancelled' => 'Dibatalkan (cancelled)',
        '*' => 'Semua Event PO (*)',
    ];

    protected $fillable = [
        'name',
        'url',
        'secret',
        'events',
        'timeout_seconds',
        'max_attempts',
        'is_active',
        'description',
        'created_by',
        'last_triggered_at',
        'last_status_code',
    ];

    protected $hidden = [
        'secret',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'secret' => 'encrypted',
            'events' => 'array',
            'is_active' => 'boolean',
            'timeout_seconds' => 'integer',
            'max_attempts' => 'integer',
            'last_triggered_at' => 'datetime',
            'last_status_code' => 'integer',
        ];
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function matchesEvent(string $statusValue): bool
    {
        $events = is_array($this->events) ? $this->events : [];
        $normalized = array_map(
            static fn (mixed $event): string => strtolower(trim((string) $event)),
            $events,
        );

        return in_array('*', $normalized, true) || in_array(strtolower(trim($statusValue)), $normalized, true);
    }

    public function hasSecret(): bool
    {
        return is_string($this->secret) && $this->secret !== '';
    }
}
