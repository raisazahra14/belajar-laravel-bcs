<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebhookDelivery extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_RETRYING = 'retrying';

    public const STATUS_SUCCEEDED = 'succeeded';

    public const STATUS_FAILED = 'failed';

    /** @var list<string> */
    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_RETRYING,
        self::STATUS_SUCCEEDED,
        self::STATUS_FAILED,
    ];

    protected $fillable = [
        'delivery_uuid',
        'webhook_endpoint_id',
        'purchase_order_id',
        'event',
        'target_url',
        'status',
        'attempts',
        'max_attempts',
        'http_status',
        'duration_ms',
        'payload',
        'response_body',
        'error_message',
        'last_attempted_at',
        'next_retry_at',
        'delivered_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'attempts' => 'integer',
            'max_attempts' => 'integer',
            'http_status' => 'integer',
            'duration_ms' => 'integer',
            'last_attempted_at' => 'datetime',
            'next_retry_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    public function endpoint(): BelongsTo
    {
        return $this->belongsTo(WebhookEndpoint::class, 'webhook_endpoint_id');
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /** @param  array<string, mixed>  $filters */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        $status = trim((string) ($filters['status'] ?? ''));
        $event = trim((string) ($filters['event'] ?? ''));
        $search = trim((string) ($filters['search'] ?? ''));

        return $query
            ->when($status !== '' && in_array($status, self::STATUSES, true), fn (Builder $q) => $q->where('status', $status))
            ->when($event !== '', fn (Builder $q) => $q->where('event', $event))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $escaped = addcslashes($search, '%_\\');
                $like = "%{$escaped}%";
                $q->where(function (Builder $inner) use ($like): void {
                    $inner->where('delivery_uuid', 'like', $like)
                        ->orWhere('target_url', 'like', $like)
                        ->orWhere('event', 'like', $like);
                });
            });
    }

    public function canRetry(): bool
    {
        return in_array($this->status, [self::STATUS_FAILED, self::STATUS_RETRYING], true);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'Menunggu Antrean',
            self::STATUS_RETRYING => 'Menunggu Retry',
            self::STATUS_SUCCEEDED => 'Terkirim',
            self::STATUS_FAILED => 'Gagal Permanen',
            default => ucfirst((string) $this->status),
        };
    }

    public function statusVariant(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'info',
            self::STATUS_RETRYING => 'warning',
            self::STATUS_SUCCEEDED => 'success',
            self::STATUS_FAILED => 'danger',
            default => 'secondary',
        };
    }
}
