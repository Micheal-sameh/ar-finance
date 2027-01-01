<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Models\Account;
use App\Models\Client;
use App\Models\ReceivedPayment;
use App\Models\Tenant;
use App\Models\User;
use App\Services\IdempotencyService;
use App\Support\Idempotency\IdempotentRequest;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class IdempotencyTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(['*' => Http::response('', 404)]);
        $this->seed(RolePermissionSeeder::class);

        $this->tenant = $this->tenant('one');
        $this->user = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $this->user->assignRole('Super Admin');
        $this->actingAs($this->user);
    }

    public function test_a_repeated_key_saves_once_and_replays_the_answer(): void
    {
        $first = $this->addClient('key-00000001');
        $first->assertSessionHas('success');
        $message = session('success');

        $second = $this->addClient('key-00000001');

        $second->assertHeader(IdempotencyService::REPLAYED_HEADER, 'true');
        $second->assertSessionHas('success', $message);
        $this->assertSame($first->headers->get('Location'), $second->headers->get('Location'));
        $this->assertDatabaseCount('clients', 1);
    }

    public function test_the_same_content_with_a_new_key_is_refused_for_a_minute_and_says_so(): void
    {
        $this->addClient('key-00000001');
        $second = $this->addClient('key-00000002');

        $second->assertSessionHas('error');
        $second->assertSessionMissing('success');
        $this->assertDatabaseCount('clients', 1);

        $this->travel(61)->seconds();
        $this->addClient('key-00000003')->assertSessionHas('success');
        $this->assertDatabaseCount('clients', 2);
    }

    public function test_a_create_without_a_key_is_still_saved_once(): void
    {
        $this->post(route('clients.store'), ['name' => 'Client']);
        $this->post(route('clients.store'), ['name' => 'Client']);

        $this->assertDatabaseCount('clients', 1);
        $this->assertStringContainsString('already submitted', (string) session('error'));
    }

    public function test_money_received_twice_is_posted_once(): void
    {
        $data = [
            'description' => 'Rent', 'amount' => 100, 'received_on' => '2026-11-01',
            'deposit_account_id' => $this->account('1000', AccountType::Asset)->id,
            'credit_account_id' => $this->account('4000', AccountType::Revenue)->id,
        ];

        $this->post(route('received-payments.store'), $data, [IdempotentRequest::HEADER => 'key-00000001'])->assertSessionHasNoErrors();
        $this->post(route('received-payments.store'), $data, [IdempotentRequest::HEADER => 'key-00000002']);

        $this->assertSame(1, ReceivedPayment::count());
        $this->assertDatabaseCount('journal_entries', 1);
    }

    public function test_a_key_reused_for_something_else_is_refused(): void
    {
        $this->addClient('key-00000001');

        $this->addClient('key-00000001', 'Someone else', ['Accept' => 'application/json'])->assertStatus(422);
        $this->addClient('key-00000001', 'Someone else', ['X-Inertia' => 'true'])->assertStatus(303)->assertSessionHas('error');
        $this->assertDatabaseCount('clients', 1);
    }

    public function test_a_duplicate_of_a_request_still_running_is_refused(): void
    {
        $this->app->bind(IdempotencyService::class, fn () => new IdempotencyService(waitSeconds: 0));
        $request = Request::create(route('clients.store'), 'POST', ['name' => 'Client']);
        $request->headers->set(IdempotentRequest::HEADER, 'key-00000001');
        $request->setUserResolver(fn () => $this->user);
        $lock = Cache::lock('idempotency-lock:'.IdempotentRequest::fromRequest($request)->scope, 60);
        $this->assertTrue($lock->get());

        $this->addClient('key-00000001', headers: ['Accept' => 'application/json'])->assertStatus(409);
        $this->assertDatabaseCount('clients', 0);

        $lock->release();
        $this->addClient('key-00000001')->assertSessionHas('success');
    }

    public function test_a_failed_request_can_be_sent_again_with_the_same_key(): void
    {
        $this->addClient('key-00000001', '')->assertSessionHasErrors('name');
        $second = $this->addClient('key-00000001', '');

        $second->assertHeaderMissing(IdempotencyService::REPLAYED_HEADER);
    }

    public function test_a_malformed_key_is_refused(): void
    {
        $this->addClient('bad key!', headers: ['Accept' => 'application/json'])->assertStatus(400);
        $this->assertDatabaseCount('clients', 0);
    }

    public function test_the_same_content_for_another_tenant_is_saved(): void
    {
        $other = $this->tenant('two');
        $this->user->tenants()->syncWithoutDetaching([$this->tenant->id, $other->id]);

        $this->addClient('key-00000001');
        $this->withSession(['active_tenant_id' => $other->id]);
        $this->addClient('key-00000002')->assertSessionHas('success');

        $this->assertSame([$this->tenant->id, $other->id], Client::withoutGlobalScopes()->orderBy('id')->pluck('tenant_id')->all());
    }

    public function test_a_platform_admin_can_create_the_same_record_for_two_services_from_the_referrer(): void
    {
        $other = $this->tenant('two');
        $admin = User::factory()->create(['tenant_id' => null]);
        $admin->assignRole('Platform Admin');
        $this->actingAs($admin);

        foreach ([$this->tenant, $other] as $index => $tenant) {
            $this->post(route('clients.store'), ['name' => 'Client'], [
                IdempotentRequest::HEADER => "key-0000000{$index}",
                'Referer' => url('/clients')."?for_tenant={$tenant->id}",
            ]);
        }

        $this->assertSame([$this->tenant->id, $other->id], Client::withoutGlobalScopes()->orderBy('id')->pluck('tenant_id')->all());
    }

    public function test_every_signed_in_write_route_is_covered(): void
    {
        $uncovered = [];

        foreach (Route::getRoutes() as $route) {
            $middleware = $route->gatherMiddleware();
            $writes = array_diff($route->methods(), ['GET', 'HEAD', 'OPTIONS']) !== [];
            $signedIn = in_array('auth', $middleware, true);

            // Logging out twice and the local user switcher change nothing worth guarding.
            if (! $writes || ! $signedIn || in_array($route->getName(), ['logout', 'dev-switch-user'], true)) {
                continue;
            }

            if (! in_array('idempotent', $middleware, true)) {
                $uncovered[] = $route->getName();
            }
        }

        $this->assertSame([], $uncovered);
    }

    public function test_every_content_locked_route_exists(): void
    {
        $missing = array_filter(IdempotentRequest::CONTENT_LOCKED_ROUTES, fn (string $name) => ! Route::has($name));

        $this->assertSame([], array_values($missing));
    }

    private function addClient(string $key, string $name = 'Client', array $headers = []): TestResponse
    {
        return $this->from(url('/clients'))->post(route('clients.store'), ['name' => $name], [IdempotentRequest::HEADER => $key, ...$headers]);
    }

    private function tenant(string $slug): Tenant
    {
        return Tenant::create(['name' => $slug, 'slug' => $slug, 'base_currency' => 'EGP']);
    }

    private function account(string $code, AccountType $type): Account
    {
        return Account::create([
            'tenant_id' => $this->tenant->id, 'code' => $code, 'name' => "Account {$code}", 'type' => $type,
            'normal_balance' => 'debit',
        ]);
    }
}
