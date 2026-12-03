@extends('layouts.skydash')
@section('content')
<x-ui.breadcrumb :items="[['label' => 'Gudang']]" />
<x-ui.page-header title="Gudang" description="Kelola hierarki jaringan gudang, alamat operasional, dan ringkasan stok.">
    @can('manage-barang')<x-ui.button :href="route('warehouses.create')" icon="ti-plus">Tambah Gudang</x-ui.button>@endcan
</x-ui.page-header>
@if(session('success'))<x-ui.alert type="success" dismissible>{{ session('success') }}</x-ui.alert>@endif
@if($errors->any())<x-ui.alert type="danger">{{ $errors->first() }}</x-ui.alert>@endif

<div class="stats-grid mb-4">
    <x-ui.card class="stat-card stat-info">
        <div class="stat-icon"><i class="ti-home"></i></div>
        <p>Gudang Aktif</p>
        <strong>{{ number_format($summary['active_warehouses'], 0, ',', '.') }} / {{ number_format($summary['total_warehouses'], 0, ',', '.') }}</strong>
        <small>{{ $summary['central_count'] }} Central · {{ $summary['regional_hub_count'] }} Hub · {{ $summary['operational_count'] }} Cabang</small>
    </x-ui.card>
    <x-ui.card class="stat-card stat-success">
        <div class="stat-icon"><i class="ti-layers"></i></div>
        <p>Total Stok Aktif</p>
        <strong>{{ number_format($summary['total_active_qty'], 0, ',', '.') }}</strong>
        <small>Unit di seluruh gudang aktif</small>
    </x-ui.card>
    <x-ui.card class="stat-card stat-primary">
        <div class="stat-icon"><i class="ti-exchange-vertical"></i></div>
        <p>Mutasi Transfer</p>
        <strong>{{ number_format($summary['transfer_event_count'], 0, ',', '.') }}</strong>
        <small>{{ number_format($summary['transfer_row_count'], 0, ',', '.') }} catatan keluar/masuk antar-gudang</small>
    </x-ui.card>
    <x-ui.card class="stat-card stat-warning">
        <div class="stat-icon"><i class="ti-map-alt"></i></div>
        <p>Struktur Jaringan</p>
        <strong>3 Tier</strong>
        <small>Central · Regional Hub · Operasional</small>
    </x-ui.card>
</div>

<x-ui.card class="filter-card mb-4">
    <form action="{{ route('warehouses.index') }}" method="GET" class="filter-grid master-filter-grid">
        <div class="filter-search"><label class="form-label" for="search">Pencarian</label><div class="input-icon"><i class="ti-search"></i><input class="form-control" id="search" type="search" name="search" placeholder="Kode, nama, fungsi, atau alamat gudang" value="{{ request('search') }}"></div></div>
        <div><label class="form-label" for="tipe_gudang">Hierarki Gudang</label><select class="form-select" id="tipe_gudang" name="tipe_gudang"><option value="">Semua Tipe</option>@foreach(\App\Models\Warehouse::TYPE_LABELS as $typeValue => $typeLabel)<option value="{{ $typeValue }}" @selected(request('tipe_gudang') === $typeValue)>{{ $typeLabel }}</option>@endforeach</select></div>
        <div class="filter-actions"><x-ui.button type="submit" icon="ti-search">Cari</x-ui.button><x-ui.button :href="route('warehouses.index')" variant="outline-secondary" icon="ti-reload">Reset Pencarian</x-ui.button></div>
    </form>
</x-ui.card>
<x-ui.card class="inventory-card">
    <div class="table-heading"><div><h2>Daftar Gudang</h2><p>Menampilkan {{ $warehouses->firstItem() ?? 0 }}–{{ $warehouses->lastItem() ?? 0 }} dari {{ $warehouses->total() }} data</p></div></div>
    <div class="table-responsive"><table class="table inventory-table"><thead><tr><th>No.</th><th>Kode</th><th>Nama &amp; Fungsi Gudang</th><th>Hierarki</th><th>Alamat</th><th class="text-center">Jenis Barang (SKU)</th><th class="text-end">Total Kuantitas</th><th class="text-end">Aktivitas Mutasi</th><th>Status</th><th class="text-end">Aksi</th></tr></thead><tbody>
    @forelse($warehouses as $index => $warehouse)
        <tr>
            <td class="text-muted text-nowrap">{{ $warehouses->firstItem() + $index }}</td>
            <td class="text-nowrap"><x-ui.badge variant="primary">{{ $warehouse->kode_gudang }}</x-ui.badge></td>
            <td style="white-space: normal; min-width: 200px;">
                <strong class="d-block" style="white-space: normal;">{{ $warehouse->nama_gudang }}</strong>
                @if($warehouse->keterangan)<small class="d-block text-muted text-truncate" style="max-width: 220px;" title="{{ $warehouse->keterangan }}">{{ $warehouse->keterangan }}</small>@endif
            </td>
            <td class="text-nowrap"><x-ui.badge :variant="$warehouse->typeBadgeVariant()">{{ $warehouse->typeLabel() }}</x-ui.badge></td>
            <td style="white-space: normal;"><span class="d-block text-wrap" style="white-space: normal; min-width: 200px; max-width: 260px; line-height: 1.4;">{{ $warehouse->alamat ?: '—' }}</span></td>
            <td class="text-center text-nowrap">{{ number_format($warehouse->warehouse_stocks_count, 0, ',', '.') }}</td>
            <td class="text-end text-nowrap">{{ number_format($warehouse->total_stok ?? 0, 0, ',', '.') }}</td>
            <td class="text-end text-nowrap">
                <span>{{ number_format($warehouse->total_transactions_count ?? 0, 0, ',', '.') }} tx</span>
                <small class="d-block text-muted">{{ number_format($warehouse->transfer_transactions_count ?? 0, 0, ',', '.') }} transfer</small>
            </td>
            <td class="text-nowrap"><x-ui.badge :variant="$warehouse->is_active ? 'success' : 'secondary'">{{ $warehouse->is_active ? 'Aktif' : 'Nonaktif' }}</x-ui.badge></td>
            <td class="text-nowrap"><div class="table-actions justify-content-end"><x-ui.button :href="route('warehouses.show', $warehouse)" variant="outline-primary" size="sm" icon="ti-eye">Detail</x-ui.button>@can('manage-barang')<x-ui.button :href="route('warehouses.edit', $warehouse)" variant="outline-secondary" size="sm" icon="ti-pencil">Edit</x-ui.button><form action="{{ route('warehouses.destroy', $warehouse) }}" method="POST" onsubmit="return confirm('Hapus gudang {{ addslashes($warehouse->nama_gudang) }}? Data stok dan transaksi tidak akan dihapus.')">@csrf @method('DELETE')<x-ui.button type="submit" variant="outline-danger" size="sm" icon="ti-trash">Hapus</x-ui.button></form>@endcan</div></td>
        </tr>
    @empty
        <tr><td colspan="10"><x-ui.empty-state icon="ti-home" title="Gudang tidak ditemukan" description="Belum ada gudang atau tidak ada data yang sesuai dengan pencarian.">@if(request()->filled('search') || request()->filled('tipe_gudang'))<x-ui.button :href="route('warehouses.index')" variant="outline-primary">Reset Pencarian</x-ui.button>@endif</x-ui.empty-state></td></tr>
    @endforelse
    </tbody></table></div>
    @if($warehouses->hasPages())<div class="pagination-wrap">{{ $warehouses->onEachSide(1)->links() }}</div>@endif
</x-ui.card>
@endsection
