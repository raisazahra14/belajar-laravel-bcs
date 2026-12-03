<?php

namespace App\Services;

use App\Enums\PurchaseOrderStatus;
use App\Http\Controllers\Controller;
use App\Jobs\SendPurchaseOrderWebhook;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class PurchaseOrderWebhookService
{
    public function __construct(private ?WebhookUrlSecurityService $urlSecurityService = null) {}

    /**
     * Jadwalkan pengiriman outbound webhook setelah transaksi database Purchase Order commit.
     *
     * @param  array<string, mixed>|null  $metadata
     */
    public function dispatchAfterCommit(
        PurchaseOrder $po,
        ?PurchaseOrderStatus $from,
        PurchaseOrderStatus $to,
        ?User $actor = null,
        ?string $reason = null,
        ?array $metadata = null,
    ): void {
        if ($from === $to || ! $this->shouldDispatchForStatus($to)) {
            return;
        }

        $poId = (int) $po->getKey();
        $snapshot = [
            'purchase_order_id' => $poId,
            'nomor_po' => (string) $po->nomor_po,
            'from_status' => $from?->value,
            'to_status' => $to->value,
            'total_biaya' => (float) $po->total_biaya,
            'supplier_id' => $po->supplier_id !== null ? (int) $po->supplier_id : null,
            'warehouse_id' => $po->warehouse_id !== null ? (int) $po->warehouse_id : null,
            'tanggal_pesan' => $po->tanggal_pesan?->format('Y-m-d'),
            'estimasi_tiba' => $po->estimasi_tiba?->format('Y-m-d'),
            'actor' => $actor !== null ? [
                'id' => (int) $actor->id,
                'name' => $actor->name,
                'role' => $actor->role,
            ] : null,
            'reason' => $reason,
            'metadata' => $metadata,
        ];

        DB::afterCommit(function () use ($poId, $snapshot, $to): void {
            $this->enqueueTransitionWebhooks($poId, $snapshot, $to);
        });
    }

    /**
     * Hitung tanda tangan HMAC-SHA256 kanonik untuk payload JSON webhook LogistikKu.
     */
    public static function computeSignature(string $payloadJson, string $secret, ?int $timestamp = null): string
    {
        $signingInput = $timestamp !== null
            ? "{$timestamp}.{$payloadJson}"
            : $payloadJson;

        return 'sha256='.hash_hmac('sha256', $signingInput, $secret);
    }

    /**
     * Verifikasi tanda tangan HMAC-SHA256 secara waktu-konstan (timing-attack safe).
     */
    public static function verifySignature(
        string $payloadJson,
        string $secret,
        string $signatureHeader,
        ?int $timestamp = null,
    ): bool {
        if ($secret === '' || $signatureHeader === '') {
            return false;
        }

        $expected = self::computeSignature($payloadJson, $secret, $timestamp);

        return hash_equals($expected, $signatureHeader);
    }

    /**
     * Periksa apakah ada target webhook aktif (database atau .env) untuk status tujuan.
     */
    public function shouldDispatchForStatus(PurchaseOrderStatus $to): bool
    {
        if ($this->envTargetMatchesStatus($to)) {
            return true;
        }

        return WebhookEndpoint::query()
            ->active()
            ->get(['id', 'events'])
            ->contains(fn (WebhookEndpoint $endpoint): bool => $endpoint->matchesEvent($to->value));
    }

    /**
     * Eksekusi pengiriman HTTP POST untuk satu record WebhookDelivery beserta pencatatan hasil & durasi.
     */
    public function deliver(WebhookDelivery $delivery): bool
    {
        $endpoint = $delivery->relationLoaded('endpoint')
            ? $delivery->endpoint
            : $delivery->endpoint()->first();

        $url = trim((string) ($endpoint?->url ?: $delivery->target_url));
        if ($url === '') {
            $delivery->update([
                'attempts' => (int) $delivery->attempts + 1,
                'status' => WebhookDelivery::STATUS_FAILED,
                'last_attempted_at' => now(),
                'error_message' => 'URL tujuan webhook kosong.',
            ]);

            return false;
        }

        $now = now();
        $nextAttempt = (int) $delivery->attempts + 1;

        $securityCheck = $this->urlSecurity()->validate($url);
        if (! $securityCheck['allowed']) {
            $reason = $this->truncateText($securityCheck['reason'] ?? 'URL webhook diblokir oleh proteksi SSRF.');

            $delivery->update([
                'status' => WebhookDelivery::STATUS_FAILED,
                'attempts' => $nextAttempt,
                'http_status' => null,
                'duration_ms' => 0,
                'response_body' => null,
                'error_message' => $reason,
                'last_attempted_at' => $now,
                'next_retry_at' => null,
            ]);

            $endpoint?->update([
                'last_triggered_at' => $now,
                'last_status_code' => null,
            ]);

            Log::warning('Pengiriman outbound webhook diblokir oleh proteksi SSRF.', [
                'event' => $delivery->event,
                'delivery_id' => $delivery->delivery_uuid,
                'target_url' => $url,
                'host' => $securityCheck['host'],
                'reason' => $reason,
            ]);

            return false;
        }

        $secret = $delivery->webhook_endpoint_id !== null
            ? (string) ($endpoint?->secret ?? '')
            : (string) config('services.webhooks.purchase_order.secret', '');
        $timeout = $endpoint !== null
            ? max(1, (int) $endpoint->timeout_seconds)
            : max(1, (int) config('services.webhooks.purchase_order.timeout', 5));

        $payload = is_array($delivery->payload) ? $delivery->payload : [];
        $payloadJson = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (! is_string($payloadJson)) {
            $delivery->update([
                'attempts' => $nextAttempt,
                'status' => WebhookDelivery::STATUS_FAILED,
                'last_attempted_at' => $now,
                'error_message' => 'Gagal melakukan serialisasi JSON payload webhook.',
            ]);

            return false;
        }

        $unixTimestamp = $now->timestamp;
        $headers = [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'User-Agent' => 'LogistikKu-Webhook/1.0',
            'X-API-Version' => Controller::API_VERSION,
            'X-LogistikKu-Event' => (string) $delivery->event,
            'X-LogistikKu-Delivery' => (string) $delivery->delivery_uuid,
            'X-LogistikKu-Timestamp' => (string) $unixTimestamp,
            'X-LogistikKu-Signature' => self::computeSignature($payloadJson, $secret, $unixTimestamp),
        ];

        $startedAt = microtime(true);

        try {
            $pendingRequest = Http::timeout($timeout)
                ->withHeaders($headers)
                ->withBody($payloadJson, 'application/json');

            if (! $this->urlSecurity()->allowsRedirects()) {
                $pendingRequest = $pendingRequest->withoutRedirecting();
            }

            $response = $pendingRequest->post($url);

            $durationMs = max(0, (int) round((microtime(true) - $startedAt) * 1000));
            $statusCode = $response->status();
            $bodySnippet = $this->truncateText($response->body());
            $completedAt = now();

            if ($response->successful()) {
                $delivery->update([
                    'status' => WebhookDelivery::STATUS_SUCCEEDED,
                    'attempts' => $nextAttempt,
                    'http_status' => $statusCode,
                    'duration_ms' => $durationMs,
                    'response_body' => $bodySnippet,
                    'error_message' => null,
                    'last_attempted_at' => $completedAt,
                    'next_retry_at' => null,
                    'delivered_at' => $completedAt,
                ]);

                $endpoint?->update([
                    'last_triggered_at' => $completedAt,
                    'last_status_code' => $statusCode,
                ]);

                return true;
            }

            if ($response->redirect() && ! $this->urlSecurity()->allowsRedirects()) {
                $delivery->update([
                    'status' => WebhookDelivery::STATUS_FAILED,
                    'attempts' => $nextAttempt,
                    'http_status' => $statusCode,
                    'duration_ms' => $durationMs,
                    'response_body' => $bodySnippet,
                    'error_message' => "Redirect HTTP {$statusCode} ditolak oleh proteksi SSRF outbound webhook.",
                    'last_attempted_at' => $completedAt,
                    'next_retry_at' => null,
                ]);

                $endpoint?->update([
                    'last_triggered_at' => $completedAt,
                    'last_status_code' => $statusCode,
                ]);

                Log::warning('Pengiriman outbound webhook Purchase Order ditolak karena mencoba redirect.', [
                    'event' => $delivery->event,
                    'delivery_id' => $delivery->delivery_uuid,
                    'nomor_po' => data_get($payload, 'data.nomor_po'),
                    'status_code' => $statusCode,
                    'location' => $response->header('Location'),
                    'attempt' => $nextAttempt,
                ]);

                return false;
            }

            $delivery->update([
                'attempts' => $nextAttempt,
                'http_status' => $statusCode,
                'duration_ms' => $durationMs,
                'response_body' => $bodySnippet,
                'error_message' => "Endpoint mengembalikan HTTP {$statusCode}.",
                'last_attempted_at' => $completedAt,
            ]);

            $endpoint?->update([
                'last_triggered_at' => $completedAt,
                'last_status_code' => $statusCode,
            ]);

            Log::warning('Pengiriman outbound webhook Purchase Order mengembalikan status non-2xx.', [
                'event' => $delivery->event,
                'delivery_id' => $delivery->delivery_uuid,
                'nomor_po' => data_get($payload, 'data.nomor_po'),
                'status_code' => $statusCode,
                'attempt' => $nextAttempt,
            ]);

            return false;
        } catch (Throwable $exception) {
            $durationMs = max(0, (int) round((microtime(true) - $startedAt) * 1000));
            $completedAt = now();

            $delivery->update([
                'attempts' => $nextAttempt,
                'http_status' => null,
                'duration_ms' => $durationMs,
                'response_body' => null,
                'error_message' => $this->truncateText($exception->getMessage()),
                'last_attempted_at' => $completedAt,
            ]);

            $endpoint?->update([
                'last_triggered_at' => $completedAt,
                'last_status_code' => null,
            ]);

            Log::warning('Pengiriman outbound webhook Purchase Order gagal dihubungi.', [
                'event' => $delivery->event,
                'delivery_id' => $delivery->delivery_uuid,
                'nomor_po' => data_get($payload, 'data.nomor_po'),
                'error' => $exception->getMessage(),
                'attempt' => $nextAttempt,
            ]);

            return false;
        }
    }

    private function urlSecurity(): WebhookUrlSecurityService
    {
        return $this->urlSecurityService ?? app(WebhookUrlSecurityService::class);
    }

    /**
     * Kirim uji ping webhook secara sinkron untuk endpoint terdaftar di database.
     */
    public function sendTestWebhook(WebhookEndpoint $endpoint, User $actor): WebhookDelivery
    {
        $delivery = $this->createDelivery(
            endpoint: $endpoint,
            targetUrl: $endpoint->url,
            purchaseOrderId: null,
            eventName: 'webhook.test',
            data: $this->testPayloadData($actor),
            maxAttempts: 1,
        );

        SendPurchaseOrderWebhook::dispatchSync($delivery->id);

        return $delivery->fresh() ?? $delivery;
    }

    /**
     * Kirim uji ping webhook secara sinkron untuk konfigurasi bawaan .env (WEBHOOK_PO_URL).
     */
    public function sendEnvTestWebhook(User $actor): ?WebhookDelivery
    {
        $url = trim((string) config('services.webhooks.purchase_order.url', ''));
        if ($url === '') {
            return null;
        }

        $delivery = $this->createDelivery(
            endpoint: null,
            targetUrl: $url,
            purchaseOrderId: null,
            eventName: 'webhook.test',
            data: $this->testPayloadData($actor),
            maxAttempts: 1,
        );

        SendPurchaseOrderWebhook::dispatchSync($delivery->id);

        return $delivery->fresh() ?? $delivery;
    }

    /**
     * Antrekan ulang pengiriman webhook yang gagal atau menunggu retry.
     */
    public function retryDelivery(WebhookDelivery $delivery): WebhookDelivery
    {
        $delivery->update([
            'status' => WebhookDelivery::STATUS_PENDING,
            'max_attempts' => max((int) $delivery->max_attempts, (int) $delivery->attempts + 1),
            'next_retry_at' => null,
            'error_message' => null,
        ]);

        SendPurchaseOrderWebhook::dispatch($delivery->id)->onQueue($this->queueName());

        return $delivery->fresh() ?? $delivery;
    }

    /**
     * Buat record WebhookDelivery dan antrekan job pengiriman asinkron untuk seluruh target cocok.
     *
     * @param  array<string, mixed>  $data
     */
    private function enqueueTransitionWebhooks(int $purchaseOrderId, array $data, PurchaseOrderStatus $to): void
    {
        $eventName = "purchase_order.{$to->value}";
        $endpoints = WebhookEndpoint::query()
            ->active()
            ->get()
            ->filter(fn (WebhookEndpoint $endpoint): bool => $endpoint->matchesEvent($to->value))
            ->values();

        $registeredUrls = $endpoints
            ->map(fn (WebhookEndpoint $endpoint): string => $this->normalizeUrl($endpoint->url))
            ->all();

        foreach ($endpoints as $endpoint) {
            try {
                $delivery = $this->createDelivery(
                    endpoint: $endpoint,
                    targetUrl: $endpoint->url,
                    purchaseOrderId: $purchaseOrderId,
                    eventName: $eventName,
                    data: $data,
                    maxAttempts: max(1, (int) $endpoint->max_attempts),
                );

                SendPurchaseOrderWebhook::dispatch($delivery->id)->onQueue($this->queueName());
            } catch (Throwable $exception) {
                Log::warning('Gagal menjadwalkan job webhook Purchase Order untuk endpoint.', [
                    'endpoint_id' => $endpoint->id,
                    'event' => $eventName,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        if ($this->envTargetMatchesStatus($to)) {
            $envUrl = trim((string) config('services.webhooks.purchase_order.url', ''));
            if (! in_array($this->normalizeUrl($envUrl), $registeredUrls, true)) {
                try {
                    $delivery = $this->createDelivery(
                        endpoint: null,
                        targetUrl: $envUrl,
                        purchaseOrderId: $purchaseOrderId,
                        eventName: $eventName,
                        data: $data,
                        maxAttempts: max(1, (int) config('services.webhooks.purchase_order.max_attempts', 4)),
                    );

                    SendPurchaseOrderWebhook::dispatch($delivery->id)->onQueue($this->queueName());
                } catch (Throwable $exception) {
                    Log::warning('Gagal menjadwalkan job webhook Purchase Order untuk URL bawaan env.', [
                        'event' => $eventName,
                        'error' => $exception->getMessage(),
                    ]);
                }
            }
        }
    }

    /** @param  array<string, mixed>  $data */
    private function createDelivery(
        ?WebhookEndpoint $endpoint,
        string $targetUrl,
        ?int $purchaseOrderId,
        string $eventName,
        array $data,
        int $maxAttempts,
    ): WebhookDelivery {
        $deliveryId = (string) Str::uuid();
        $payload = [
            'event' => $eventName,
            'delivery_id' => $deliveryId,
            'timestamp' => now()->toIso8601String(),
            'version' => Controller::API_VERSION,
            'data' => $data,
        ];

        return WebhookDelivery::create([
            'delivery_uuid' => $deliveryId,
            'webhook_endpoint_id' => $endpoint?->id,
            'purchase_order_id' => $purchaseOrderId,
            'event' => $eventName,
            'target_url' => $targetUrl,
            'status' => WebhookDelivery::STATUS_PENDING,
            'attempts' => 0,
            'max_attempts' => max(1, $maxAttempts),
            'payload' => $payload,
        ]);
    }

    private function envTargetMatchesStatus(PurchaseOrderStatus $to): bool
    {
        $url = trim((string) config('services.webhooks.purchase_order.url', ''));
        if ($url === '') {
            return false;
        }

        $configuredEvents = config('services.webhooks.purchase_order.events', ['approved', 'completed']);
        if (! is_array($configuredEvents) || $configuredEvents === []) {
            return false;
        }

        $normalized = array_map(
            static fn (mixed $event): string => strtolower(trim((string) $event)),
            $configuredEvents,
        );

        return in_array('*', $normalized, true) || in_array($to->value, $normalized, true);
    }

    private function queueName(): string
    {
        $queue = trim((string) config('services.webhooks.purchase_order.queue', 'default'));

        return $queue !== '' ? $queue : 'default';
    }

    private function normalizeUrl(string $url): string
    {
        return rtrim(strtolower(trim($url)), '/');
    }

    private function truncateText(?string $value, int $limit = 2000): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return mb_strlen($value) > $limit ? mb_substr($value, 0, $limit).'…' : $value;
    }

    /** @return array<string, mixed> */
    private function testPayloadData(User $actor): array
    {
        return [
            'message' => 'Uji koneksi outbound webhook LogistikKu berhasil dikirim.',
            'tested_at' => now()->toIso8601String(),
            'actor' => [
                'id' => (int) $actor->id,
                'name' => $actor->name,
                'role' => $actor->role,
            ],
        ];
    }
}
