<?php

namespace App\Models;

use App\Services\InventoryMasterDataService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;

class Warehouse extends Model
{
    use SoftDeletes;

    public const DEFAULT_CODE = 'GDG-UTAMA';

    public const TYPE_CENTRAL = 'central_warehouse';

    public const TYPE_REGIONAL_HUB = 'regional_hub';

    public const TYPE_OPERATIONAL_BRANCH = 'operational_branch';

    public const TYPE_LABELS = [
        self::TYPE_CENTRAL => 'Central Warehouse',
        self::TYPE_REGIONAL_HUB => 'Regional Distribution Hub',
        self::TYPE_OPERATIONAL_BRANCH => 'Gudang Operasional / Cabang',
    ];

    protected $attributes = [
        'tipe_gudang' => self::TYPE_OPERATIONAL_BRANCH,
        'is_active' => true,
    ];

    protected $fillable = [
        'kode_gudang',
        'nama_gudang',
        'tipe_gudang',
        'alamat',
        'keterangan',
        'is_active',
    ];

    protected static function booted(): void
    {
        static::saved(fn (): mixed => InventoryMasterDataService::clearWarehouses());
        static::deleted(fn (): mixed => InventoryMasterDataService::clearWarehouses());
        static::restored(fn (): mixed => InventoryMasterDataService::clearWarehouses());
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function warehouseStocks(): HasMany
    {
        return $this->hasMany(WarehouseStock::class, 'warehouse_id');
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class, 'warehouse_id');
    }

    public function stokTransactions(): HasManyThrough
    {
        return $this->hasManyThrough(
            StokTransaction::class,
            WarehouseStock::class,
            'warehouse_id',
            'warehouse_stock_id',
            'id',
            'id',
        );
    }

    /**
     * Label hierarki operasional gudang untuk tampilan UI.
     */
    public function typeLabel(): string
    {
        return self::TYPE_LABELS[$this->tipe_gudang] ?? self::TYPE_LABELS[self::TYPE_OPERATIONAL_BRANCH];
    }

    /**
     * Varian badge UI yang merepresentasikan tier hierarki gudang.
     */
    public function typeBadgeVariant(): string
    {
        return match ($this->tipe_gudang) {
            self::TYPE_CENTRAL => 'primary',
            self::TYPE_REGIONAL_HUB => 'info',
            default => 'secondary',
        };
    }
}
