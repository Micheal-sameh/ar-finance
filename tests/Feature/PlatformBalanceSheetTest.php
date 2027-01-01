<?php

namespace Tests\Feature;

use App\DTOs\CreateJournalEntryData;
use App\DTOs\JournalLineData;
use App\Enums\AccountType;
use App\Enums\JournalSourceType;
use App\Models\Account;
use App\Models\Tenant;
use App\Models\User;
use App\Services\JournalService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformBalanceSheetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    private function serviceWithCapital(string $name, float $amount): Tenant
    {
        $tenant = Tenant::create(['name' => $name, 'slug' => str($name)->slug(), 'base_currency' => 'EGP']);
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole('Super Admin');

        $cash = Account::create(['tenant_id' => $tenant->id, 'code' => '1000', 'name' => "$name Cash", 'type' => AccountType::Asset, 'normal_balance' => 'debit']);
        $capital = Account::create(['tenant_id' => $tenant->id, 'code' => '3000', 'name' => 'Capital', 'type' => AccountType::Equity, 'normal_balance' => 'credit']);

        auth()->login($user);

        app(JournalService::class)->postJournalEntry(new CreateJournalEntryData(
            date: '2026-01-10',
            description: 'Capital',
            reference: null,
            sourceType: JournalSourceType::Manual,
            sourceId: null,
            createdBy: $user->id,
            lines: [
                new JournalLineData(accountId: $cash->id, debit: $amount, credit: 0),
                new JournalLineData(accountId: $capital->id, debit: 0, credit: $amount),
            ],
        ));

        auth()->logout();

        return $tenant;
    }

    public function test_a_service_shows_only_its_own_accounts(): void
    {
        $alpha = $this->serviceWithCapital('Alpha', 500);
        $this->serviceWithCapital('Beta', 900);

        $admin = User::factory()->create(['tenant_id' => null]);
        $admin->assignRole('Platform Admin');

        $response = $this->actingAs($admin)->get(route('platform.reports.balance-sheet.show', ['tenant' => $alpha->id, 'as_of' => '2026-01-31']));

        $response->assertOk();
        $report = $response->viewData('page')['props']['report'];

        $this->assertSame(['Alpha Cash'], array_column($report['assets'], 'name'));
        $this->assertSame(500.0, $report['total_assets']);
        $this->assertTrue($report['is_balanced']);
    }

    public function test_the_combined_sheet_adds_up_all_services(): void
    {
        $this->serviceWithCapital('Alpha', 500);
        $this->serviceWithCapital('Beta', 900);

        $admin = User::factory()->create(['tenant_id' => null]);
        $admin->assignRole('Platform Admin');

        $response = $this->actingAs($admin)->get(route('platform.reports.balance-sheet.combined', ['as_of' => '2026-01-31']));

        $response->assertOk();
        [$sheet] = $response->viewData('page')['props']['sheets'];

        $this->assertSame(['Alpha Cash', 'Beta Cash'], array_column($sheet['assets'], 'name'));
        $this->assertSame([['code' => '3000', 'name' => 'Capital', 'balance' => 1400.0]], $sheet['equity']);
        $this->assertSame(1400.0, $sheet['total_assets']);
        $this->assertTrue($sheet['is_balanced']);
    }

    public function test_an_ordinary_user_cannot_open_the_combined_sheet(): void
    {
        $alpha = $this->serviceWithCapital('Alpha', 500);

        $this->actingAs(User::where('tenant_id', $alpha->id)->first())
            ->get(route('platform.reports.balance-sheet.combined'))
            ->assertForbidden();
    }

    public function test_an_ordinary_user_cannot_open_another_service(): void
    {
        $alpha = $this->serviceWithCapital('Alpha', 500);
        $beta = $this->serviceWithCapital('Beta', 900);

        $response = $this->actingAs(User::where('tenant_id', $alpha->id)->first())
            ->get(route('platform.reports.balance-sheet.show', ['tenant' => $beta->id]));

        $response->assertForbidden();
    }
}
