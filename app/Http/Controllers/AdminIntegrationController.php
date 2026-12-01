<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreApiTokenRequest;
use App\Http\Requests\StoreWebhookEndpointRequest;
use App\Http\Requests\UpdateWebhookEndpointRequest;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Services\PurchaseOrderWebhookService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

class AdminIntegrationController extends Controller
{
    public function index(Request $request): View
    {
        $activeTab = $request->string('tab')->toString() === 'tokens' ? 'tokens' : 'webhooks';

        $endpoints = WebhookEndpoint::query()
            ->withCount('deliveries')
            ->latest('id')
            ->get();

        $deliveryFilters = [
            'status' => $request->string('status')->toString(),
            'event' => $request->string('event')->toString(),
            'search' => $request->string('search')->toString(),
        ];

        $deliveries = WebhookDelivery::query()
            ->with(['endpoint:id,name', 'purchaseOrder:id,nomor_po'])
            ->filter($deliveryFilters)
            ->latest('id')
            ->paginate(15, ['*'], 'deliveries_page')
            ->withQueryString();

        $deliveryStats = [
            'total' => WebhookDelivery::query()->count(),
            'pending' => WebhookDelivery::query()->where('status', WebhookDelivery::STATUS_PENDING)->count(),
            'retrying' => WebhookDelivery::query()->where('status', WebhookDelivery::STATUS_RETRYING)->count(),
            'succeeded' => WebhookDelivery::query()->where('status', WebhookDelivery::STATUS_SUCCEEDED)->count(),
            'failed' => WebhookDelivery::query()->where('status', WebhookDelivery::STATUS_FAILED)->count(),
        ];

        $availableDeliveryEvents = WebhookDelivery::query()
            ->select('event')
            ->distinct()
            ->orderBy('event')
            ->pluck('event')
            ->all();

        $envWebhook = [
            'url' => trim((string) config('services.webhooks.purchase_order.url', '')),
            'has_secret' => (string) config('services.webhooks.purchase_order.secret', '') !== '',
            'timeout' => (int) config('services.webhooks.purchase_order.timeout', 5),
            'events' => (array) config('services.webhooks.purchase_order.events', []),
            'queue' => (string) config('services.webhooks.purchase_order.queue', 'default'),
        ];

        $tokens = PersonalAccessToken::query()
            ->with('tokenable')
            ->latest('id')
            ->paginate(15, ['*'], 'tokens_page')
            ->withQueryString();

        $users = User::query()
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role']);

        $sanctumExpirationMinutes = is_numeric(config('sanctum.expiration')) && (int) config('sanctum.expiration') > 0
            ? (int) config('sanctum.expiration')
            : null;

        $expiredTokensCount = PersonalAccessToken::query()
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->count();

        return view('admin.integrations.index', [
            'activeTab' => $activeTab,
            'endpoints' => $endpoints,
            'deliveries' => $deliveries,
            'deliveryFilters' => $deliveryFilters,
            'deliveryStats' => $deliveryStats,
            'availableDeliveryEvents' => $availableDeliveryEvents,
            'envWebhook' => $envWebhook,
            'tokens' => $tokens,
            'users' => $users,
            'roleAbilities' => User::ROLE_API_ABILITIES,
            'sanctumExpirationMinutes' => $sanctumExpirationMinutes,
            'expiredTokensCount' => $expiredTokensCount,
        ]);
    }

    public function storeWebhook(StoreWebhookEndpointRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        WebhookEndpoint::create([
            'name' => trim((string) $validated['name']),
            'url' => trim((string) $validated['url']),
            'secret' => ($validated['secret'] ?? '') !== '' ? (string) $validated['secret'] : null,
            'events' => array_values($validated['events']),
            'timeout_seconds' => (int) $validated['timeout_seconds'],
            'max_attempts' => (int) $validated['max_attempts'],
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
            'description' => isset($validated['description']) ? trim((string) $validated['description']) : null,
            'created_by' => $request->user()?->id,
        ]);

        return redirect()
            ->route('admin.integrations.index', ['tab' => 'webhooks'])
            ->with('success', 'Endpoint webhook berhasil ditambahkan.');
    }

    public function updateWebhook(
        UpdateWebhookEndpointRequest $request,
        WebhookEndpoint $webhookEndpoint,
    ): RedirectResponse {
        $validated = $request->validated();

        $attributes = [
            'name' => trim((string) $validated['name']),
            'url' => trim((string) $validated['url']),
            'events' => array_values($validated['events']),
            'timeout_seconds' => (int) $validated['timeout_seconds'],
            'max_attempts' => (int) $validated['max_attempts'],
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $webhookEndpoint->is_active,
            'description' => isset($validated['description']) ? trim((string) $validated['description']) : null,
        ];

        if ($request->boolean('clear_secret')) {
            $attributes['secret'] = null;
        } elseif (($validated['secret'] ?? '') !== '') {
            $attributes['secret'] = (string) $validated['secret'];
        }

        $webhookEndpoint->update($attributes);

        return redirect()
            ->route('admin.integrations.index', ['tab' => 'webhooks'])
            ->with('success', "Endpoint webhook \"{$webhookEndpoint->name}\" berhasil diperbarui.");
    }

    public function toggleWebhook(WebhookEndpoint $webhookEndpoint): RedirectResponse
    {
        $webhookEndpoint->update(['is_active' => ! $webhookEndpoint->is_active]);
        $statusText = $webhookEndpoint->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()
            ->route('admin.integrations.index', ['tab' => 'webhooks'])
            ->with('success', "Endpoint webhook \"{$webhookEndpoint->name}\" berhasil {$statusText}.");
    }

    public function destroyWebhook(WebhookEndpoint $webhookEndpoint): RedirectResponse
    {
        $name = $webhookEndpoint->name;
        $webhookEndpoint->delete();

        return redirect()
            ->route('admin.integrations.index', ['tab' => 'webhooks'])
            ->with('success', "Endpoint webhook \"{$name}\" berhasil dihapus.");
    }

    public function testWebhook(
        WebhookEndpoint $webhookEndpoint,
        Request $request,
        PurchaseOrderWebhookService $webhookService,
    ): RedirectResponse {
        $delivery = $webhookService->sendTestWebhook($webhookEndpoint, $request->user());

        $flashType = $delivery->status === WebhookDelivery::STATUS_SUCCEEDED ? 'success' : 'warning';
        $message = $delivery->status === WebhookDelivery::STATUS_SUCCEEDED
            ? "Uji ping ke \"{$webhookEndpoint->name}\" berhasil (HTTP {$delivery->http_status} · {$delivery->duration_ms} ms)."
            : "Uji ping ke \"{$webhookEndpoint->name}\" gagal: ".($delivery->error_message ?: 'tidak ada respons 2xx.');

        return redirect()
            ->route('admin.integrations.index', ['tab' => 'webhooks'])
            ->with($flashType, $message);
    }

    public function testEnvWebhook(
        Request $request,
        PurchaseOrderWebhookService $webhookService,
    ): RedirectResponse {
        $delivery = $webhookService->sendEnvTestWebhook($request->user());

        if ($delivery === null) {
            return redirect()
                ->route('admin.integrations.index', ['tab' => 'webhooks'])
                ->with('error', 'WEBHOOK_PO_URL pada konfigurasi lingkungan belum diisi.');
        }

        $flashType = $delivery->status === WebhookDelivery::STATUS_SUCCEEDED ? 'success' : 'warning';
        $message = $delivery->status === WebhookDelivery::STATUS_SUCCEEDED
            ? "Uji ping ke webhook bawaan (.env) berhasil (HTTP {$delivery->http_status} · {$delivery->duration_ms} ms)."
            : 'Uji ping ke webhook bawaan (.env) gagal: '.($delivery->error_message ?: 'tidak ada respons 2xx.');

        return redirect()
            ->route('admin.integrations.index', ['tab' => 'webhooks'])
            ->with($flashType, $message);
    }

    public function retryDelivery(
        WebhookDelivery $webhookDelivery,
        PurchaseOrderWebhookService $webhookService,
    ): RedirectResponse {
        if ($webhookDelivery->status === WebhookDelivery::STATUS_SUCCEEDED) {
            return redirect()
                ->route('admin.integrations.index', ['tab' => 'webhooks'])
                ->with('info', 'Pengiriman webhook ini sudah berstatus terkirim.');
        }

        $updated = $webhookService->retryDelivery($webhookDelivery);
        $message = $updated->status === WebhookDelivery::STATUS_SUCCEEDED
            ? "Pengiriman ulang {$updated->delivery_uuid} berhasil (HTTP {$updated->http_status})."
            : "Pengiriman ulang {$updated->delivery_uuid} telah dijadwalkan ke antrean.";

        return redirect()
            ->route('admin.integrations.index', ['tab' => 'webhooks'])
            ->with($updated->status === WebhookDelivery::STATUS_SUCCEEDED ? 'success' : 'info', $message);
    }

    public function storeToken(StoreApiTokenRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $targetUser = User::findOrFail((int) $validated['user_id']);
        $abilities = $targetUser->resolveApiAbilities($validated['abilities']);

        $expiresInDays = isset($validated['expires_in_days']) && $validated['expires_in_days'] !== null
            ? (int) $validated['expires_in_days']
            : null;
        $configMinutes = is_numeric(config('sanctum.expiration')) && (int) config('sanctum.expiration') > 0
            ? (int) config('sanctum.expiration')
            : null;

        $expiresAt = $expiresInDays !== null
            ? now()->addDays($expiresInDays)
            : ($configMinutes !== null ? now()->addMinutes($configMinutes) : null);

        $newToken = DB::transaction(fn () => $targetUser->createToken(
            trim((string) $validated['token_name']),
            $abilities,
            $expiresAt,
        ));

        return redirect()
            ->route('admin.integrations.index', ['tab' => 'tokens'])
            ->with('success', "Token API \"{$newToken->accessToken->name}\" berhasil diterbitkan untuk {$targetUser->name}.")
            ->with('generated_api_token', [
                'plain_text_token' => $newToken->plainTextToken,
                'name' => $newToken->accessToken->name,
                'user_name' => $targetUser->name,
                'user_email' => $targetUser->email,
                'role' => $targetUser->role,
                'abilities' => $abilities,
                'expires_at' => $newToken->accessToken->expires_at
                    ? $newToken->accessToken->expires_at->timezone(config('app.display_timezone'))->format('d/m/Y H:i').' WIB'
                    : null,
            ]);
    }

    public function revokeToken(int $token): RedirectResponse
    {
        $accessToken = PersonalAccessToken::findOrFail($token);
        $tokenName = $accessToken->name;
        $accessToken->delete();

        return redirect()
            ->route('admin.integrations.index', ['tab' => 'tokens'])
            ->with('success', "Token API \"{$tokenName}\" berhasil dicabut.");
    }

    public function pruneExpiredTokens(): RedirectResponse
    {
        $deleted = PersonalAccessToken::query()
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->delete();

        return redirect()
            ->route('admin.integrations.index', ['tab' => 'tokens'])
            ->with('success', "{$deleted} token API kedaluwarsa berhasil dibersihkan.");
    }
}
