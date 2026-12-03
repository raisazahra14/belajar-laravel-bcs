<?php

namespace Tests\Feature;

use App\Jobs\SendPurchaseOrderWebhook;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Services\PurchaseOrderWebhookService;
use App\Services\WebhookUrlSecurityService;
use Carbon\CarbonInterface;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\Job as QueueJobContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class WebhookSsrfProtectionAndPruningTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    }

    public function test_store_and_update_webhook_endpoints_block_all_ssrf_vectors_and_allow_valid_public_urls(): void
    {
        $blockedUrls = [
            'http://localhost/hook',
            'http://sub.localhost/hook',
            'http://127.0.0.1/hook',
            'http://127.0.0.5:8080/hook',
            'http://10.0.0.1/hook',
            'http://172.16.0.1/hook',
            'http://192.168.1.10/hook',
            'http://169.254.169.254/latest/meta-data/',
            'http://100.64.0.1/hook',
            'http://0.0.0.0/hook',
            'http://[::1]/hook',
            'http://[::ffff:127.0.0.1]/hook',
            'http://[fe80::1]/hook',
            'http://[fc00::1]/hook',
            'http://2130706433/hook',
            'http://0x7f000001/hook',
            'http://0177.0.0.1/hook',
            'http://127.1/hook',
            'http://metadata.google.internal/computeMetadata/v1/',
            'http://redis.internal/hook',
            'http://user:pass@erp.example.com/hook',
            'file:///etc/passwd',
        ];

        $securityService = app(WebhookUrlSecurityService::class);

        foreach ($blockedUrls as $blockedUrl) {
            $check = $securityService->validate($blockedUrl);
            $this->assertFalse($check['allowed'], "Security service seharusnya memblokir URL: {$blockedUrl}");

            $this->actingAs($this->admin)
                ->post(route('admin.integrations.webhooks.store'), [
                    'name' => 'SSRF Attempt',
                    'url' => $blockedUrl,
                    'events' => ['approved'],
                    'timeout_seconds' => 5,
                    'max_attempts' => 3,
                ])
                ->assertSessionHasErrors('url');
        }

        $this->assertDatabaseCount('webhook_endpoints', 0);

        // Pastikan URL publik valid (IP publik & domain eksternal) lolos saat store & update
        $this->actingAs($this->admin)
            ->post(route('admin.integrations.webhooks.store'), [
                'name' => 'Public IP Webhook',
                'url' => 'https://93.184.216.34/hooks/po',
                'events' => ['approved'],
                'timeout_seconds' => 5,
                'max_attempts' => 3,
            ])
            ->assertRedirect(route('admin.integrations.index', ['tab' => 'webhooks']))
            ->assertSessionHasNoErrors();

        $endpoint = WebhookEndpoint::firstOrFail();

        // Update dengan URL SSRF harus ditolak dan URL lama tetap utuh
        $this->actingAs($this->admin)
            ->put(route('admin.integrations.webhooks.update', $endpoint), [
                'name' => 'Public IP Webhook',
                'url' => 'http://169.254.169.254/latest/meta-data/',
                'events' => ['approved'],
                'timeout_seconds' => 5,
                'max_attempts' => 3,
            ])
            ->assertSessionHasErrors('url');

        $this->assertSame('https://93.184.216.34/hooks/po', $endpoint->fresh()->url);

        // Update dengan URL domain valid lolos
        $this->actingAs($this->admin)
            ->put(route('admin.integrations.webhooks.update', $endpoint), [
                'name' => 'Public Domain Webhook',
                'url' => 'https://erp.logistik.test/hooks/po',
                'events' => ['approved', 'completed'],
                'timeout_seconds' => 5,
                'max_attempts' => 3,
            ])
            ->assertRedirect(route('admin.integrations.index', ['tab' => 'webhooks']))
            ->assertSessionHasNoErrors();

        $this->assertSame('https://erp.logistik.test/hooks/po', $endpoint->fresh()->url);
    }

    public function test_dns_resolution_and_rebinding_protection_blocks_private_mixed_or_unresolved_hosts(): void
    {
        config([
            'services.webhooks.security.verify_dns' => true,
            'services.webhooks.security.require_dns_resolution' => true,
        ]);

        $dnsMap = [
            'rebind-loopback.example.com' => ['127.0.0.1'],
            'rebind-metadata.example.com' => ['169.254.169.254'],
            'rebind-ipv6.example.com' => ['::1'],
            'rebind-mixed.example.com' => ['93.184.216.34', '10.0.0.5'],
            'unresolved.example.com' => [],
            'safe-public.example.com' => ['93.184.216.34'],
        ];

        $this->app->instance(
            WebhookUrlSecurityService::class,
            new WebhookUrlSecurityService(static fn (string $host): array => $dnsMap[$host] ?? []),
        );

        foreach ([
            'https://rebind-loopback.example.com/hook',
            'https://rebind-metadata.example.com/hook',
            'https://rebind-ipv6.example.com/hook',
            'https://rebind-mixed.example.com/hook',
            'https://unresolved.example.com/hook',
        ] as $unsafeUrl) {
            $this->actingAs($this->admin)
                ->post(route('admin.integrations.webhooks.store'), [
                    'name' => 'DNS Unsafe Endpoint',
                    'url' => $unsafeUrl,
                    'events' => ['approved'],
                    'timeout_seconds' => 5,
                    'max_attempts' => 3,
                ])
                ->assertSessionHasErrors('url');
        }

        // Host yang meresolusi ke IP publik murni harus diterima dan berhasil dikirim
        $this->actingAs($this->admin)
            ->post(route('admin.integrations.webhooks.store'), [
                'name' => 'DNS Safe Endpoint',
                'url' => 'https://safe-public.example.com/hooks/po',
                'events' => ['approved'],
                'timeout_seconds' => 5,
                'max_attempts' => 3,
            ])
            ->assertRedirect(route('admin.integrations.index', ['tab' => 'webhooks']))
            ->assertSessionHasNoErrors();

        $endpoint = WebhookEndpoint::where('name', 'DNS Safe Endpoint')->firstOrFail();

        Http::fake([
            'https://safe-public.example.com/hooks/po' => Http::response(['ok' => true], 200),
        ]);

        $delivery = $this->createDelivery([
            'webhook_endpoint_id' => $endpoint->id,
            'target_url' => $endpoint->url,
        ]);

        $this->assertTrue(app(PurchaseOrderWebhookService::class)->deliver($delivery));
        Http::assertSentCount(1);
    }

    public function test_runtime_delivery_blocks_ssrf_and_dns_rebinding_permanently_without_retrying(): void
    {
        Http::fake();

        // 1. Skenario endpoint DB terlanjur mengarah ke metadata cloud
        $metadataEndpoint = WebhookEndpoint::create([
            'name' => 'Legacy Metadata Endpoint',
            'url' => 'http://169.254.169.254/latest/meta-data/',
            'events' => ['approved'],
            'timeout_seconds' => 5,
            'max_attempts' => 4,
            'is_active' => true,
        ]);

        $metadataDelivery = $this->createDelivery([
            'webhook_endpoint_id' => $metadataEndpoint->id,
            'target_url' => $metadataEndpoint->url,
            'max_attempts' => 4,
        ]);

        $queueJob = Mockery::mock(QueueJobContract::class);
        $queueJob->shouldReceive('getConnectionName')->andReturn('database');
        $queueJob->shouldNotReceive('release');
        $queueJob->shouldReceive('fail')->once();

        $job = new SendPurchaseOrderWebhook($metadataDelivery->id);
        $job->setJob($queueJob);
        $job->handle(app(PurchaseOrderWebhookService::class));

        $metadataDelivery->refresh();
        $this->assertSame(WebhookDelivery::STATUS_FAILED, $metadataDelivery->status);
        $this->assertSame(1, $metadataDelivery->attempts);
        $this->assertNull($metadataDelivery->next_retry_at);
        $this->assertNull($metadataDelivery->http_status);
        $this->assertStringContainsString('SSRF', (string) $metadataDelivery->error_message);
        Http::assertNothingSent();

        // 2. Skenario DNS rebinding saat worker mengeksekusi delivery
        config([
            'services.webhooks.security.verify_dns' => true,
            'services.webhooks.security.require_dns_resolution' => true,
        ]);

        $this->app->instance(
            WebhookUrlSecurityService::class,
            new WebhookUrlSecurityService(static fn (): array => ['10.10.0.5']),
        );

        $rebindEndpoint = WebhookEndpoint::create([
            'name' => 'Rebound Endpoint',
            'url' => 'https://erp.public.test/hooks/po',
            'events' => ['approved'],
            'timeout_seconds' => 5,
            'max_attempts' => 4,
            'is_active' => true,
        ]);

        $rebindDelivery = $this->createDelivery([
            'webhook_endpoint_id' => $rebindEndpoint->id,
            'target_url' => $rebindEndpoint->url,
            'max_attempts' => 4,
        ]);

        $rebindQueueJob = Mockery::mock(QueueJobContract::class);
        $rebindQueueJob->shouldReceive('getConnectionName')->andReturn('database');
        $rebindQueueJob->shouldNotReceive('release');
        $rebindQueueJob->shouldReceive('fail')->once();

        $rebindJob = new SendPurchaseOrderWebhook($rebindDelivery->id);
        $rebindJob->setJob($rebindQueueJob);
        $rebindJob->handle(app(PurchaseOrderWebhookService::class));

        $rebindDelivery->refresh();
        $this->assertSame(WebhookDelivery::STATUS_FAILED, $rebindDelivery->status);
        $this->assertNull($rebindDelivery->next_retry_at);
        $this->assertStringContainsString('10.10.0.5', (string) $rebindDelivery->error_message);
        Http::assertNothingSent();

        // 3. Skenario URL .env mengarah ke loopback
        config([
            'services.webhooks.purchase_order.url' => 'http://127.0.0.1:8080/internal',
        ]);

        $envDelivery = app(PurchaseOrderWebhookService::class)->sendEnvTestWebhook($this->admin);
        $this->assertNotNull($envDelivery);
        $this->assertSame(WebhookDelivery::STATUS_FAILED, $envDelivery->status);
        Http::assertNothingSent();
    }

    public function test_http_redirects_are_disabled_and_rejected_permanently_when_allow_redirects_is_false(): void
    {
        $capturedAllowRedirects = null;

        Http::fake(function (ClientRequest $request, array $options) use (&$capturedAllowRedirects) {
            $capturedAllowRedirects = $options['allow_redirects'] ?? null;

            return Http::response('Redirecting', 302, [
                'Location' => 'http://169.254.169.254/latest/meta-data/',
            ]);
        });

        $endpoint = WebhookEndpoint::create([
            'name' => 'Redirecting Partner Endpoint',
            'url' => 'https://partner.example.com/hooks/po',
            'events' => ['approved'],
            'timeout_seconds' => 5,
            'max_attempts' => 4,
            'is_active' => true,
        ]);

        $delivery = $this->createDelivery([
            'webhook_endpoint_id' => $endpoint->id,
            'target_url' => $endpoint->url,
            'max_attempts' => 4,
        ]);

        $queueJob = Mockery::mock(QueueJobContract::class);
        $queueJob->shouldReceive('getConnectionName')->andReturn('database');
        $queueJob->shouldNotReceive('release');
        $queueJob->shouldReceive('fail')->once();

        $job = new SendPurchaseOrderWebhook($delivery->id);
        $job->setJob($queueJob);
        $job->handle(app(PurchaseOrderWebhookService::class));

        $delivery->refresh();
        $this->assertFalse($capturedAllowRedirects);
        Http::assertSentCount(1);
        $this->assertSame(WebhookDelivery::STATUS_FAILED, $delivery->status);
        $this->assertSame(302, $delivery->http_status);
        $this->assertNull($delivery->next_retry_at);
        $this->assertStringContainsString('Redirect HTTP 302 ditolak', (string) $delivery->error_message);
    }

    public function test_configuration_override_flags_work_without_weakening_scheme_or_credential_guards(): void
    {
        $security = app(WebhookUrlSecurityService::class);

        // 1. allow_private_targets = true mengizinkan loopback lokal, tetapi tetap tolak user:pass@ dan skema non-http
        config(['services.webhooks.security.allow_private_targets' => true]);

        $this->assertTrue($security->validate('http://127.0.0.1:9000/hook')['allowed']);
        $this->assertFalse($security->validate('http://user:pass@127.0.0.1/hook')['allowed']);
        $this->assertFalse($security->validate('ftp://127.0.0.1/hook')['allowed']);

        // 2. allowed_hosts mengizinkan host spesifik, tetapi tetap blokir target internal lain
        config([
            'services.webhooks.security.allow_private_targets' => false,
            'services.webhooks.security.allowed_hosts' => ['host.docker.internal'],
        ]);

        $this->assertTrue($security->validate('http://host.docker.internal:8081/hook')['allowed']);
        $this->assertFalse($security->validate('http://169.254.169.254/latest/meta-data/')['allowed']);

        // 3. allow_redirects = true tidak memasang allow_redirects => false
        config(['services.webhooks.security.allow_redirects' => true]);
        $capturedAllowRedirectsOption = 'unset';

        Http::fake(function (ClientRequest $request, array $options) use (&$capturedAllowRedirectsOption) {
            $capturedAllowRedirectsOption = array_key_exists('allow_redirects', $options)
                ? $options['allow_redirects']
                : 'unset';

            return Http::response(['ok' => true], 200);
        });

        $delivery = $this->createDelivery([
            'target_url' => 'https://erp.example.com/hooks/po',
        ]);

        $this->assertTrue(app(PurchaseOrderWebhookService::class)->deliver($delivery));
        $this->assertNotFalse($capturedAllowRedirectsOption);
    }

    public function test_prune_webhook_deliveries_command_and_scheduler_respect_retention_and_options(): void
    {
        $oldSucceeded = $this->createDelivery([
            'status' => WebhookDelivery::STATUS_SUCCEEDED,
        ], now()->subDays(35));

        $oldFailed = $this->createDelivery([
            'status' => WebhookDelivery::STATUS_FAILED,
        ], now()->subDays(45));

        $oldPending = $this->createDelivery([
            'status' => WebhookDelivery::STATUS_PENDING,
        ], now()->subDays(40));

        $oldRetrying = $this->createDelivery([
            'status' => WebhookDelivery::STATUS_RETRYING,
        ], now()->subDays(40));

        $mediumSucceeded = $this->createDelivery([
            'status' => WebhookDelivery::STATUS_SUCCEEDED,
        ], now()->subDays(12));

        $freshSucceeded = $this->createDelivery([
            'status' => WebhookDelivery::STATUS_SUCCEEDED,
        ], now()->subDays(2));

        // 1. Dry-run tidak menghapus apa pun
        $this->artisan('webhooks:prune-deliveries', ['--dry-run' => true])
            ->expectsOutputToContain('[DRY RUN]')
            ->assertExitCode(0);
        $this->assertDatabaseCount('webhook_deliveries', 6);

        // 2. Input --days tidak valid harus gagal
        $this->artisan('webhooks:prune-deliveries', ['--days' => '0'])->assertExitCode(1);
        $this->artisan('webhooks:prune-deliveries', ['--days' => 'abc'])->assertExitCode(1);

        // 3. Default retensi 30 hari menghapus succeeded & failed >30 hari, mempertahankan pending/retrying & <30 hari
        $this->artisan('webhooks:prune-deliveries')
            ->expectsOutputToContain('2 log pengiriman webhook lama')
            ->assertExitCode(0);

        $this->assertDatabaseMissing('webhook_deliveries', ['id' => $oldSucceeded->id]);
        $this->assertDatabaseMissing('webhook_deliveries', ['id' => $oldFailed->id]);
        $this->assertDatabaseHas('webhook_deliveries', ['id' => $oldPending->id]);
        $this->assertDatabaseHas('webhook_deliveries', ['id' => $oldRetrying->id]);
        $this->assertDatabaseHas('webhook_deliveries', ['id' => $mediumSucceeded->id]);
        $this->assertDatabaseHas('webhook_deliveries', ['id' => $freshSucceeded->id]);

        // 4. --days=7 menghapus mediumSucceeded (12 hari), mempertahankan freshSucceeded (2 hari)
        $this->artisan('webhooks:prune-deliveries', ['--days' => '7'])
            ->expectsOutputToContain('1 log pengiriman webhook lama')
            ->assertExitCode(0);

        $this->assertDatabaseMissing('webhook_deliveries', ['id' => $mediumSucceeded->id]);
        $this->assertDatabaseHas('webhook_deliveries', ['id' => $freshSucceeded->id]);

        // 5. --include-active ikut menghapus pending & retrying lama
        $this->artisan('webhooks:prune-deliveries', ['--include-active' => true])
            ->expectsOutputToContain('2 log pengiriman webhook lama')
            ->assertExitCode(0);

        $this->assertDatabaseMissing('webhook_deliveries', ['id' => $oldPending->id]);
        $this->assertDatabaseMissing('webhook_deliveries', ['id' => $oldRetrying->id]);
        $this->assertDatabaseHas('webhook_deliveries', ['id' => $freshSucceeded->id]);

        // 6. Pastikan jadwal harian terdaftar pada Schedule
        $scheduledCommands = collect(app(Schedule::class)->events())
            ->map(static fn (ScheduledEvent $event): string => (string) $event->command)
            ->all();

        $this->assertTrue(
            collect($scheduledCommands)->contains(
                static fn (string $command): bool => str_contains($command, 'webhooks:prune-deliveries'),
            ),
            'Command webhooks:prune-deliveries harus terdaftar pada Task Scheduler.',
        );
    }

    /** @param array<string, mixed> $overrides */
    private function createDelivery(array $overrides = [], ?CarbonInterface $createdAt = null): WebhookDelivery
    {
        $uuid = (string) Str::uuid();

        $delivery = WebhookDelivery::create(array_merge([
            'delivery_uuid' => $uuid,
            'webhook_endpoint_id' => null,
            'purchase_order_id' => null,
            'event' => 'purchase_order.approved',
            'target_url' => 'https://erp.example.com/hooks/po',
            'status' => WebhookDelivery::STATUS_PENDING,
            'attempts' => 0,
            'max_attempts' => 4,
            'payload' => ['event' => 'purchase_order.approved', 'delivery_id' => $uuid],
        ], $overrides));

        if ($createdAt !== null) {
            $delivery->forceFill([
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ])->save(['timestamps' => false]);
        }

        return $delivery->fresh() ?? $delivery;
    }
}
