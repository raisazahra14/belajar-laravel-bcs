<?php

namespace Tests\Feature;

use App\Models\Barang;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class AdminIntegrationCenterTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $manager;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->manager = User::factory()->create(['role' => User::ROLE_MANAGER]);
        $this->staff = User::factory()->create(['role' => User::ROLE_STAFF]);
    }

    public function test_only_admin_can_access_integration_center_and_sidebar_link(): void
    {
        $this->actingAs($this->admin)
            ->get(route('barang.index'))
            ->assertOk()
            ->assertSee('Integrasi &amp; API', false);

        $this->actingAs($this->admin)
            ->get(route('admin.integrations.index'))
            ->assertOk()
            ->assertSee('Pusat Integrasi');

        $this->actingAs($this->admin)
            ->get(route('admin.integrations.index', ['tab' => 'tokens']))
            ->assertOk()
            ->assertSee('Terbitkan API Token Baru');

        foreach ([$this->manager, $this->staff] as $nonAdmin) {
            $this->actingAs($nonAdmin)
                ->get(route('barang.index'))
                ->assertOk()
                ->assertDontSee(route('admin.integrations.index'));

            $this->actingAs($nonAdmin)
                ->get(route('admin.integrations.index'))
                ->assertForbidden();

            $this->actingAs($nonAdmin)
                ->post(route('admin.integrations.webhooks.store'), [])
                ->assertForbidden();

            $this->actingAs($nonAdmin)
                ->post(route('admin.integrations.tokens.store'), [])
                ->assertForbidden();
        }
    }

    public function test_admin_can_crud_toggle_test_and_retry_webhooks_with_encrypted_secret(): void
    {
        // Create
        $this->actingAs($this->admin)
            ->post(route('admin.integrations.webhooks.store'), [
                'name' => 'ERP Gudang Utama',
                'url' => 'https://erp.logistik.test/webhook',
                'secret' => 'plain-secret-value-2026',
                'events' => ['approved', 'completed'],
                'timeout_seconds' => 6,
                'max_attempts' => 4,
                'is_active' => '1',
                'description' => 'Sinkronisasi PO ke ERP',
            ])
            ->assertRedirect(route('admin.integrations.index', ['tab' => 'webhooks']));

        $endpoint = WebhookEndpoint::firstOrFail();
        $this->assertSame('ERP Gudang Utama', $endpoint->name);
        $this->assertSame('plain-secret-value-2026', $endpoint->secret);

        // Pastikan secret tersimpan terenkripsi di kolom raw DB (bukan plaintext)
        $rawSecret = DB::table('webhook_endpoints')->where('id', $endpoint->id)->value('secret');
        $this->assertNotSame('plain-secret-value-2026', $rawSecret);

        // Update tanpa mengubah secret saat input secret dikosongkan
        $this->actingAs($this->admin)
            ->put(route('admin.integrations.webhooks.update', $endpoint), [
                'name' => 'ERP Gudang Updated',
                'url' => 'https://erp.logistik.test/webhook-v2',
                'secret' => '',
                'events' => ['approved'],
                'timeout_seconds' => 8,
                'max_attempts' => 5,
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.integrations.index', ['tab' => 'webhooks']));

        $endpoint->refresh();
        $this->assertSame('ERP Gudang Updated', $endpoint->name);
        $this->assertSame('plain-secret-value-2026', $endpoint->secret);

        // Test Ping sukses
        Http::fake([
            'https://erp.logistik.test/webhook-v2' => Http::response(['pong' => true], 200),
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.integrations.webhooks.test', $endpoint))
            ->assertRedirect(route('admin.integrations.index', ['tab' => 'webhooks']))
            ->assertSessionHas('success');

        $testDelivery = WebhookDelivery::where('webhook_endpoint_id', $endpoint->id)->firstOrFail();
        $this->assertSame('webhook.test', $testDelivery->event);
        $this->assertSame(WebhookDelivery::STATUS_SUCCEEDED, $testDelivery->status);
        $this->assertSame(200, $testDelivery->http_status);

        // Simulasi delivery gagal lalu retry manual oleh Admin
        $failedDelivery = WebhookDelivery::create([
            'delivery_uuid' => '22222222-3333-4444-8555-666666666666',
            'webhook_endpoint_id' => $endpoint->id,
            'event' => 'purchase_order.approved',
            'target_url' => $endpoint->url,
            'status' => WebhookDelivery::STATUS_FAILED,
            'attempts' => 4,
            'max_attempts' => 4,
            'http_status' => 502,
            'error_message' => 'Bad Gateway',
            'payload' => ['event' => 'purchase_order.approved', 'delivery_id' => '22222222-3333-4444-8555-666666666666'],
        ]);

        // Filter log delivery gagal
        $this->actingAs($this->admin)
            ->get(route('admin.integrations.index', ['tab' => 'webhooks', 'status' => 'failed']))
            ->assertOk()
            ->assertSee('22222222-3333-4444-8555-666666666666')
            ->assertDontSee($testDelivery->delivery_uuid);

        // Retry manual berhasil ketika downstream pulih
        $this->actingAs($this->admin)
            ->post(route('admin.integrations.deliveries.retry', $failedDelivery))
            ->assertRedirect(route('admin.integrations.index', ['tab' => 'webhooks']));

        $failedDelivery->refresh();
        $this->assertSame(WebhookDelivery::STATUS_SUCCEEDED, $failedDelivery->status);
        $this->assertSame(5, $failedDelivery->attempts);

        // Clear secret + toggle + delete
        $this->actingAs($this->admin)
            ->put(route('admin.integrations.webhooks.update', $endpoint), [
                'name' => 'ERP Gudang Updated',
                'url' => 'https://erp.logistik.test/webhook-v2',
                'clear_secret' => '1',
                'events' => ['approved'],
                'timeout_seconds' => 8,
                'max_attempts' => 5,
                'is_active' => '1',
            ])
            ->assertRedirect();
        $this->assertFalse($endpoint->fresh()->hasSecret());

        $this->actingAs($this->admin)
            ->patch(route('admin.integrations.webhooks.toggle', $endpoint))
            ->assertRedirect();
        $this->assertFalse($endpoint->fresh()->is_active);

        $this->actingAs($this->admin)
            ->delete(route('admin.integrations.webhooks.destroy', $endpoint))
            ->assertRedirect();
        $this->assertDatabaseMissing('webhook_endpoints', ['id' => $endpoint->id]);
    }

    public function test_admin_can_issue_use_revoke_and_prune_scoped_sanctum_tokens_without_privilege_escalation(): void
    {
        Barang::create([
            'kode_barang' => 'BRG-TOK-001',
            'nama_barang' => 'Label Token Test',
            'kategori' => 'ATK',
            'stok' => 15,
            'satuan' => 'Roll',
            'lokasi' => 'Rak T-01',
        ]);

        // Pencegahan eskalasi privilege: Staff tidak boleh diberi ability barang:write
        $this->actingAs($this->admin)
            ->post(route('admin.integrations.tokens.store'), [
                'user_id' => $this->staff->id,
                'token_name' => 'illegal-staff-write',
                'abilities' => ['barang:read', 'barang:write'],
            ])
            ->assertSessionHasErrors('abilities');

        // Terbitkan scoped token valid untuk Staff
        $response = $this->actingAs($this->admin)
            ->post(route('admin.integrations.tokens.store'), [
                'user_id' => $this->staff->id,
                'token_name' => 'pos-kasir-depan',
                'abilities' => ['barang:read', 'stok:check'],
                'expires_in_days' => 7,
            ]);

        $response->assertRedirect(route('admin.integrations.index', ['tab' => 'tokens']));
        $generated = session('generated_api_token');
        $this->assertIsArray($generated);
        $plainToken = (string) ($generated['plain_text_token'] ?? '');
        $this->assertNotSame('', $plainToken);

        // Reset session guard agar request API benar-benar diautentikasi lewat Bearer token Staff
        app('auth')->forgetGuards();

        $this->withToken($plainToken)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.id', $this->staff->id);

        // Gunakan token ke /api/v1/barang (diizinkan) dan POST /api/v1/barang (ditolak 403 karena scope terbatas)
        $this->withToken($plainToken)
            ->getJson('/api/v1/barang')
            ->assertOk();

        $this->withToken($plainToken)
            ->postJson('/api/v1/barang', [
                'nama_barang' => 'Forbidden Item',
                'kategori' => 'ATK',
                'stok' => 1,
                'satuan' => 'Unit',
                'lokasi' => 'Rak X',
            ])
            ->assertForbidden();

        // Cabut token & pastikan API langsung menolak 401
        $tokenModel = PersonalAccessToken::where('name', 'pos-kasir-depan')->firstOrFail();
        $this->actingAs($this->admin)
            ->delete(route('admin.integrations.tokens.destroy', $tokenModel->id))
            ->assertRedirect(route('admin.integrations.index', ['tab' => 'tokens']));

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $tokenModel->id]);

        // Reset guard auth sebelum uji token yang sudah dicabut
        app('auth')->forgetGuards();
        $this->withToken($plainToken)
            ->getJson('/api/v1/barang')
            ->assertUnauthorized();

        // Buat token kedaluwarsa lalu bersihkan dengan prune
        $expired = $this->staff->createToken('expired-scanner', ['barang:read'], now()->subDay());
        $this->actingAs($this->admin)
            ->post(route('admin.integrations.tokens.prune'))
            ->assertRedirect(route('admin.integrations.index', ['tab' => 'tokens']));

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $expired->accessToken->id]);
    }
}
