@php
    $eventLabels = \App\Models\WebhookEndpoint::EVENT_LABELS;
    $oldEvents = old('events', ['approved', 'completed']);
    if (! is_array($oldEvents)) {
        $oldEvents = ['approved', 'completed'];
    }
@endphp

<div class="stats-grid mb-4">
    <x-ui.card class="stat-card stat-info">
        <div class="stat-icon"><i class="ti-rss-alt"></i></div>
        <p>Total Pengiriman Webhook</p>
        <strong>{{ number_format($deliveryStats['total'], 0, ',', '.') }}</strong>
        <small>{{ $endpoints->where('is_active', true)->count() }} endpoint aktif di database</small>
    </x-ui.card>
    <x-ui.card class="stat-card stat-success">
        <div class="stat-icon"><i class="ti-check-box"></i></div>
        <p>Berhasil Terkirim (2xx)</p>
        <strong>{{ number_format($deliveryStats['succeeded'], 0, ',', '.') }}</strong>
        <small>Terverifikasi dengan tanda tangan HMAC-SHA256</small>
    </x-ui.card>
    <x-ui.card class="stat-card stat-warning">
        <div class="stat-icon"><i class="ti-reload"></i></div>
        <p>Menunggu Antrean / Retry</p>
        <strong>{{ number_format($deliveryStats['pending'] + $deliveryStats['retrying'], 0, ',', '.') }}</strong>
        <small>Backoff: 10 dtk → 60 dtk → 300 dtk</small>
    </x-ui.card>
    <x-ui.card class="stat-card {{ $deliveryStats['failed'] > 0 ? 'stat-danger' : '' }}">
        <div class="stat-icon"><i class="ti-alert"></i></div>
        <p>Gagal Permanen</p>
        <strong>{{ number_format($deliveryStats['failed'], 0, ',', '.') }}</strong>
        <small>Dapat dikirim ulang manual dari log di bawah</small>
    </x-ui.card>
</div>

<x-ui.card class="mb-4">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h2 class="h6 fw-bold mb-1">Konfigurasi Webhook Bawaan Lingkungan (<code>.env</code>)</h2>
            @if($envWebhook['url'] !== '')
                <p class="small text-muted mb-0">
                    URL aktif: <code>{{ $envWebhook['url'] }}</code> ·
                    Secret HMAC: <strong>{{ $envWebhook['has_secret'] ? 'Terpasang' : 'Kosong' }}</strong> ·
                    Event: <code>{{ implode(', ', $envWebhook['events']) }}</code> ·
                    Queue: <code>{{ $envWebhook['queue'] }}</code>
                </p>
            @else
                <p class="small text-muted mb-0">
                    <code>WEBHOOK_PO_URL</code> belum diatur di <code>.env</code>. Anda tetap dapat mendaftarkan endpoint webhook langsung melalui formulir di bawah ini.
                </p>
            @endif
        </div>
        @if($envWebhook['url'] !== '')
            <form action="{{ route('admin.integrations.webhooks.test-env') }}" method="POST" class="d-inline">
                @csrf
                <x-ui.button type="submit" size="sm" variant="outline-primary" icon="ti-bolt">Uji Ping (.env)</x-ui.button>
            </form>
        @endif
    </div>
</x-ui.card>

<div class="row g-4 mb-4">
    <div class="col-xl-5">
        <x-ui.card class="h-100">
            <h2 class="h5 fw-bold mb-1">Tambah Endpoint Webhook</h2>
            <p class="text-muted small mb-3">Daftarkan URL penerima notifikasi perubahan status Purchase Order bertanda tangan HMAC-SHA256.</p>

            <form action="{{ route('admin.integrations.webhooks.store') }}" method="POST" id="webhook-create-form">
                @csrf
                <div class="form-group mb-3">
                    <label class="form-label fw-semibold" for="webhook-name">Nama Integrasi <span class="text-danger">*</span></label>
                    <input type="text" class="form-control @error('name') is-invalid @enderror" id="webhook-name" name="name" value="{{ old('name') }}" placeholder="Contoh: ERP Akuntansi Pusat" maxlength="120" required>
                </div>

                <div class="form-group mb-3">
                    <label class="form-label fw-semibold" for="webhook-url">URL Tujuan (HTTP/HTTPS) <span class="text-danger">*</span></label>
                    <input type="url" class="form-control @error('url') is-invalid @enderror" id="webhook-url" name="url" value="{{ old('url') }}" placeholder="https://erp.perusahaan.id/hooks/logistikku-po" maxlength="2048" required>
                    <small class="text-muted">Hanya URL HTTP/HTTPS publik yang diizinkan (alamat localhost, IP privat, dan metadata cloud diblokir oleh proteksi SSRF).</small>
                </div>

                <div class="form-group mb-3">
                    <label class="form-label fw-semibold" for="webhook-secret">Signing Secret (HMAC-SHA256)</label>
                    <input type="password" class="form-control @error('secret') is-invalid @enderror" id="webhook-secret" name="secret" autocomplete="new-password" placeholder="Opsional — disimpan terenkripsi">
                    <small class="text-muted">Header <code>X-LogistikKu-Signature</code> dihitung dari <code>timestamp.payload</code> menggunakan secret ini.</small>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label fw-semibold" for="webhook-timeout">Timeout (detik)</label>
                        <input type="number" class="form-control" id="webhook-timeout" name="timeout_seconds" value="{{ old('timeout_seconds', 5) }}" min="1" max="30" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold" for="webhook-max-attempts">Maks. Percobaan</label>
                        <input type="number" class="form-control" id="webhook-max-attempts" name="max_attempts" value="{{ old('max_attempts', 4) }}" min="1" max="10" required>
                    </div>
                </div>

                <div class="form-group mb-3">
                    <span class="form-label fw-semibold d-block mb-1">Event Status PO Pemicu <span class="text-danger">*</span></span>
                    <div class="border rounded p-2 bg-light">
                        @foreach($eventLabels as $eventKey => $eventLabel)
                            <div class="form-check mb-1">
                                <input class="form-check-input"
                                       type="checkbox"
                                       name="events[]"
                                       value="{{ $eventKey }}"
                                       id="create-event-{{ $eventKey === '*' ? 'all' : $eventKey }}"
                                       @checked(in_array($eventKey, $oldEvents, true))>
                                <label class="form-check-label small" for="create-event-{{ $eventKey === '*' ? 'all' : $eventKey }}">
                                    {{ $eventLabel }}
                                </label>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="form-group mb-3">
                    <label class="form-label fw-semibold" for="webhook-description">Catatan / Deskripsi</label>
                    <textarea class="form-control" id="webhook-description" name="description" rows="2" maxlength="500" placeholder="Keterangan sistem penerima atau kontak PIC...">{{ old('description') }}</textarea>
                </div>

                <div class="form-check form-switch mb-3">
                    <input type="hidden" name="is_active" value="0">
                    <input class="form-check-input" type="checkbox" role="switch" id="webhook-active" name="is_active" value="1" @checked((bool) old('is_active', true))>
                    <label class="form-check-label" for="webhook-active">Aktifkan endpoint segera</label>
                </div>

                <x-ui.button type="submit" icon="ti-plus" class="w-100">Simpan Endpoint Webhook</x-ui.button>
            </form>
        </x-ui.card>
    </div>

    <div class="col-xl-7">
        <x-ui.card class="h-100">
            <div class="table-heading mb-3">
                <div>
                    <h2 class="h5 fw-bold mb-0">Daftar Endpoint Webhook Terdaftar</h2>
                    <p class="text-muted small mb-0">{{ $endpoints->count() }} endpoint tersimpan · Secret dienkripsi di database</p>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle" id="webhook-endpoints-table">
                    <thead>
                        <tr>
                            <th>Endpoint</th>
                            <th>Event</th>
                            <th>Status &amp; Terakhir</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($endpoints as $endpoint)
                            <tr data-endpoint-id="{{ $endpoint->id }}">
                                <td>
                                    <strong>{{ $endpoint->name }}</strong>
                                    <div class="small text-muted text-break"><code>{{ $endpoint->url }}</code></div>
                                    <div class="small text-muted mt-1">
                                        Timeout {{ $endpoint->timeout_seconds }} dtk · Maks {{ $endpoint->max_attempts }}x ·
                                        Secret: <strong>{{ $endpoint->hasSecret() ? 'Terpasang' : 'Tidak ada' }}</strong> ·
                                        {{ $endpoint->deliveries_count }} log
                                    </div>
                                </td>
                                <td>
                                    <div class="d-flex flex-wrap gap-1">
                                        @foreach(($endpoint->events ?? []) as $ev)
                                            <x-ui.badge variant="info">{{ $ev }}</x-ui.badge>
                                        @endforeach
                                    </div>
                                </td>
                                <td>
                                    <x-ui.badge :variant="$endpoint->is_active ? 'success' : 'secondary'">
                                        {{ $endpoint->is_active ? 'Aktif' : 'Nonaktif' }}
                                    </x-ui.badge>
                                    @if($endpoint->last_triggered_at)
                                        <div class="small text-muted mt-1">
                                            HTTP {{ $endpoint->last_status_code ?? 'ERR' }} ·
                                            {{ $endpoint->last_triggered_at->timezone(config('app.display_timezone'))->format('d/m H:i') }}
                                        </div>
                                    @endif
                                </td>
                                <td class="text-end">
                                    <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                        <form action="{{ route('admin.integrations.webhooks.test', $endpoint) }}" method="POST" class="d-inline">
                                            @csrf
                                            <x-ui.button type="submit" size="sm" variant="outline-primary" title="Kirim uji ping sekarang">Uji</x-ui.button>
                                        </form>
                                        <button type="button"
                                                class="btn btn-sm btn-outline-secondary btn-edit-webhook"
                                                data-bs-toggle="modal"
                                                data-bs-target="#editWebhookModal"
                                                data-toggle="modal"
                                                data-target="#editWebhookModal"
                                                data-update-url="{{ route('admin.integrations.webhooks.update', $endpoint) }}"
                                                data-name="{{ $endpoint->name }}"
                                                data-url="{{ $endpoint->url }}"
                                                data-timeout="{{ $endpoint->timeout_seconds }}"
                                                data-max-attempts="{{ $endpoint->max_attempts }}"
                                                data-events='@json($endpoint->events ?? [])'
                                                data-description="{{ $endpoint->description }}"
                                                data-is-active="{{ $endpoint->is_active ? '1' : '0' }}">
                                            Edit
                                        </button>
                                        <form action="{{ route('admin.integrations.webhooks.toggle', $endpoint) }}" method="POST" class="d-inline">
                                            @csrf
                                            @method('PATCH')
                                            <x-ui.button type="submit" size="sm" :variant="$endpoint->is_active ? 'outline-warning' : 'outline-success'">
                                                {{ $endpoint->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                            </x-ui.button>
                                        </form>
                                        <form action="{{ route('admin.integrations.webhooks.destroy', $endpoint) }}" method="POST" class="d-inline">
                                            @csrf
                                            @method('DELETE')
                                            <x-ui.button type="submit" size="sm" variant="outline-danger">Hapus</x-ui.button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4">
                                    <x-ui.empty-state compact icon="ti-rss-alt" title="Belum ada endpoint webhook" description="Tambahkan endpoint di panel kiri untuk mulai menerima event Purchase Order secara asinkron." />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-ui.card>
    </div>
</div>

<x-ui.card>
    <div class="table-heading d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <h2 class="h5 fw-bold mb-0">Riwayat Pengiriman Webhook (<code>webhook_deliveries</code>)</h2>
            <p class="text-muted small mb-0">Menampilkan {{ $deliveries->firstItem() ?? 0 }}–{{ $deliveries->lastItem() ?? 0 }} dari {{ $deliveries->total() }} pengiriman</p>
        </div>

        <form method="GET" action="{{ route('admin.integrations.index') }}" class="d-flex flex-wrap gap-2 align-items-center">
            <input type="hidden" name="tab" value="webhooks">
            <input type="search" name="search" class="form-control form-control-sm" style="width: 210px;" placeholder="Cari UUID / URL / event..." value="{{ $deliveryFilters['search'] ?? '' }}">
            <select name="status" class="form-select form-select-sm" style="width: 165px;">
                <option value="">Semua Status</option>
                @foreach(\App\Models\WebhookDelivery::STATUSES as $st)
                    <option value="{{ $st }}" @selected(($deliveryFilters['status'] ?? '') === $st)>{{ ucfirst($st) }}</option>
                @endforeach
            </select>
            <select name="event" class="form-select form-select-sm" style="width: 195px;">
                <option value="">Semua Event</option>
                @foreach($availableDeliveryEvents as $ev)
                    <option value="{{ $ev }}" @selected(($deliveryFilters['event'] ?? '') === $ev)>{{ $ev }}</option>
                @endforeach
            </select>
            <x-ui.button type="submit" size="sm">Filter</x-ui.button>
            <x-ui.button :href="route('admin.integrations.index', ['tab' => 'webhooks'])" size="sm" variant="outline-secondary">Reset</x-ui.button>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle" id="webhook-deliveries-table">
            <thead>
                <tr>
                    <th>Waktu &amp; Delivery UUID</th>
                    <th>Event &amp; Referensi PO</th>
                    <th>Target URL</th>
                    <th>Status &amp; Percobaan</th>
                    <th>HTTP &amp; Latensi</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($deliveries as $delivery)
                    <tr>
                        <td class="text-nowrap">
                            <div>{{ $delivery->created_at?->timezone(config('app.display_timezone'))->format('d/m/Y H:i:s') }} WIB</div>
                            <small class="text-muted"><code>{{ $delivery->delivery_uuid }}</code></small>
                        </td>
                        <td>
                            <x-ui.badge variant="primary">{{ $delivery->event }}</x-ui.badge>
                            @if($delivery->purchaseOrder)
                                <div class="small mt-1">
                                    <a href="{{ route('purchase-orders.show', $delivery->purchaseOrder) }}">{{ $delivery->purchaseOrder->nomor_po }}</a>
                                </div>
                            @endif
                        </td>
                        <td>
                            @if($delivery->endpoint)
                                <strong class="d-block small">{{ $delivery->endpoint->name }}</strong>
                            @else
                                <span class="badge bg-light text-dark border small">Konfigurasi .env</span>
                            @endif
                            <small class="text-muted text-break"><code>{{ $delivery->target_url }}</code></small>
                        </td>
                        <td>
                            <x-ui.badge :variant="$delivery->statusVariant()">{{ $delivery->statusLabel() }}</x-ui.badge>
                            <div class="small text-muted mt-1">
                                Percobaan {{ $delivery->attempts }} / {{ $delivery->max_attempts }}
                                @if($delivery->next_retry_at && $delivery->status === \App\Models\WebhookDelivery::STATUS_RETRYING)
                                    · Retry {{ $delivery->next_retry_at->timezone(config('app.display_timezone'))->format('H:i:s') }}
                                @endif
                            </div>
                        </td>
                        <td class="text-nowrap">
                            <strong>{{ $delivery->http_status ? 'HTTP '.$delivery->http_status : '—' }}</strong>
                            <div class="small text-muted">{{ $delivery->duration_ms !== null ? $delivery->duration_ms.' ms' : '—' }}</div>
                        </td>
                        <td class="text-end">
                            <div class="d-inline-flex gap-1 align-items-center">
                                @if($delivery->canRetry())
                                    <form action="{{ route('admin.integrations.deliveries.retry', $delivery) }}" method="POST" class="d-inline">
                                        @csrf
                                        <x-ui.button type="submit" size="sm" variant="outline-warning">Kirim Ulang</x-ui.button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                    <tr class="bg-light">
                        <td colspan="6" class="py-1 px-3">
                            <details>
                                <summary class="small text-muted cursor-pointer">
                                    Lihat detail payload &amp; respons
                                    @if($delivery->error_message)
                                        · <span class="text-danger">{{ \Illuminate\Support\Str::limit($delivery->error_message, 90) }}</span>
                                    @endif
                                </summary>
                                <div class="row g-2 mt-2 pb-2">
                                    <div class="col-md-6">
                                        <div class="small fw-semibold mb-1">Payload JSON</div>
                                        <pre class="bg-white border rounded p-2 small mb-0" style="max-height: 180px; overflow: auto;">{{ json_encode($delivery->payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="small fw-semibold mb-1">Respons / Galat</div>
                                        <pre class="bg-white border rounded p-2 small mb-0" style="max-height: 180px; overflow: auto;">{{ $delivery->error_message ? "Error: {$delivery->error_message}\n\n" : '' }}{{ $delivery->response_body ?: '(Tidak ada isi respons)' }}</pre>
                                    </div>
                                </div>
                            </details>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6">
                            <x-ui.empty-state compact icon="ti-clipboard" title="Belum ada log pengiriman webhook" description="Setiap transisi status PO yang memicu webhook akan tercatat otomatis di tabel ini." />
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($deliveries->hasPages())
        <div class="d-flex justify-content-center mt-3">{{ $deliveries->links() }}</div>
    @endif
</x-ui.card>

{{-- Modal Edit Endpoint Webhook --}}
<div class="modal fade" id="editWebhookModal" tabindex="-1" aria-labelledby="editWebhookModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" id="edit-webhook-form">
                @csrf
                @method('PUT')
                <div class="modal-header">
                    <h3 class="modal-title fs-5" id="editWebhookModalLabel">Ubah Endpoint Webhook</h3>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" data-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="form-group mb-3">
                        <label class="form-label fw-semibold" for="edit-webhook-name">Nama Integrasi <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="edit-webhook-name" name="name" maxlength="120" required>
                    </div>
                    <div class="form-group mb-3">
                        <label class="form-label fw-semibold" for="edit-webhook-url">URL Tujuan <span class="text-danger">*</span></label>
                        <input type="url" class="form-control" id="edit-webhook-url" name="url" maxlength="2048" required>
                    </div>
                    <div class="form-group mb-3">
                        <label class="form-label fw-semibold" for="edit-webhook-secret">Signing Secret Baru (opsional)</label>
                        <input type="password" class="form-control" id="edit-webhook-secret" name="secret" autocomplete="new-password" placeholder="Kosongkan untuk mempertahankan secret lama">
                        <div class="form-check mt-1">
                            <input class="form-check-input" type="checkbox" id="edit-webhook-clear-secret" name="clear_secret" value="1">
                            <label class="form-check-label small" for="edit-webhook-clear-secret">Hapus signing secret</label>
                        </div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label fw-semibold" for="edit-webhook-timeout">Timeout (detik)</label>
                            <input type="number" class="form-control" id="edit-webhook-timeout" name="timeout_seconds" min="1" max="30" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold" for="edit-webhook-max-attempts">Maks. Percobaan</label>
                            <input type="number" class="form-control" id="edit-webhook-max-attempts" name="max_attempts" min="1" max="10" required>
                        </div>
                    </div>
                    <div class="form-group mb-3">
                        <span class="form-label fw-semibold d-block mb-1">Event Pemicu</span>
                        <div class="border rounded p-2 bg-light">
                            @foreach($eventLabels as $eventKey => $eventLabel)
                                <div class="form-check mb-1">
                                    <input class="form-check-input edit-webhook-event-cb" type="checkbox" name="events[]" value="{{ $eventKey }}" id="edit-event-{{ $eventKey === '*' ? 'all' : $eventKey }}">
                                    <label class="form-check-label small" for="edit-event-{{ $eventKey === '*' ? 'all' : $eventKey }}">{{ $eventLabel }}</label>
                                </div>
                            @endforeach
                        </div>
                    </div>
                    <div class="form-group mb-3">
                        <label class="form-label fw-semibold" for="edit-webhook-description">Deskripsi</label>
                        <textarea class="form-control" id="edit-webhook-description" name="description" rows="2" maxlength="500"></textarea>
                    </div>
                    <div class="form-check form-switch">
                        <input type="hidden" name="is_active" value="0">
                        <input class="form-check-input" type="checkbox" role="switch" id="edit-webhook-active" name="is_active" value="1">
                        <label class="form-check-label" for="edit-webhook-active">Endpoint Aktif</label>
                    </div>
                </div>
                <div class="modal-footer">
                    <x-ui.button variant="light" data-bs-dismiss="modal" data-dismiss="modal">Batal</x-ui.button>
                    <x-ui.button type="submit">Simpan Perubahan</x-ui.button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const editForm = document.getElementById('edit-webhook-form');
    if (!editForm) return;

    document.querySelectorAll('.btn-edit-webhook').forEach(function (button) {
        button.addEventListener('click', function () {
            editForm.setAttribute('action', button.dataset.updateUrl || '');
            document.getElementById('edit-webhook-name').value = button.dataset.name || '';
            document.getElementById('edit-webhook-url').value = button.dataset.url || '';
            document.getElementById('edit-webhook-timeout').value = button.dataset.timeout || '5';
            document.getElementById('edit-webhook-max-attempts').value = button.dataset.maxAttempts || '4';
            document.getElementById('edit-webhook-description').value = button.dataset.description || '';
            document.getElementById('edit-webhook-secret').value = '';
            document.getElementById('edit-webhook-clear-secret').checked = false;
            document.getElementById('edit-webhook-active').checked = button.dataset.isActive === '1';

            let events = [];
            try {
                events = JSON.parse(button.dataset.events || '[]');
            } catch (_) {
                events = [];
            }

            document.querySelectorAll('.edit-webhook-event-cb').forEach(function (cb) {
                cb.checked = events.includes(cb.value);
            });
        });
    });
});
</script>
@endpush
