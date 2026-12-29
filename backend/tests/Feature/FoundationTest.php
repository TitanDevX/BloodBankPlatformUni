<?php

namespace Tests\Feature;

use App\Modules\Accounts\Business\OrganizationContext;
use App\Support\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class FoundationTest extends TestCase
{
    public function test_health_uses_a_real_mysql_connection(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->getJson('/api/v1/health')->assertOk()->assertExactJson(['data' => [
            'service' => 'blood-bank-api', 'status' => 'ok', 'database' => 'ok',
        ]])->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_database_failure_is_safe_and_not_a_success(): void
    {
        DB::shouldReceive('select')->once()->andThrow(new \RuntimeException('secret password SQL'));
        $response = $this->getJson('/api/v1/health')->assertStatus(503)
            ->assertJsonPath('error.code', 'DATABASE_UNAVAILABLE');
        $this->assertStringNotContainsString('secret', $response->getContent());
    }

    public function test_unauthenticated_session_ignores_claimed_role_and_organization(): void
    {
        $response = $this->withHeaders(['X-Role' => 'Network Administrator', 'X-Organization-ID' => '1'])
            ->getJson('/api/v1/session?role=admin&bank_id=1')->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
        $this->assertNotEmpty($response->json('request_id'));
        $this->assertSame($response->json('request_id'), $response->headers->get('X-Request-ID'));
    }

    public function test_assignment_hook_denies_without_a_persisted_authority(): void
    {
        $this->expectException(AuthorizationException::class);
        app(OrganizationContext::class)->requireActiveAssignment();
    }

    public function test_missing_routes_return_a_safe_consistent_error(): void
    {
        $this->getJson('/api/v1/nonexistent')->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND')->assertJsonStructure(['error', 'request_id'])
            ->assertJsonMissingPath('trace');
    }

    public function test_validation_envelope_has_field_errors_without_side_effects(): void
    {
        Route::post('/api/v1/test-validation', function (Request $request) {
            return $request->validate(['quantity' => ['required', 'integer', 'min:1']]);
        });
        $this->postJson('/api/v1/test-validation', ['quantity' => -1])->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['fields' => ['quantity']], 'request_id']);
    }

    public function test_forecast_proxy_validates_shape_and_authenticates_service(): void
    {
        config(['services.forecast.token' => 'synthetic-test-token']);
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response(['data' => [
            'service' => 'forecast-stub', 'status' => 'ok', 'schema_version' => 'foundation-v1',
        ]])]);
        $this->getJson('/api/v1/forecast/health')->assertOk()
            ->assertJsonPath('data.schema_version', 'foundation-v1');
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer synthetic-test-token'));
    }

    public function test_malformed_or_failed_forecast_is_not_presented_as_healthy(): void
    {
        config(['services.forecast.token' => 'synthetic-test-token']);
        Http::fake(['*' => Http::response(['data' => ['status' => 'ok']], 200)]);
        $this->getJson('/api/v1/forecast/health')->assertStatus(503)->assertJsonPath('error.code', 'FORECAST_UNAVAILABLE');
        Http::fake(['*' => Http::response('private upstream detail', 500)]);
        $this->getJson('/api/v1/forecast/health')->assertStatus(503)->assertDontSee('private upstream detail');
    }

    public function test_missing_service_token_fails_closed_without_http_call(): void
    {
        config(['services.forecast.token' => '']);
        Http::fake();
        $this->getJson('/api/v1/forecast/health')->assertStatus(503);
        Http::assertNothingSent();
    }

    public function test_common_pagination_has_explicit_metadata(): void
    {
        $response = ApiResponse::page(new LengthAwarePaginator([['id' => 7]], 3, 1, 2));
        $this->assertSame(['data' => [['id' => 7]], 'meta' => ['page' => 2, 'per_page' => 1, 'total' => 3]], $response->getData(true));
    }

    public function test_session_bootstrap_sets_httponly_cookie(): void
    {
        config(['session.driver' => 'database']);
        $response = $this->get('/api/v1/csrf-cookie')->assertNoContent();
        $cookies = $response->headers->getCookies();
        $sessionCookies = array_filter($cookies, fn ($cookie) => $cookie->getName() === config('session.cookie'));
        $this->assertCount(1, $sessionCookies);
        $this->assertTrue(array_values($sessionCookies)[0]->isHttpOnly());
        $this->assertSame('lax', array_values($sessionCookies)[0]->getSameSite());
        $this->assertDatabaseHas('sessions', ['id' => session()->getId()]);
    }

    public function test_browser_mutation_without_csrf_token_is_rejected(): void
    {
        Route::middleware('web')->post('/api/v1/test-csrf', fn () => ['unexpected' => 'success']);
        // Exercise real CSRF enforcement; Laravel ordinarily bypasses it in tests.
        $this->app->instance('env', 'local');
        $this->postJson('/api/v1/test-csrf', [])->assertStatus(419)
            ->assertJsonPath('error.code', 'SESSION_EXPIRED');
    }
}
