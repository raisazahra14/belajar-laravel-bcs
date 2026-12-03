@extends('layouts.skydash')

@section('content')
<x-ui.page-header
    title="Pusat Integrasi &amp; API"
    description="Kelola endpoint outbound webhook Purchase Order, pantau antrean &amp; log pengiriman asinkron, serta terbitkan token akses Sanctum ber-scope per role."
>
    <div class="page-actions d-flex flex-wrap gap-2">
        <x-ui.button :href="route('docs.api')" target="_blank" rel="noopener" variant="outline-primary" icon="ti-book">Swagger UI</x-ui.button>
        <x-ui.button :href="route('system-health.index')" variant="outline-secondary" icon="ti-pulse">Kesehatan Sistem</x-ui.button>
    </div>
</x-ui.page-header>

@if(session('success'))
    <x-ui.alert type="success" dismissible class="mb-3">{{ session('success') }}</x-ui.alert>
@endif

@if(session('warning'))
    <x-ui.alert type="warning" dismissible class="mb-3">{{ session('warning') }}</x-ui.alert>
@endif

@if(session('error'))
    <x-ui.alert type="danger" dismissible class="mb-3">{{ session('error') }}</x-ui.alert>
@endif

@if(session('info'))
    <x-ui.alert type="info" dismissible class="mb-3">{{ session('info') }}</x-ui.alert>
@endif

@if($errors->any())
    <x-ui.alert type="danger" dismissible class="mb-3">
        <strong>Validasi gagal:</strong> {{ $errors->first() }}
    </x-ui.alert>
@endif

<div class="d-flex flex-wrap gap-2 mb-4" role="tablist" aria-label="Pilih bagian integrasi">
    <a href="{{ route('admin.integrations.index', ['tab' => 'webhooks']) }}"
       class="btn {{ $activeTab === 'webhooks' ? 'btn-primary' : 'btn-outline-primary' }}"
       role="tab"
       aria-selected="{{ $activeTab === 'webhooks' ? 'true' : 'false' }}"
       data-integration-tab="webhooks">
        <i class="ti-rss-alt me-1" aria-hidden="true"></i> Outbound Webhooks &amp; Log Pengiriman
        <span class="badge {{ $activeTab === 'webhooks' ? 'bg-white text-primary' : 'bg-primary text-white' }} ms-1">{{ $endpoints->count() }}</span>
    </a>
    <a href="{{ route('admin.integrations.index', ['tab' => 'tokens']) }}"
       class="btn {{ $activeTab === 'tokens' ? 'btn-primary' : 'btn-outline-primary' }}"
       role="tab"
       aria-selected="{{ $activeTab === 'tokens' ? 'true' : 'false' }}"
       data-integration-tab="tokens">
        <i class="ti-key me-1" aria-hidden="true"></i> API Token Manager (Sanctum)
        <span class="badge {{ $activeTab === 'tokens' ? 'bg-white text-primary' : 'bg-primary text-white' }} ms-1">{{ $tokens->total() }}</span>
    </a>
</div>

@if($activeTab === 'tokens')
    @include('admin.integrations.partials.tokens-tab')
@else
    @include('admin.integrations.partials.webhooks-tab')
@endif
@endsection
