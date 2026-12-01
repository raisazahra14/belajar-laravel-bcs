@extends('layouts.skydash')
@section('content')
<x-ui.breadcrumb :items="[['label' => 'Gudang', 'url' => route('warehouses.index')], ['label' => $warehouse->nama_gudang]]" />
<x-ui.page-header title="Detail Gudang" description="Informasi profil operasional, stok barang aktif, dan riwayat mutasi gudang."><div class="page-actions"><x-ui.button :href="route('warehouses.index')" variant="outline-secondary" icon="ti-arrow-left">Kembali</x-ui.button>@can('manage-barang')<x-ui.button :href="route('warehouses.edit', $warehouse)" icon="ti-pencil">Edit Gudang</x-ui.button>@endcan</div></x-ui.page-header>
@if(session('success'))<x-ui.alert type="success" dismissible>{{ session('success') }}</x-ui.alert>@endif

<div class="stats-grid mb-4">
    <x-ui.card class="stat-card stat-info">
        <div class="stat-icon"><i class="ti-package"></i></div>
        <p>Total Jenis Barang</p>
        <strong>{{ number_format($totalJenisBarang, 0, ',', '.') }}</strong>
        <small>SKU aktif dengan stok lebih dari 0</small>
    </x-ui.card>
    <x-ui.card class="stat-card stat-success">
        <div class="stat-icon"><i class="ti-layers"></i></div>
        <p>Total Kuantitas</p>
        <strong>{{ number_format($totalKuantitas, 0, ',', '.') }}</strong>
        <small>Jumlah stok aktif tersimpan</small>
    </x-ui.card>
    <x-ui.card class="stat-card stat-primary">
        <div class="stat-icon"><i class="ti-exchange-vertical"></i></div>
        <p>Aktivitas Mutasi</p>
        <strong>{{ number_format($txSummary['total'], 0, ',', '.') }}</strong>
        <small>{{ number_format($txSummary['masuk'], 0, ',', '.') }} masuk · {{ number_format($txSummary['keluar'], 0, ',', '.') }} keluar · {{ number_format($txSummary['transfer'], 0, ',', '.') }} transfer</small>
    </x-ui.card>
    <x-ui.card class="stat-card {{ $lowStockCount > 0 ? 'stat-warning' : 'stat-info' }}">
        <div class="stat-icon"><i class="ti-alert"></i></div>
        <p>Stok Menipis</p>
        <strong>{{ number_format($lowStockCount, 0, ',', '.') }}</strong>
        <small>{{ number_format($txSummary['po_count'], 0, ',', '.') }} Purchase Order terkait</small>
    </x-ui.card>
</div>

<x-ui.card class="mb-4">
    <div class="row">
        <div class="col-md-3 mb-3"><p class="detail-label">Kode Gudang</p><p class="detail-value"><x-ui.badge variant="primary">{{ $warehouse->kode_gudang }}</x-ui.badge></p></div>
        <div class="col-md-3 mb-3"><p class="detail-label">Nama Gudang</p><p class="detail-value">{{ $warehouse->nama_gudang }}</p></div>
        <div class="col-md-3 mb-3"><p class="detail-label">Hierarki / Tipe Gudang</p><p class="detail-value"><x-ui.badge :variant="$warehouse->typeBadgeVariant()">{{ $warehouse->typeLabel() }}</x-ui.badge></p></div>
        <div class="col-md-3 mb-3"><p class="detail-label">Status</p><p class="detail-value"><x-ui.badge :variant="$warehouse->is_active ? 'success' : 'secondary'">{{ $warehouse->is_active ? 'Aktif' : 'Nonaktif' }}</x-ui.badge></p></div>
        <div class="col-md-6"><p class="detail-label">Alamat</p><p class="detail-value text-preline">{{ $warehouse->alamat ?: '—' }}</p></div>
        <div class="col-md-6"><p class="detail-label">Fungsi &amp; Keterangan Operasional</p><p class="detail-value text-preline">{{ $warehouse->keterangan ?: '—' }}</p></div>
    </div>
</x-ui.card>

<x-ui.card class="mb-4">
    <div class="table-heading"><div><h2>Stok Gudang</h2><p>Menampilkan {{ $stocks->firstItem() ?? 0 }}–{{ $stocks->lastItem() ?? 0 }} dari {{ $stocks->total() }} SKU aktif tersimpan</p></div></div>
    <div class="table-responsive"><table class="table inventory-table"><thead><tr><th>Kode Barang</th><th>Nama Barang</th><th>Kategori</th><th>Lokasi / Rak</th><th class="text-end">Stok</th><th class="text-end">Stok Minimum</th><th>Status</th></tr></thead><tbody>
    @forelse($stocks as $stock)
        @php($whLoc = collect([$stock->zone, $stock->rack_location, $stock->bin_code])->filter()->implode(' / '))
        <tr>
            <td class="text-nowrap">@if($stock->barang)<a href="/barang/{{ $stock->barang->id }}">{{ $stock->barang->kode_barang }}</a>@else — @endif</td>
            <td style="white-space: normal; min-width: 180px;"><span class="d-block text-wrap" style="white-space: normal; line-height: 1.4;">{{ $stock->barang?->nama_barang ?: 'Barang tidak tersedia' }}</span></td>
            <td class="text-nowrap">@if($stock->barang)<x-ui.badge variant="info">{{ $stock->barang->kategori }}</x-ui.badge>@else — @endif</td>
            <td style="white-space: normal; min-width: 170px;"><span class="d-block text-wrap" style="white-space: normal; line-height: 1.4;">{{ $whLoc ?: '—' }}</span></td>
            <td class="text-end text-nowrap">{{ number_format($stock->stok, 0, ',', '.') }} {{ $stock->barang?->satuan }}</td>
            <td class="text-end text-nowrap">{{ number_format($stock->stok_minimum, 0, ',', '.') }} {{ $stock->barang?->satuan }}</td>
            <td class="text-nowrap"><x-ui.badge :variant="$stock->stok <= $stock->stok_minimum ? 'danger' : 'success'">{{ $stock->stok <= $stock->stok_minimum ? 'Menipis' : 'Aman' }}</x-ui.badge></td>
        </tr>
    @empty
        <tr><td colspan="7"><x-ui.empty-state icon="ti-package" title="Belum ada stok" description="Belum ada stok barang yang tercatat di gudang ini." /></td></tr>
    @endforelse
    </tbody></table></div>
    @if($stocks->hasPages())<div class="pagination-wrap">{{ $stocks->onEachSide(1)->links() }}</div>@endif
</x-ui.card>

<x-ui.card>
    <div class="table-heading">
        <div><h2>Riwayat Mutasi &amp; Transaksi Terakhir</h2><p>10 transaksi masuk, keluar, dan transfer antar-gudang terbaru.</p></div>
        @can('view-stock-reports')<x-ui.button :href="route('stock-mutations.index')" variant="outline-primary" size="sm" icon="ti-list">Lihat Semua Mutasi</x-ui.button>@endcan
    </div>
    <div class="table-responsive"><table class="table inventory-table"><thead><tr><th>Waktu</th><th>Barang</th><th>Jenis</th><th>Tipe Mutasi</th><th class="text-end">Jumlah</th><th>Referensi</th><th>Keterangan</th></tr></thead><tbody>
    @forelse($recentTransactions as $tx)
        <tr>
            <td class="text-muted text-nowrap">{{ ($tx->document_date ?? $tx->created_at)?->format('d/m/Y') ?? '—' }}</td>
            <td style="white-space: normal; min-width: 180px;">
                @if($tx->barang)
                    <a class="text-nowrap" href="/barang/{{ $tx->barang->id }}">{{ $tx->barang->kode_barang }}</a>
                    <small class="d-block text-muted text-wrap" style="white-space: normal; line-height: 1.35;">{{ $tx->barang->nama_barang }}</small>
                @else
                    <span class="text-muted">Barang terhapus</span>
                @endif
            </td>
            <td class="text-nowrap"><x-ui.badge :variant="$tx->jenis === 'masuk' ? 'success' : 'danger'">{{ ucfirst($tx->jenis) }}</x-ui.badge></td>
            <td class="text-nowrap">
                @php($mutationVariant = $tx->mutation_type === \App\Models\StokTransaction::MUTATION_TRANSFER ? 'info' : ($tx->mutation_type === \App\Models\StokTransaction::MUTATION_REVERSAL ? 'warning' : 'secondary'))
                <x-ui.badge :variant="$mutationVariant">{{ ucfirst($tx->mutation_type) }}</x-ui.badge>
            </td>
            <td class="text-end text-nowrap">{{ number_format($tx->jumlah, 0, ',', '.') }} {{ $tx->barang?->satuan }}</td>
            <td class="text-nowrap">{{ $tx->reference_number ?: ($tx->reference_type ?: '—') }}</td>
            <td style="white-space: normal;"><span class="d-block text-wrap" style="white-space: normal; min-width: 200px; max-width: 300px; line-height: 1.4;">{{ $tx->keterangan ?: '—' }}</span></td>
        </tr>
    @empty
        <tr><td colspan="7"><x-ui.empty-state icon="ti-exchange-vertical" title="Belum ada transaksi" description="Belum ada riwayat transaksi masuk, keluar, atau transfer pada gudang ini." /></td></tr>
    @endforelse
    </tbody></table></div>
</x-ui.card>
@endsection
