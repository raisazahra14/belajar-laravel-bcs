<?php

namespace Tests\Feature;

use App\Models\Barang;
use App\Models\StokTransaction;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\StockPredictionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class StockPredictionBacktestingTest extends TestCase
{
    use RefreshDatabase;

    public function test_laravel_python_integration_persists_seasonal_model_and_backtesting_metrics_and_renders_ui(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $warehouse = Warehouse::firstOrCreate(
            ['kode_gudang' => Warehouse::DEFAULT_CODE],
            ['nama_gudang' => 'Gudang Utama', 'is_active' => true],
        );

        $barang = Barang::create([
            'kode_barang' => 'BRG-ML-BT-001',
            'nama_barang' => 'Karton Packing Musiman',
            'kategori' => 'Kemasan',
            'stok' => 120,
            'stok_minimum' => 10,
            'satuan' => 'Box',
            'lokasi' => 'Rak ML-01',
            'lead_time_days' => 5,
        ]);

        // Pola musiman mingguan selama 60 hari agar Holt-Winters dan backtesting aktif
        $warehouseStock = WarehouseStock::firstOrCreate(
            ['barang_id' => $barang->id, 'warehouse_id' => $warehouse->id],
            ['stok' => 120],
        );

        $start = Carbon::today()->subDays(59);
        for ($day = 0; $day < 60; $day++) {
            $qty = ($day % 7) < 5 ? 16 : 3;
            $at = $start->copy()->addDays($day)->setTime(9, 0);

            $tx = new StokTransaction([
                'barang_id' => $barang->id,
                'warehouse_stock_id' => $warehouseStock->id,
                'jenis' => 'keluar',
                'mutation_type' => StokTransaction::MUTATION_OPERATIONAL,
                'jumlah' => $qty,
                'stok_sebelum' => 200,
                'stok_sesudah' => 200 - $qty,
                'keterangan' => 'Histori musiman '.$day,
            ]);
            $tx->created_at = $at;
            $tx->updated_at = $at;
            $tx->save();
        }

        $prediction = app(StockPredictionService::class)->analyze($barang, $admin);

        $this->assertSame('machine_learning', $prediction->method);
        $this->assertSame('seasonal_exponential_smoothing', $prediction->metrics['model'] ?? null);
        $this->assertSame(7, $prediction->metrics['seasonal_period'] ?? null);

        $bt = $prediction->metrics['backtesting'] ?? [];
        $this->assertTrue((bool) ($bt['available'] ?? false));
        $this->assertSame('seasonal_exponential_smoothing', $bt['selected_model'] ?? null);
        $this->assertSame(30, $bt['holdout_days'] ?? null);
        $this->assertArrayHasKey('mape', $bt);
        $this->assertArrayHasKey('rmse', $bt);
        $this->assertArrayHasKey('mae', $bt);
        $this->assertArrayHasKey('candidates', $bt);

        $this->actingAs($admin)
            ->get(route('stock-predictions.index', ['focus' => $prediction->id]))
            ->assertOk()
            ->assertSee('data-backtesting-panel', false)
            ->assertSee('Holt-Winters Musiman')
            ->assertSee('MAPE')
            ->assertSee('RMSE');
    }
}
