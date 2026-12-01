<?php

namespace App\Http\Controllers;

use App\Enums\PurchaseOrderStatus;
use App\Http\Requests\StoreWarehouseRequest;
use App\Http\Requests\UpdateWarehouseRequest;
use App\Models\StokTransaction;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WarehouseController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'tipe_gudang' => ['nullable', 'string', Rule::in(array_keys(Warehouse::TYPE_LABELS))],
        ], [
            'search.string' => 'Pencarian wajib berupa teks.',
            'search.max' => 'Pencarian maksimal 255 karakter.',
            'tipe_gudang.in' => 'Tipe gudang tidak valid.',
        ]);

        $warehouses = Warehouse::query()
            ->withCount([
                'warehouseStocks' => fn (Builder $query) => $query->where('stok', '>', 0)->whereHas('barang'),
                'stokTransactions as total_transactions_count',
                'stokTransactions as transfer_transactions_count' => fn (Builder $query) => $query
                    ->where('stok_transactions.mutation_type', StokTransaction::MUTATION_TRANSFER),
            ])
            ->withSum([
                'warehouseStocks as total_stok' => fn (Builder $query) => $query->whereHas('barang'),
            ], 'stok')
            ->when($validated['search'] ?? null, function (Builder $query, string $search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('kode_gudang', 'like', "%{$search}%")
                        ->orWhere('nama_gudang', 'like', "%{$search}%")
                        ->orWhere('alamat', 'like', "%{$search}%")
                        ->orWhere('keterangan', 'like', "%{$search}%");
                });
            })
            ->when($validated['tipe_gudang'] ?? null, function (Builder $query, string $tipeGudang): void {
                $query->where('tipe_gudang', $tipeGudang);
            })
            ->orderByRaw(
                'CASE tipe_gudang WHEN ? THEN 1 WHEN ? THEN 2 WHEN ? THEN 3 ELSE 4 END ASC, kode_gudang ASC',
                [
                    Warehouse::TYPE_CENTRAL,
                    Warehouse::TYPE_REGIONAL_HUB,
                    Warehouse::TYPE_OPERATIONAL_BRANCH,
                ]
            )
            ->paginate(10)
            ->withQueryString();

        $typeCounts = Warehouse::query()
            ->selectRaw('tipe_gudang, COUNT(*) as total')
            ->groupBy('tipe_gudang')
            ->pluck('total', 'tipe_gudang');

        $transferRowCount = StokTransaction::query()
            ->where('mutation_type', StokTransaction::MUTATION_TRANSFER)
            ->count();

        $summary = [
            'total_warehouses' => Warehouse::query()->count(),
            'active_warehouses' => Warehouse::query()->where('is_active', true)->count(),
            'central_count' => (int) ($typeCounts[Warehouse::TYPE_CENTRAL] ?? 0),
            'regional_hub_count' => (int) ($typeCounts[Warehouse::TYPE_REGIONAL_HUB] ?? 0),
            'operational_count' => (int) ($typeCounts[Warehouse::TYPE_OPERATIONAL_BRANCH] ?? 0),
            'total_active_qty' => (int) WarehouseStock::query()
                ->whereHas('warehouse')
                ->whereHas('barang')
                ->sum('stok'),
            'transfer_event_count' => (int) floor($transferRowCount / 2),
            'transfer_row_count' => $transferRowCount,
        ];

        return view('warehouses.index', compact('warehouses', 'summary'));
    }

    public function create(): View
    {
        return view('warehouses.create');
    }

    public function store(StoreWarehouseRequest $request)
    {
        $warehouse = Warehouse::create($request->validated());

        return redirect()->route('warehouses.show', $warehouse)
            ->with('success', 'Gudang berhasil ditambahkan.');
    }

    public function show(Warehouse $warehouse): View
    {
        $totalJenisBarang = $warehouse->warehouseStocks()
            ->where('stok', '>', 0)
            ->whereHas('barang')
            ->count();

        $totalKuantitas = (int) $warehouse->warehouseStocks()
            ->whereHas('barang')
            ->sum('stok');

        $lowStockCount = $warehouse->warehouseStocks()
            ->where('stok', '>', 0)
            ->whereColumn('stok', '<=', 'stok_minimum')
            ->whereHas('barang')
            ->count();

        $stocks = $warehouse->warehouseStocks()
            ->where('stok', '>', 0)
            ->whereHas('barang')
            ->with('barang:id,kode_barang,nama_barang,kategori,satuan')
            ->orderByDesc('stok')
            ->paginate(10)
            ->withQueryString();

        $txAggregate = StokTransaction::query()
            ->join('warehouse_stocks', 'warehouse_stocks.id', '=', 'stok_transactions.warehouse_stock_id')
            ->where('warehouse_stocks.warehouse_id', $warehouse->id)
            ->selectRaw(
                "COUNT(*) as total_cnt,
                COALESCE(SUM(CASE WHEN stok_transactions.jenis = 'masuk' THEN 1 ELSE 0 END), 0) as masuk_cnt,
                COALESCE(SUM(CASE WHEN stok_transactions.jenis = 'keluar' THEN 1 ELSE 0 END), 0) as keluar_cnt,
                COALESCE(SUM(CASE WHEN stok_transactions.mutation_type = ? THEN 1 ELSE 0 END), 0) as transfer_cnt",
                [StokTransaction::MUTATION_TRANSFER]
            )
            ->first();

        $txSummary = [
            'masuk' => (int) ($txAggregate?->masuk_cnt ?? 0),
            'keluar' => (int) ($txAggregate?->keluar_cnt ?? 0),
            'transfer' => (int) ($txAggregate?->transfer_cnt ?? 0),
            'total' => (int) ($txAggregate?->total_cnt ?? 0),
            'po_count' => $warehouse->purchaseOrders()->count(),
        ];

        $recentTransactions = $warehouse->stokTransactions()
            ->with('barang:id,kode_barang,nama_barang,satuan')
            ->orderByDesc('stok_transactions.created_at')
            ->orderByDesc('stok_transactions.id')
            ->limit(10)
            ->get();

        return view('warehouses.show', compact(
            'warehouse',
            'stocks',
            'totalJenisBarang',
            'totalKuantitas',
            'lowStockCount',
            'txSummary',
            'recentTransactions',
        ));
    }

    public function edit(Warehouse $warehouse): View
    {
        return view('warehouses.edit', compact('warehouse'));
    }

    public function update(UpdateWarehouseRequest $request, Warehouse $warehouse)
    {
        $warehouse->update($request->validated());

        return redirect()->route('warehouses.show', $warehouse)
            ->with('success', 'Gudang berhasil diperbarui.');
    }

    public function destroy(Warehouse $warehouse)
    {
        $hasActivePo = $warehouse->purchaseOrders()
            ->whereIn('status', [
                PurchaseOrderStatus::DRAFT,
                PurchaseOrderStatus::PENDING_APPROVAL,
                PurchaseOrderStatus::APPROVED,
                PurchaseOrderStatus::PARTIALLY_RECEIVED,
            ])
            ->exists();

        if ($hasActivePo) {
            return back()->with('error', 'Gudang tidak dapat dihapus karena masih memiliki Purchase Order aktif yang sedang berjalan.');
        }

        $warehouse->delete();

        return redirect()->route('warehouses.index')
            ->with('success', 'Gudang berhasil dihapus. Data stok dan transaksi tetap tersimpan.');
    }
}
