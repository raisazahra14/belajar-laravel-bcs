<?php

namespace Tests\Feature;

use App\Enums\PurchaseOrderStatus;
use App\Models\Barang;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\StockAdjustmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WarehouseCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_roles_can_view_warehouse_list_and_stock_detail(): void
    {
        $warehouse = $this->warehouse();
        $barang = $this->barang();
        WarehouseStock::create([
            'warehouse_id' => $warehouse->id, 'barang_id' => $barang->id,
            'stok' => 12, 'stok_minimum' => 3,
        ]);

        foreach (['admin', 'manager', 'staff'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->get(route('warehouses.index'))
                ->assertOk()->assertSee('GDG-UJI')->assertSee('Gudang Uji');
            $this->actingAs($user)->get(route('warehouses.show', $warehouse))
                ->assertOk()->assertSee('Barang Gudang')->assertSee('Total Jenis Barang')->assertSee('12');
        }
    }

    public function test_warehouse_list_supports_search_pagination_empty_state_and_reset(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        for ($index = 1; $index <= 11; $index++) {
            $this->warehouse([
                'kode_gudang' => sprintf('GDG-%03d', $index),
                'nama_gudang' => $index === 1 ? 'Gudang Dicari' : 'Gudang '.$index,
            ]);
        }

        $this->actingAs($admin)->get(route('warehouses.index', ['search' => 'Gudang Dicari']))
            ->assertOk()->assertSee('GDG-001')->assertDontSee('GDG-002')->assertSee('Reset Pencarian');
        $this->actingAs($admin)->get(route('warehouses.index', ['search' => 'tidak-ada']))
            ->assertOk()->assertSee('Gudang tidak ditemukan')->assertSee('Reset Pencarian');
        $this->actingAs($admin)->get(route('warehouses.index'))->assertOk()->assertSee('pagination');
    }

    public function test_admin_can_create_update_deactivate_and_soft_delete_warehouse_without_deleting_stock(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $payload = [
            'kode_gudang' => 'GDG-BARU', 'nama_gudang' => 'Gudang Baru',
            'alamat' => 'Surabaya', 'keterangan' => 'Cabang', 'is_active' => '1',
        ];

        $response = $this->actingAs($admin)->post(route('warehouses.store'), $payload);
        $warehouse = Warehouse::where('kode_gudang', 'GDG-BARU')->firstOrFail();
        $response->assertRedirect(route('warehouses.show', $warehouse))->assertSessionHas('success');

        $this->actingAs($admin)->put(route('warehouses.update', $warehouse), [
            ...$payload, 'nama_gudang' => 'Gudang Diperbarui', 'is_active' => '0',
        ])->assertRedirect(route('warehouses.show', $warehouse));
        $this->assertDatabaseHas('warehouses', ['id' => $warehouse->id, 'nama_gudang' => 'Gudang Diperbarui', 'is_active' => false]);

        $stock = WarehouseStock::create([
            'warehouse_id' => $warehouse->id, 'barang_id' => $this->barang()->id, 'stok' => 5, 'stok_minimum' => 1,
        ]);
        $this->actingAs($admin)->delete(route('warehouses.destroy', $warehouse))
            ->assertRedirect(route('warehouses.index'))->assertSessionHas('success');
        $this->assertSoftDeleted('warehouses', ['id' => $warehouse->id]);
        $this->assertDatabaseHas('warehouse_stocks', ['id' => $stock->id, 'warehouse_id' => $warehouse->id]);
    }

    public function test_warehouse_validation_uses_indonesian_messages_and_keeps_input(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->warehouse();

        $this->actingAs($admin)->from(route('warehouses.create'))->post(route('warehouses.store'), [
            'kode_gudang' => 'GDG-UJI', 'nama_gudang' => '', 'is_active' => '1',
        ])->assertRedirect(route('warehouses.create'))
            ->assertSessionHasErrors(['kode_gudang', 'nama_gudang'])
            ->assertSessionHasInput('kode_gudang', 'GDG-UJI');

        $this->actingAs($admin)->get(route('warehouses.create'))
            ->assertSee('Kode gudang sudah digunakan.')->assertSee('Nama gudang wajib diisi.');
    }

    public function test_guests_and_non_admin_roles_cannot_mutate_warehouses(): void
    {
        $warehouse = $this->warehouse();
        $this->get(route('warehouses.index'))->assertRedirect(route('login'));

        foreach (['manager', 'staff'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->get(route('warehouses.create'))->assertForbidden();
            $this->actingAs($user)->post(route('warehouses.store'), [])->assertForbidden();
            $this->actingAs($user)->get(route('warehouses.edit', $warehouse))->assertForbidden();
            $this->actingAs($user)->put(route('warehouses.update', $warehouse), [])->assertForbidden();
            $this->actingAs($user)->delete(route('warehouses.destroy', $warehouse))->assertForbidden();
        }
    }

    public function test_warehouse_cannot_be_deleted_while_having_active_purchase_order(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $supplier = Supplier::create([
            'kode_supplier' => 'SUP-WH-GUARD',
            'nama_supplier' => 'Supplier Guard Gudang',
            'is_active' => true,
        ]);
        $warehouse = $this->warehouse([
            'kode_gudang' => 'GDG-GUARD-01',
            'nama_gudang' => 'Gudang Dengan PO Aktif',
        ]);

        $po = PurchaseOrder::create([
            'nomor_po' => 'PO-20261118-WH01',
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'status' => PurchaseOrderStatus::APPROVED,
            'tanggal_pesan' => '2026-11-18',
            'total_biaya' => 500000,
            'created_by' => $admin->id,
        ]);

        // Ditolak saat PO masih aktif
        $this->actingAs($admin)
            ->from(route('warehouses.show', $warehouse))
            ->delete(route('warehouses.destroy', $warehouse))
            ->assertRedirect(route('warehouses.show', $warehouse))
            ->assertSessionHas('error');

        $this->assertNotSoftDeleted('warehouses', ['id' => $warehouse->id]);

        // Setelah PO selesai, gudang dapat dihapus dengan aman
        $po->update(['status' => PurchaseOrderStatus::COMPLETED]);
        $this->actingAs($admin)
            ->delete(route('warehouses.destroy', $warehouse))
            ->assertRedirect(route('warehouses.index'))
            ->assertSessionHas('success');

        $this->assertSoftDeleted('warehouses', ['id' => $warehouse->id]);
    }

    public function test_warehouse_list_filters_and_sorts_by_hierarchy_type(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $branch = $this->warehouse([
            'kode_gudang' => 'GDG-AAA-CAB',
            'nama_gudang' => 'Gudang Cabang Pertama',
            'tipe_gudang' => Warehouse::TYPE_OPERATIONAL_BRANCH,
        ]);
        $hub = $this->warehouse([
            'kode_gudang' => 'GDG-BBB-HUB',
            'nama_gudang' => 'Hub Regional Kedua',
            'tipe_gudang' => Warehouse::TYPE_REGIONAL_HUB,
        ]);
        $central = $this->warehouse([
            'kode_gudang' => 'GDG-ZZZ-CTR',
            'nama_gudang' => 'Gudang Pusat Ketiga',
            'tipe_gudang' => Warehouse::TYPE_CENTRAL,
        ]);

        $this->actingAs($admin)->get(route('warehouses.index'))
            ->assertOk()
            ->assertSeeInOrder([
                $central->kode_gudang,
                $hub->kode_gudang,
                $branch->kode_gudang,
            ]);

        $this->actingAs($admin)->get(route('warehouses.index', ['tipe_gudang' => Warehouse::TYPE_REGIONAL_HUB]))
            ->assertOk()
            ->assertSee($hub->kode_gudang)
            ->assertDontSee($central->kode_gudang)
            ->assertDontSee($branch->kode_gudang);

        $this->actingAs($admin)->put(route('warehouses.update', $branch), [
            'kode_gudang' => $branch->kode_gudang,
            'nama_gudang' => 'Central Hub Promoted',
            'tipe_gudang' => Warehouse::TYPE_CENTRAL,
            'alamat' => 'Jakarta',
            'keterangan' => 'Naik level ke central',
            'is_active' => '1',
        ])->assertRedirect(route('warehouses.show', $branch));

        $this->assertDatabaseHas('warehouses', [
            'id' => $branch->id,
            'tipe_gudang' => Warehouse::TYPE_CENTRAL,
        ]);
    }

    public function test_warehouse_index_and_show_exclude_soft_deleted_barang_from_totals_and_listing(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $warehouse = $this->warehouse([
            'kode_gudang' => 'GDG-AKTIF',
            'nama_gudang' => 'Gudang Verifikasi Stok Aktif',
            'tipe_gudang' => Warehouse::TYPE_CENTRAL,
        ]);
        $activeBarang = $this->barang();
        $deletedBarang = Barang::create([
            'kode_barang' => 'BRG-TRASH-WH',
            'nama_barang' => 'Barang Terhapus Gudang',
            'kategori' => 'ATK',
            'stok' => 45,
            'satuan' => 'Unit',
            'lokasi' => 'Rak Z',
        ]);

        WarehouseStock::create([
            'warehouse_id' => $warehouse->id,
            'barang_id' => $activeBarang->id,
            'stok' => 12,
            'stok_minimum' => 3,
            'zone' => 'Zona A - ATK',
            'rack_location' => 'Rak UTM-A01',
            'bin_code' => 'BIN-A01-01',
        ]);
        WarehouseStock::create([
            'warehouse_id' => $warehouse->id,
            'barang_id' => $deletedBarang->id,
            'stok' => 45,
            'stok_minimum' => 5,
        ]);
        $deletedBarang->delete();

        $this->actingAs($admin)->get(route('warehouses.index'))
            ->assertOk()
            ->assertSee($warehouse->kode_gudang)
            ->assertDontSee('57');

        $this->actingAs($admin)->get(route('warehouses.show', $warehouse))
            ->assertOk()
            ->assertSee($activeBarang->kode_barang)
            ->assertSee('Zona A - ATK / Rak UTM-A01 / BIN-A01-01')
            ->assertDontSee('Barang tidak tersedia')
            ->assertDontSee($deletedBarang->kode_barang)
            ->assertDontSee('57');
    }

    public function test_warehouse_show_displays_mutation_summary_and_transfer_history(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $source = $this->warehouse([
            'kode_gudang' => 'GDG-SRC-TRF',
            'nama_gudang' => 'Gudang Asal Transfer',
            'tipe_gudang' => Warehouse::TYPE_CENTRAL,
        ]);
        $destination = $this->warehouse([
            'kode_gudang' => 'GDG-DST-TRF',
            'nama_gudang' => 'Gudang Tujuan Transfer',
            'tipe_gudang' => Warehouse::TYPE_REGIONAL_HUB,
        ]);
        $barang = $this->barang();

        $adjustment = app(StockAdjustmentService::class);
        $adjustment->adjustWithTransaction($barang, 'masuk', 20, 'Stok awal pusat', $source->id, null, $admin->id, [
            'reference_type' => 'PO',
            'reference_number' => 'IN-TEST-001',
        ]);
        $adjustment->transferWithTransactions($barang, $source->id, $destination->id, 7, 'Transfer rutin ke hub', $admin->id, [
            'reference_number' => 'TRF-TEST-001',
        ]);

        $this->actingAs($admin)->get(route('warehouses.show', $source))
            ->assertOk()
            ->assertSee('Aktivitas Mutasi')
            ->assertSee('Riwayat Mutasi & Transaksi Terakhir')
            ->assertSee('TRF-TEST-001')
            ->assertSee('Transfer rutin ke hub');

        $this->actingAs($admin)->get(route('warehouses.show', $destination))
            ->assertOk()
            ->assertSee('TRF-TEST-001')
            ->assertSee('Transfer');
    }

    private function warehouse(array $overrides = []): Warehouse
    {
        return Warehouse::create(array_merge([
            'kode_gudang' => 'GDG-UJI', 'nama_gudang' => 'Gudang Uji',
            'alamat' => 'Jakarta', 'keterangan' => 'Gudang pengujian', 'is_active' => true,
        ], $overrides));
    }

    private function barang(): Barang
    {
        return Barang::create([
            'kode_barang' => 'BRG-WH-CRUD', 'nama_barang' => 'Barang Gudang', 'kategori' => 'ATK',
            'stok' => 12, 'satuan' => 'Pcs', 'lokasi' => 'Rak G',
        ]);
    }
}
