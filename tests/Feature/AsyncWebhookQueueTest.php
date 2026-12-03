<?php

namespace Tests\Feature;

use App\Enums\PurchaseOrderStatus;
use App\Jobs\SendPurchaseOrderWebhook;
use App\Models\Barang;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Services\PurchaseOrderService;
use App\Services\PurchaseOrderWebhookService;
use Illuminate\Contracts\Queue\Job as QueueJobContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\TestCase;

class AsyncWebhookQueueTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    private User $manager;

    private Supplier $supplier;

    private Warehouse $warehouse;

    private Barang $barang;

    protected function setUp(): void
    {
        parent::setUp();

        $this->staff = User::factory()->create(['role' => 'staff']);
        $this->manager = User::factory()->create(['role' => 'manager']);

        $this->supplier = Supplier::create([
            'kode_supplier' => 'SUP-Q-01',
            'nama_supplier' => 'PT Mitra Queue Webhook',
            'is_active' => true,
        ]);

        $this->warehouse = Warehouse::create([
            'kode_gudang' => 'GDG-Q-01',
            'nama_gudang' => 'Gudang Queue Utama',
            'is_active' => true,
        ]);

        $this->barang = Barang::create([
            'supplier_id' => $this->supplier->id,
            'kode_barang' => 'BRG-Q-001',
            'nama_barang' => 'Scanner Async Queue',
            'kategori' => 'Elektronik',
            'stok' => 0,
            'harga_beli' => 1000000,
            'satuan' => 'Unit',
            'lokasi' => 'Rak Q-01',
        ]);
    }

    public function test_po_transition_enqueues_async_webhook_job_without_blocking_http_request(): void
    {
        Queue::fake();
        Http::fake();

        $endpoint = WebhookEndpoint::create([
            'name' => 'ERP Listener Async',
            'url' => 'https://erp.async.test/hooks/po',
            'secret' => 'async-secret-key',
            'events' => ['approved'],
            'timeout_seconds' => 5,
            'max_attempts' => 4,
            'is_active' => true,
        ]);

        config(['services.webhooks.purchase_order.queue' => 'webhooks']);

        $service = app(PurchaseOrderService::class);
        $po = $service->createPO([
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'tanggal_pesan' => '2026-11-30',
            'items' => [['barang_id' => $this->barang->id, 'jumlah_pesan' => 2, 'harga_satuan' => 1000000]],
        ], $this->staff);

        $po = $service->submitPO($po, $this->staff);
        Queue::assertNothingPushed();

        $po = $service->approvePO($po, $this->manager);
        $this->assertSame(PurchaseOrderStatus::APPROVED, $po->status);

        Http::assertNothingSent();

        $delivery = WebhookDelivery::query()->where('purchase_order_id', $po->id)->firstOrFail();
        $this->assertSame($endpoint->id, $delivery->webhook_endpoint_id);
        $this->assertSame('purchase_order.approved', $delivery->event);
        $this->assertSame(WebhookDelivery::STATUS_PENDING, $delivery->status);
        $this->assertSame(0, $delivery->attempts);

        Queue::assertPushedOn('webhooks', SendPurchaseOrderWebhook::class, function (SendPurchaseOrderWebhook $job) use ($delivery): bool {
            return $job->deliveryId === $delivery->id
                && $job->backoff() === [10, 60, 300];
        });
    }

    public function test_failed_async_job_applies_exponential_backoff_and_marks_failed_after_max_attempts(): void
    {
        $endpoint = WebhookEndpoint::create([
            'name' => 'ERP Flaky Endpoint',
            'url' => 'https://flaky.async.test/hooks/po',
            'secret' => 'flaky-secret',
            'events' => ['approved'],
            'timeout_seconds' => 3,
            'max_attempts' => 4,
            'is_active' => true,
        ]);

        $delivery = WebhookDelivery::create([
            'delivery_uuid' => '11111111-2222-4333-8444-555555555555',
            'webhook_endpoint_id' => $endpoint->id,
            'event' => 'purchase_order.approved',
            'target_url' => $endpoint->url,
            'status' => WebhookDelivery::STATUS_PENDING,
            'attempts' => 0,
            'max_attempts' => 4,
            'payload' => ['event' => 'purchase_order.approved', 'delivery_id' => '11111111-2222-4333-8444-555555555555'],
        ]);

        Http::fake([
            $endpoint->url => Http::response(['error' => 'upstream timeout'], 503),
        ]);

        $webhookService = app(PurchaseOrderWebhookService::class);

        // Attempt 1 -> delay 10s, Attempt 2 -> delay 60s, Attempt 3 -> delay 300s
        foreach ([1 => 10, 2 => 60, 3 => 300] as $expectedAttempt => $expectedDelay) {
            $queueJob = Mockery::mock(QueueJobContract::class);
            $queueJob->shouldReceive('getConnectionName')->andReturn('database');
            $queueJob->shouldReceive('release')->once()->with($expectedDelay);

            $job = new SendPurchaseOrderWebhook($delivery->id);
            $job->setJob($queueJob);
            $job->handle($webhookService);

            $delivery->refresh();
            $this->assertSame($expectedAttempt, $delivery->attempts);
            $this->assertSame(WebhookDelivery::STATUS_RETRYING, $delivery->status);
            $this->assertSame(503, $delivery->http_status);
            $this->assertNotNull($delivery->next_retry_at);
        }

        // Attempt 4 (max_attempts=4) -> fails job & marks STATUS_FAILED
        $finalQueueJob = Mockery::mock(QueueJobContract::class);
        $finalQueueJob->shouldReceive('getConnectionName')->andReturn('database');
        $finalQueueJob->shouldReceive('fail')->once();

        $finalJob = new SendPurchaseOrderWebhook($delivery->id);
        $finalJob->setJob($finalQueueJob);
        $finalJob->handle($webhookService);

        $delivery->refresh();
        $this->assertSame(4, $delivery->attempts);
        $this->assertSame(WebhookDelivery::STATUS_FAILED, $delivery->status);
        $this->assertNull($delivery->next_retry_at);
    }

    public function test_multiple_active_endpoints_receive_signed_deliveries_while_inactive_and_duplicate_env_are_skipped(): void
    {
        $urlA = 'https://erp-a.async.test/hooks';
        $urlB = 'https://erp-b.async.test/hooks';
        $urlInactive = 'https://erp-off.async.test/hooks';

        WebhookEndpoint::create([
            'name' => 'Endpoint A',
            'url' => $urlA,
            'secret' => 'secret-a',
            'events' => ['approved', 'completed'],
            'timeout_seconds' => 5,
            'max_attempts' => 3,
            'is_active' => true,
        ]);

        WebhookEndpoint::create([
            'name' => 'Endpoint B',
            'url' => $urlB,
            'secret' => 'secret-b',
            'events' => ['approved'],
            'timeout_seconds' => 5,
            'max_attempts' => 3,
            'is_active' => true,
        ]);

        WebhookEndpoint::create([
            'name' => 'Endpoint Inactive',
            'url' => $urlInactive,
            'secret' => 'secret-off',
            'events' => ['*'],
            'timeout_seconds' => 5,
            'max_attempts' => 3,
            'is_active' => false,
        ]);

        // Set env URL identik dengan Endpoint A -> tidak boleh dikirim dua kali
        config([
            'services.webhooks.purchase_order.url' => $urlA,
            'services.webhooks.purchase_order.secret' => 'env-secret',
            'services.webhooks.purchase_order.events' => ['approved'],
        ]);

        Http::fake([
            $urlA => Http::response(['ok' => true], 200),
            $urlB => Http::response(['ok' => true], 202),
        ]);

        $service = app(PurchaseOrderService::class);
        $po = $service->createPO([
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'tanggal_pesan' => '2026-11-30',
            'items' => [['barang_id' => $this->barang->id, 'jumlah_pesan' => 1, 'harga_satuan' => 1000000]],
        ], $this->staff);
        $po = $service->submitPO($po, $this->staff);
        $service->approvePO($po, $this->manager);

        Http::assertSentCount(2);
        Http::assertNotSent(fn (ClientRequest $request): bool => $request->url() === $urlInactive);

        $this->assertDatabaseCount('webhook_deliveries', 2);
        $this->assertSame(
            2,
            WebhookDelivery::where('status', WebhookDelivery::STATUS_SUCCEEDED)->count(),
        );
    }
}
