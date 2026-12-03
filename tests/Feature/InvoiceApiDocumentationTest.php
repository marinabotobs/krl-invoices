<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Invoice;
use App\Models\User;
use App\Services\ClaudeInvoiceExtractor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InvoiceApiDocumentationTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $type = 'business'): User
    {
        $company = Company::create([
            'name' => 'Synthetic API fixture '.$type,
            'email' => $type.'@example.test',
            'workspace_type' => $type,
        ]);

        return User::factory()->create(['company_id' => $company->id, 'role' => 'owner']);
    }

    public function test_spec_covers_every_api_route_without_undocumented_endpoints(): void
    {
        $spec = json_decode(file_get_contents(base_path('docs/invoiceai.openapi.json')), true, 64, JSON_THROW_ON_ERROR);
        $this->assertSame('3.0.3', $spec['openapi']);
        $this->assertSame('/api', $spec['servers'][0]['url']);
        $this->assertSame([['bearerAuth' => []]], $spec['security']);
        $this->assertSame('bearer', $spec['components']['securitySchemes']['bearerAuth']['scheme']);

        $documented = [];
        foreach ($spec['paths'] as $path => $operations) {
            foreach (array_intersect(['get', 'post', 'put', 'patch', 'delete'], array_keys($operations)) as $method) {
                $documented[] = strtoupper($method).' /api'.$path;
                $this->assertArrayHasKey(401, $operations[$method]['responses']);
            }
        }
        $routes = [];
        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/')) {
                continue;
            }
            $this->assertContains('auth:sanctum', $route->gatherMiddleware());
            foreach (array_diff($route->methods(), ['HEAD', 'OPTIONS']) as $method) {
                $routes[] = $method.' /'.$route->uri();
            }
        }
        sort($routes);
        sort($documented);
        $this->assertSame($routes, $documented);
        $this->assertArrayHasKey('multipart/form-data', $spec['paths']['/invoices']['post']['requestBody']['content']);
        $this->assertContains('accounting_client_required', $spec['components']['schemas']['UploadForbidden']['properties']['code']['enum']);
        $this->assertArrayHasKey('application/pdf', $spec['paths']['/invoices/{invoice}/file']['get']['responses']['200']['content']);
    }

    public function test_docs_page_and_downloads_are_authenticated_and_use_local_assets(): void
    {
        foreach (['api.documentation', 'api.documentation.openapi', 'api.documentation.markdown'] as $name) {
            $this->get(route($name))->assertRedirect(route('login'));
        }
        $this->actingAs($this->user())->get(route('api.documentation'))->assertOk()
            ->assertSee('vendor/swagger-ui/swagger-ui-bundle.js', false)
            ->assertSee('api-documentation/openapi.json', false)
            ->assertSee('api-documentation/markdown', false)
            ->assertDontSee('unpkg.com', false)->assertDontSee('validator.swagger.io', false);
        $json = $this->get(route('api.documentation.openapi'))->assertOk()->assertHeader('content-type', 'application/json; charset=UTF-8');
        $this->assertStringContainsString('no-store', $json->headers->get('cache-control'));
        $this->assertSame('invoiceai.openapi.json', $json->baseResponse->getFile()->getFilename());
        $this->get(route('api.documentation.markdown'))->assertOk()->assertDownload('InvoiceAI-API.md');
        $init = file_get_contents(public_path('js/invoiceai-api-docs.js'));
        $this->assertStringContainsString('supportedSubmitMethods: []', $init);
        $this->assertStringContainsString('validatorUrl: null', $init);
        $this->assertStringContainsString('persistAuthorization: false', $init);
    }

    public function test_runtime_bearer_invoice_responses_match_the_core_contract(): void
    {
        Storage::fake('local');
        $user = $this->user();
        $token = $user->createToken('synthetic contract fixture')->plainTextToken;
        $invoice = Invoice::withoutGlobalScopes()->create([
            'company_id' => $user->company_id, 'user_id' => $user->id, 'file_path' => 'fixture.pdf',
            'invoice_number' => 'DEMO-1042', 'issuer_name' => 'Synthetic supplier',
            'subtotal' => 100, 'vat_total' => 24, 'grand_total' => 124,
        ]);
        Storage::disk('local')->put('fixture.pdf', '%PDF-1.6 synthetic fixture');
        $this->getJson('/api/user')->assertUnauthorized();
        $this->withToken($token)->getJson('/api/user')->assertOk()->assertJsonPath('id', $user->id);
        $this->getJson('/api/invoices?per_page=1')->assertOk()->assertJsonPath('data.per_page', 1)
            ->assertJsonPath('data.data.0.grand_total', '124.00');
        $this->getJson('/api/invoices/'.$invoice->id)->assertOk()
            ->assertJsonPath('data.totals.grand_total', 124)->assertJsonStructure(['data' => ['line_items', 'discounts', 'other_charges', 'file_url']]);
        $file = $this->getJson('/api/invoices/'.$invoice->id.'/file')->assertOk()
            ->assertHeader('x-content-type-options', 'nosniff');
        $this->assertStringContainsString('no-store', $file->headers->get('cache-control'));
        $this->assertSame('%PDF-1.6 synthetic fixture', $file->streamedContent());
    }

    public function test_runtime_accounting_upload_is_rejected_without_extraction(): void
    {
        $this->mock(ClaudeInvoiceExtractor::class)->shouldNotReceive('extract');
        $user = $this->user('accounting');
        $token = $user->createToken('synthetic accountant fixture')->plainTextToken;
        $this->withToken($token)->postJson('/api/invoices', [
            'file' => UploadedFile::fake()->create('fixture.pdf', 5, 'application/pdf'),
        ])->assertForbidden()->assertJsonPath('code', 'accounting_client_required');
        $this->assertDatabaseCount('invoices', 0);
    }
}
