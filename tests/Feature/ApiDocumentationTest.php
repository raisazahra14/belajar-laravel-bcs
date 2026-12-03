<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Tests\Support\OpenApiSpecInspector;
use Tests\TestCase;

class ApiDocumentationTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_api_docs_portal_renders_swagger_ui_with_local_vendored_assets(): void
    {
        $response = $this->get('/docs/api');

        $response->assertOk()
            ->assertSee('LogistikKu', false)
            ->assertSee('id="swagger-ui"', false)
            ->assertSee('SwaggerUIBundle', false)
            ->assertSee('/docs/openapi.yaml', false)
            ->assertSee('/vendor/swagger-ui/swagger-ui.css', false)
            ->assertSee('/vendor/swagger-ui/swagger-ui-bundle.js', false)
            ->assertSee('/vendor/swagger-ui/swagger-ui-standalone-preset.js', false);
    }

    public function test_public_openapi_yaml_endpoint_serves_valid_specification_covering_all_v1_routes(): void
    {
        $response = $this->get('/docs/openapi.yaml');

        $response->assertOk()
            ->assertHeader('X-API-Version', 'v1.0')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $contentType = (string) $response->headers->get('Content-Type');
        $this->assertStringStartsWith('application/yaml', $contentType);

        $inspector = OpenApiSpecInspector::fromYaml((string) $response->getContent());

        $this->assertSame('3.0.3', $inspector->openApiVersion());
        $this->assertSame([], $inspector->duplicatePaths());
        $this->assertSame([], $inspector->duplicateOperations());
        $this->assertSame([], $inspector->missingReferences());
        $this->assertGreaterThanOrEqual(200, count($inspector->references()));

        $expectedOperations = $this->registeredApiV1Operations();
        $actualOperations = $inspector->operations();

        ksort($expectedOperations);
        ksort($actualOperations);

        $this->assertSame($expectedOperations, $actualOperations);
    }

    public function test_openapi_components_and_references_are_complete_and_valid(): void
    {
        $inspector = OpenApiSpecInspector::fromFile(base_path('docs/openapi.yaml'));
        $components = $inspector->components();

        $this->assertArrayHasKey('securitySchemes', $components);
        $this->assertArrayHasKey('parameters', $components);
        $this->assertArrayHasKey('headers', $components);
        $this->assertArrayHasKey('schemas', $components);
        $this->assertArrayHasKey('responses', $components);

        $this->assertContains('BearerAuth', $components['securitySchemes']);
        $this->assertSame([], $inspector->missingReferences(), 'Seluruh pointer $ref di openapi.yaml harus merujuk komponen yang ada.');
        $this->assertSame([], $inspector->duplicatePaths());
        $this->assertSame([], $inspector->duplicateOperations());
    }

    public function test_postman_collection_covers_every_api_v1_operation_with_valid_scripts_and_environment(): void
    {
        $collection = $this->decodeJsonFile(base_path('docs/postman/LogistikKu_API_v1.postman_collection.json'));
        $environment = $this->decodeJsonFile(base_path('docs/postman/LogistikKu_Local.postman_environment.json'));

        $requests = $this->flattenPostmanRequests($collection['item'] ?? []);
        $this->assertGreaterThanOrEqual(35, count($requests));

        $coveredOperations = [];
        $definedVariables = collect($environment['values'] ?? [])
            ->filter(static fn (mixed $item): bool => is_array($item) && ($item['enabled'] ?? true) && isset($item['key']))
            ->map(static fn (array $item): string => (string) $item['key'])
            ->all();

        $scriptAssignedVariables = [];
        $usedVariables = [];

        foreach ($requests as $entry) {
            $request = $entry['request'] ?? [];
            $method = strtoupper((string) ($request['method'] ?? 'GET'));
            $segments = $request['url']['path'] ?? [];
            $rawPath = '/'.implode('/', array_map(static fn (mixed $seg): string => (string) $seg, is_array($segments) ? $segments : []));
            $normalizedPath = $this->normalizeRoutePath($rawPath);

            $coveredOperations[$normalizedPath] ??= [];
            if (! in_array($method, $coveredOperations[$normalizedPath], true)) {
                $coveredOperations[$normalizedPath][] = $method;
                sort($coveredOperations[$normalizedPath]);
            }

            $events = is_array($entry['event'] ?? null) ? $entry['event'] : [];
            $testEvent = collect($events)->firstWhere('listen', 'test');
            $testScript = implode("\n", (array) ($testEvent['script']['exec'] ?? []));

            $this->assertNotSame(
                '',
                trim($testScript),
                "Request Postman '{$entry['name']}' wajib memiliki test script.",
            );
            $this->assertStringContainsString(
                'pm.test(',
                $testScript,
                "Request Postman '{$entry['name']}' wajib menyertakan assertion pm.test(...).",
            );

            foreach ($events as $event) {
                $scriptText = implode("\n", (array) ($event['script']['exec'] ?? []));
                if (preg_match_all('/pm\.environment\.set\(\s*[\'"]([A-Za-z0-9_]+)[\'"]/', $scriptText, $setMatches) > 0) {
                    array_push($scriptAssignedVariables, ...$setMatches[1]);
                }
            }

            $requestJson = json_encode($request);
            if (is_string($requestJson) && preg_match_all('/\{\{([A-Za-z0-9_$]+)\}\}/', $requestJson, $varMatches) > 0) {
                array_push($usedVariables, ...$varMatches[1]);
            }
        }

        // Pastikan seluruh 26 operasi (24 rute) /api/v1/* dari Laravel Router tercakup di koleksi Postman
        foreach ($this->registeredApiV1Operations() as $routePath => $methods) {
            $normalizedRoutePath = $this->normalizeRoutePath($routePath);
            $this->assertArrayHasKey(
                $normalizedRoutePath,
                $coveredOperations,
                "Path API v1 '{$routePath}' belum memiliki request di koleksi Postman.",
            );

            foreach ($methods as $method) {
                $this->assertContains(
                    $method,
                    $coveredOperations[$normalizedRoutePath],
                    "Operasi '{$method} {$routePath}' belum tercakup di koleksi Postman.",
                );
            }
        }

        // Pastikan seluruh placeholder {{var}} terdefinisi di environment JSON atau diset lewat script
        $availableVariables = array_unique(array_merge(
            $definedVariables,
            $scriptAssignedVariables,
            ['$timestamp', '$guid', '$randomInt'],
        ));

        foreach (array_unique($usedVariables) as $variable) {
            $this->assertContains(
                $variable,
                $availableVariables,
                "Variabel Postman '{$variable}' dipakai di request tetapi belum ada di environment maupun pm.environment.set().",
            );
        }
    }

    public function test_local_swagger_ui_vendor_assets_exist_in_public_directory(): void
    {
        $assets = [
            public_path('vendor/swagger-ui/swagger-ui.css'),
            public_path('vendor/swagger-ui/swagger-ui-bundle.js'),
            public_path('vendor/swagger-ui/swagger-ui-standalone-preset.js'),
        ];

        foreach ($assets as $assetPath) {
            $this->assertFileExists($assetPath);
            $this->assertGreaterThan(0, filesize($assetPath));
        }
    }

    public function test_api_status_endpoint_exposes_hateoas_documentation_links(): void
    {
        $response = $this->getJson('/api/v1/status');

        $response->assertOk()
            ->assertHeader('X-API-Version', 'v1.0')
            ->assertJsonStructure([
                'data' => [
                    'links' => ['self', 'docs', 'openapi'],
                ],
            ]);

        $this->assertStringEndsWith('/api/v1/status', (string) $response->json('data.links.self'));
        $this->assertStringEndsWith('/docs/api', (string) $response->json('data.links.docs'));
        $this->assertStringEndsWith('/docs/openapi.yaml', (string) $response->json('data.links.openapi'));
    }

    public function test_authenticated_sidebar_includes_api_documentation_menu_link(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);

        $response = $this->actingAs($staff)->get('/barang');

        $response->assertOk()
            ->assertSee(route('docs.api'), false)
            ->assertSee('Dokumentasi API');
    }

    public function test_week4_markdown_deliverables_exist_and_reference_openapi_artifacts(): void
    {
        $openApiPath = base_path('docs/openapi.yaml');
        $guidePath = base_path('docs/api_integration_guide.md');
        $reportPath = base_path('docs/LAPORAN_KEGIATAN_PERIODE_4_MAGANGHUB.md');

        $this->assertFileExists($openApiPath);
        $this->assertFileExists($guidePath);
        $this->assertFileExists($reportPath);

        $guideContent = (string) file_get_contents($guidePath);
        $this->assertStringContainsString('cURL', $guideContent);
        $this->assertStringContainsString('requests', $guideContent);
        $this->assertStringContainsString('fetch', $guideContent);
        $this->assertStringContainsString('axios', $guideContent);
        $this->assertStringContainsString('/docs/api', $guideContent);

        $reportContent = (string) file_get_contents($reportPath);
        $this->assertStringContainsString('openapi.yaml', $reportContent);
        $this->assertStringContainsString('/docs/api', $reportContent);
        $this->assertStringContainsString('api_integration_guide.md', $reportContent);
    }

    /** @return array<string, list<string>> */
    private function registeredApiV1Operations(): array
    {
        $operations = [];

        /** @var LaravelRoute $route */
        foreach (Route::getRoutes() as $route) {
            $uri = ltrim($route->uri(), '/');
            if ($uri !== 'api/v1' && ! str_starts_with($uri, 'api/v1/')) {
                continue;
            }

            $path = '/'.$uri;
            $operations[$path] ??= [];

            foreach ($route->methods() as $method) {
                $upper = strtoupper($method);
                if (in_array($upper, ['HEAD', 'OPTIONS'], true)) {
                    continue;
                }

                if (! in_array($upper, $operations[$path], true)) {
                    $operations[$path][] = $upper;
                }
            }

            sort($operations[$path]);
        }

        return $operations;
    }

    private function normalizeRoutePath(string $path): string
    {
        $normalized = preg_replace('/\{\{[^}]+\}\}/', '{param}', $path) ?? $path;

        return preg_replace('/\{[^}]+\}/', '{param}', $normalized) ?? $normalized;
    }

    /** @return array<string, mixed> */
    private function decodeJsonFile(string $path): array
    {
        $contents = (string) file_get_contents($path);
        $decoded = json_decode($contents, true);
        $this->assertIsArray($decoded, "File JSON '{$path}' harus valid.");

        return $decoded;
    }

    /**
     * @param  array<int, mixed>  $items
     * @return list<array<string, mixed>>
     */
    private function flattenPostmanRequests(array $items): array
    {
        $flat = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            if (isset($item['item']) && is_array($item['item'])) {
                array_push($flat, ...$this->flattenPostmanRequests($item['item']));

                continue;
            }

            if (isset($item['request'])) {
                $flat[] = $item;
            }
        }

        return $flat;
    }
}
