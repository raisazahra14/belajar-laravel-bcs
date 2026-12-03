<?php

declare(strict_types=1);

use App\Models\Barang;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\PurchaseOrderService;
use App\Services\StockAdjustmentService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Hash;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$admin = User::updateOrCreate(
    ['email' => 'admin@logistikku.test'],
    ['name' => 'Administrator', 'role' => User::ROLE_ADMIN, 'password' => Hash::make('password')],
);

User::updateOrCreate(
    ['email' => 'manager@logistikku.test'],
    ['name' => 'Manager Logistik', 'role' => User::ROLE_MANAGER, 'password' => Hash::make('password')],
);

User::updateOrCreate(
    ['email' => 'staff@logistikku.test'],
    ['name' => 'Staff Gudang', 'role' => User::ROLE_STAFF, 'password' => Hash::make('password')],
);

$supplier = Supplier::firstOrCreate(
    ['kode_supplier' => 'SUP-CI-001'],
    ['nama_supplier' => 'PT Mitra CI Newman', 'is_active' => true],
);

$wh1 = Warehouse::find(1) ?? Warehouse::create([
    'kode_gudang' => 'GDG-UTAMA',
    'nama_gudang' => 'Gudang Utama',
    'is_active' => true,
]);

Warehouse::find(2) ?? Warehouse::create([
    'kode_gudang' => 'GDG-A',
    'nama_gudang' => 'Gudang A',
    'is_active' => true,
]);

$barang = Barang::firstOrCreate(
    ['kode_barang' => 'BRG-000001'],
    [
        'supplier_id' => $supplier->id,
        'nama_barang' => 'Barcode Scanner CI Fixture',
        'kategori' => 'Elektronik',
        'stok' => 0,
        'harga_beli' => 1500000,
        'satuan' => 'Unit',
        'lokasi' => 'Rak CI-01',
    ],
);

app(StockAdjustmentService::class)->initializeStock($barang, 50, $wh1->id, 'Saldo awal Newman CI');

app(PurchaseOrderService::class)->createPO([
    'supplier_id' => $supplier->id,
    'warehouse_id' => $wh1->id,
    'tanggal_pesan' => '2026-11-20',
    'items' => [['barang_id' => $barang->id, 'jumlah_pesan' => 5, 'harga_satuan' => 1500000]],
], $admin);
