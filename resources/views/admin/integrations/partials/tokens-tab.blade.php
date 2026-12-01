@php
    $generatedToken = session('generated_api_token');
    $selectedUserId = (int) old('user_id', $users->first()?->id ?? 0);
    $allDistinctAbilities = collect($roleAbilities)->flatten()->unique()->values()->all();
@endphp

@if(is_array($generatedToken) && !empty($generatedToken['plain_text_token']))
    <div class="alert alert-success border border-success mb-4" role="alert" id="generated-api-token-banner">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
            <div>
                <h2 class="h6 fw-bold mb-1"><i class="ti-key me-1"></i> Token API Baru Berhasil Diterbitkan</h2>
                <p class="small mb-0">
                    Salin token berikut sekarang. Demi keamanan, token plaintext hanya ditampilkan <strong>satu kali</strong> ini untuk
                    <strong>{{ $generatedToken['user_name'] }}</strong> (<code>{{ $generatedToken['role'] }}</code>).
                </p>
            </div>
            <button type="button" class="btn btn-sm btn-success" id="copy-generated-token-btn" data-token="{{ $generatedToken['plain_text_token'] }}">
                <i class="ti-files me-1"></i> Salin Bearer Token
            </button>
        </div>
        <div class="p-2 bg-white border rounded">
            <code class="text-break user-select-all" id="generated-token-value">{{ $generatedToken['plain_text_token'] }}</code>
        </div>
        <div class="small text-muted mt-2">
            Nama: <strong>{{ $generatedToken['name'] }}</strong> ·
            Scopes: <code>{{ implode(', ', $generatedToken['abilities'] ?? []) }}</code> ·
            Kedaluwarsa: <strong>{{ $generatedToken['expires_at'] ?: 'Mengikuti kebijakan server' }}</strong>
        </div>
    </div>
@endif

<div class="row g-4 mb-4">
    <div class="col-xl-5">
        <x-ui.card class="h-100">
            <h2 class="h5 fw-bold mb-1">Terbitkan API Token Baru</h2>
            <p class="text-muted small mb-3">
                Terbitkan token Laravel Sanctum ber-scope untuk aplikasi kasir (POS), scanner gudang, atau ERP tanpa perlu perintah cURL/Postman.
            </p>

            @if($sanctumExpirationMinutes !== null)
                <x-ui.alert type="info" class="small py-2 mb-3">
                    Kebijakan server (<code>SANCTUM_TOKEN_EXPIRATION</code>) membatasi masa pakai maksimal token pada <strong>{{ number_format($sanctumExpirationMinutes, 0, ',', '.') }} menit</strong> sejak dibuat.
                </x-ui.alert>
            @endif

            <form action="{{ route('admin.integrations.tokens.store') }}" method="POST" id="api-token-create-form">
                @csrf
                <div class="form-group mb-3">
                    <label class="form-label fw-semibold" for="token-user-id">Pengguna Pemilik Token <span class="text-danger">*</span></label>
                    <select class="form-select @error('user_id') is-invalid @enderror" id="token-user-id" name="user_id" required>
                        @foreach($users as $userItem)
                            <option value="{{ $userItem->id }}"
                                    data-role="{{ $userItem->role }}"
                                    @selected($selectedUserId === $userItem->id)>
                                {{ $userItem->name }} ({{ ucfirst($userItem->role) }}) — {{ $userItem->email }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="form-group mb-3">
                    <label class="form-label fw-semibold" for="token-name">Nama Token / Perangkat <span class="text-danger">*</span></label>
                    <input type="text" class="form-control @error('token_name') is-invalid @enderror" id="token-name" name="token_name" value="{{ old('token_name') }}" placeholder="Contoh: handheld-scanner-gdg-a" maxlength="100" required>
                </div>

                <div class="form-group mb-3">
                    <label class="form-label fw-semibold" for="token-expires-days">Masa Berlaku (Hari, Opsional)</label>
                    <input type="number" class="form-control @error('expires_in_days') is-invalid @enderror" id="token-expires-days" name="expires_in_days" value="{{ old('expires_in_days') }}" min="1" max="365" placeholder="Kosongkan untuk default server">
                </div>

                <div class="form-group mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="form-label fw-semibold mb-0">Hak Akses Token (Abilities) <span class="text-danger">*</span></span>
                        <button type="button" class="btn btn-xs btn-outline-secondary" id="select-all-role-abilities">Pilih Semua Role Ini</button>
                    </div>
                    <div class="border rounded p-2 bg-light" id="token-abilities-container">
                        @foreach($allDistinctAbilities as $ability)
                            <div class="form-check mb-1 token-ability-item" data-ability="{{ $ability }}">
                                <input class="form-check-input token-ability-checkbox"
                                       type="checkbox"
                                       name="abilities[]"
                                       value="{{ $ability }}"
                                       id="token-ability-{{ str_replace(':', '-', $ability) }}"
                                       @checked(is_array(old('abilities')) ? in_array($ability, old('abilities'), true) : true)>
                                <label class="form-check-label small" for="token-ability-{{ str_replace(':', '-', $ability) }}">
                                    <code>{{ $ability }}</code>
                                </label>
                            </div>
                        @endforeach
                    </div>
                    <small class="text-muted">Sistem otomatis membatasi ability sesuai matriks RBAC role pengguna terpilih.</small>
                </div>

                <x-ui.button type="submit" icon="ti-key" class="w-100">Terbitkan Scoped Token</x-ui.button>
            </form>
        </x-ui.card>
    </div>

    <div class="col-xl-7">
        <x-ui.card class="h-100">
            <div class="table-heading d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                <div>
                    <h2 class="h5 fw-bold mb-0">Daftar Token API Aktif &amp; Kedaluwarsa</h2>
                    <p class="text-muted small mb-0">
                        {{ $tokens->total() }} token terdaftar
                        @if($expiredTokensCount > 0)
                            · <span class="text-warning">{{ $expiredTokensCount }} kedaluwarsa</span>
                        @endif
                    </p>
                </div>
                @if($expiredTokensCount > 0)
                    <form action="{{ route('admin.integrations.tokens.prune') }}" method="POST" class="d-inline">
                        @csrf
                        <x-ui.button type="submit" size="sm" variant="outline-warning" icon="ti-trash">
                            Bersihkan Kedaluwarsa ({{ $expiredTokensCount }})
                        </x-ui.button>
                    </form>
                @endif
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle" id="api-tokens-table">
                    <thead>
                        <tr>
                            <th>Nama Token</th>
                            <th>Pemilik</th>
                            <th>Abilities</th>
                            <th>Aktivitas &amp; Berlaku</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($tokens as $tokenItem)
                            @php
                                $owner = $tokenItem->tokenable;
                                $isExpired = $tokenItem->expires_at !== null && $tokenItem->expires_at->isPast();
                            @endphp
                            <tr data-token-id="{{ $tokenItem->id }}">
                                <td>
                                    <strong>{{ $tokenItem->name }}</strong>
                                    <div class="small text-muted">ID #{{ $tokenItem->id }}</div>
                                </td>
                                <td>
                                    @if($owner)
                                        <strong>{{ $owner->name }}</strong>
                                        <div class="small text-muted">{{ $owner->email }} · <span class="text-capitalize">{{ $owner->role ?? 'user' }}</span></div>
                                    @else
                                        <span class="text-muted">Pengguna terhapus</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="d-flex flex-wrap gap-1">
                                        @foreach(($tokenItem->abilities ?? ['*']) as $ab)
                                            <span class="badge bg-light text-dark border small"><code>{{ $ab }}</code></span>
                                        @endforeach
                                    </div>
                                </td>
                                <td class="small">
                                    <div>
                                        Dipakai: {{ $tokenItem->last_used_at ? $tokenItem->last_used_at->timezone(config('app.display_timezone'))->format('d/m/Y H:i') : 'Belum pernah' }}
                                    </div>
                                    <div>
                                        @if($tokenItem->expires_at)
                                            <x-ui.badge :variant="$isExpired ? 'danger' : 'success'">
                                                {{ $isExpired ? 'Kedaluwarsa' : 'Aktif' }}
                                            </x-ui.badge>
                                            <span class="text-muted">{{ $tokenItem->expires_at->timezone(config('app.display_timezone'))->format('d/m/Y H:i') }}</span>
                                        @else
                                            <x-ui.badge variant="info">Aktif (Tanpa batas)</x-ui.badge>
                                        @endif
                                    </div>
                                </td>
                                <td class="text-end">
                                    <form action="{{ route('admin.integrations.tokens.destroy', $tokenItem->id) }}" method="POST" class="d-inline">
                                        @csrf
                                        @method('DELETE')
                                        <x-ui.button type="submit" size="sm" variant="outline-danger">Cabut</x-ui.button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5">
                                    <x-ui.empty-state compact icon="ti-key" title="Belum ada API token" description="Terbitkan token pertama Anda di panel kiri untuk mengintegrasikan aplikasi eksternal dengan /api/v1." />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($tokens->hasPages())
                <div class="d-flex justify-content-center mt-3">{{ $tokens->links() }}</div>
            @endif
        </x-ui.card>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const roleAbilities = @json($roleAbilities);
    const userSelect = document.getElementById('token-user-id');
    const abilityItems = document.querySelectorAll('.token-ability-item');
    const selectAllBtn = document.getElementById('select-all-role-abilities');

    function syncAbilitiesForSelectedRole(checkAllowedByDefault) {
        if (!userSelect) return;
        const option = userSelect.options[userSelect.selectedIndex];
        const role = option ? option.dataset.role : 'staff';
        const allowed = roleAbilities[role] || [];

        abilityItems.forEach(function (item) {
            const ability = item.dataset.ability || '';
            const checkbox = item.querySelector('.token-ability-checkbox');
            const isAllowed = allowed.includes(ability);
            item.hidden = !isAllowed;
            if (checkbox) {
                checkbox.disabled = !isAllowed;
                if (!isAllowed) {
                    checkbox.checked = false;
                } else if (checkAllowedByDefault) {
                    checkbox.checked = true;
                }
            }
        });
    }

    if (userSelect) {
        syncAbilitiesForSelectedRole(false);
        userSelect.addEventListener('change', function () {
            syncAbilitiesForSelectedRole(true);
        });
    }

    if (selectAllBtn) {
        selectAllBtn.addEventListener('click', function () {
            syncAbilitiesForSelectedRole(true);
        });
    }

    const copyBtn = document.getElementById('copy-generated-token-btn');
    if (copyBtn) {
        copyBtn.addEventListener('click', async function () {
            const token = copyBtn.dataset.token || '';
            if (!token) return;
            try {
                await navigator.clipboard.writeText(token);
                copyBtn.innerHTML = '<i class="ti-check me-1"></i> Tersalin!';
            } catch (_) {
                const codeEl = document.getElementById('generated-token-value');
                if (codeEl && window.getSelection) {
                    const range = document.createRange();
                    range.selectNodeContents(codeEl);
                    const sel = window.getSelection();
                    sel.removeAllRanges();
                    sel.addRange(range);
                }
            }
        });
    }
});
</script>
@endpush
