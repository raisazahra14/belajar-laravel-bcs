<?php

declare(strict_types=1);

use App\Models\Barang;
use App\Models\StokTransaction;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\StockAdjustmentService;
use App\Services\StockPredictionService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$admin = User::updateOrCreate(
    ['email' => 'admin@e2e.test'],
    ['name' => 'E2E Admin', 'role' => User::ROLE_ADMIN, 'password' => Hash::make('password')],
);

$manager = User::updateOrCreate(
    ['email' => 'manager@e2e.test'],
    ['name' => 'E2E Manager', 'role' => User::ROLE_MANAGER, 'password' => Hash::make('password')],
);

$staff = User::updateOrCreate(
    ['email' => 'staff@e2e.test'],
    ['name' => 'E2E Staff', 'role' => User::ROLE_STAFF, 'password' => Hash::make('password')],
);

$supplier = Supplier::updateOrCreate(
    ['kode_supplier' => 'SUP-E2E-01'],
    [
        'nama_supplier' => 'PT Mitra Logistik E2E',
        'kontak_person' => 'Budi Santoso',
        'telepon' => '081234567890',
        'email' => 'vendor@e2e.test',
        'is_active' => true,
    ],
);

$warehouse = Warehouse::updateOrCreate(
    ['kode_gudang' => 'GDG-E2E-01'],
    [
        'nama_gudang' => 'Gudang Utama E2E',
        'alamat' => 'Jl. Pengujian E2E No. 1',
        'is_active' => true,
    ],
);

$barang = Barang::updateOrCreate(
    ['kode_barang' => 'BRG-E2E-001'],
    [
        'supplier_id' => $supplier->id,
        'nama_barang' => 'Barcode Scanner Industri E2E',
        'kategori' => 'Elektronik',
        'stok' => 0,
        'stok_minimum' => 5,
        'harga_beli' => 250000,
        'satuan' => 'Unit',
        'lokasi' => 'Rak E2E-01',
        'lead_time_days' => 5,
        'daily_usage_estimate' => 4,
    ],
);

/** @var StockAdjustmentService $stockService */
$stockService = app(StockAdjustmentService::class);
$stockService->initializeStock($barang, 20, $warehouse->id, 'Saldo awal seeding E2E');

$warehouseStock = WarehouseStock::firstOrCreate(
    ['barang_id' => $barang->id, 'warehouse_id' => $warehouse->id],
    ['stok' => 20],
);

// Seed 45 hari pola musiman mingguan agar ML Holt-Winters & backtesting aktif pada /prediksi-stok
$baseDate = Carbon::today()->subDays(45);
for ($day = 0; $day < 45; $day++) {
    $qty = ($day % 7) < 5 ? 8 : 2;
    $date = $baseDate->copy()->addDays($day)->setTime(10, 0);

    $tx = new StokTransaction([
        'barang_id' => $barang->id,
        'warehouse_stock_id' => $warehouseStock->id,
        'supplier_id' => $supplier->id,
        'jenis' => 'keluar',
        'mutation_type' => StokTransaction::MUTATION_OPERATIONAL,
        'jumlah' => $qty,
        'stok_sebelum' => 100,
        'stok_sesudah' => 100 - $qty,
        'keterangan' => 'Konsumsi harian E2E hari ke-'.$day,
    ]);
    $tx->created_at = $date;
    $tx->updated_at = $date;
    $tx->save();
}

/** @var StockPredictionService $predictionService */
$predictionService = app(StockPredictionService::class);
$predictionService->analyze($barang->fresh(), $admin);

echo json_encode([
    'admin' => $admin->email,
    'manager' => $manager->email,
    'staff' => $staff->email,
    'barang_code' => $barang->kode_barang,
    'warehouse_code' => $warehouse->kode_gudang,
], JSON_THROW_ON_ERROR).PHP_EOL;
