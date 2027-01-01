<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Models\Account;
use App\Models\CostCenter;
use App\Models\JournalEntry;
use App\Models\JournalImport;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ForeignCurrencyJournalTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $dollars;

    private Account $pounds;

    private CostCenter $center;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $tenant = Tenant::create(['name' => 'Test Co', 'slug' => 'test-co', 'base_currency' => 'EGP']);
        $this->user = User::factory()->create(['tenant_id' => $tenant->id]);
        $this->user->assignRole('Super Admin');

        $account = fn (string $code, string $currency) => Account::create([
            'tenant_id' => $tenant->id, 'code' => $code, 'name' => "$currency Bank", 'type' => AccountType::Asset,
            'normal_balance' => 'debit', 'currency' => $currency,
        ]);
        $this->dollars = $account('1100', 'USD');
        $this->pounds = $account('1200', 'EGP');
        $this->center = CostCenter::create(['tenant_id' => $tenant->id, 'name' => 'Shop', 'type' => 'profit']);
    }

    private function post100Dollars(float $pounds, ?float $rate)
    {
        return $this->actingAs($this->user)->post(route('journals.store'), [
            'date' => '2026-12-31',
            'description' => 'Bought dollars',
            'lines' => [
                ['account_id' => $this->dollars->id, 'debit' => 100, 'credit' => 0, 'exchange_rate' => $rate, 'cost_center_id' => $this->center->id],
                ['account_id' => $this->pounds->id, 'debit' => 0, 'credit' => $pounds, 'cost_center_id' => $this->center->id],
            ],
        ]);
    }

    public function test_a_dollar_line_is_booked_in_pounds_and_keeps_the_dollars_and_rate(): void
    {
        $this->post100Dollars(5000, 50)->assertSessionHasNoErrors();

        [$dollarLine, $poundLine] = JournalEntry::firstOrFail()->lines->all();
        $this->assertSame('5000.00', $dollarLine->debit);
        $this->assertSame('USD', $dollarLine->currency);
        $this->assertSame('100.00', $dollarLine->foreign_amount);
        $this->assertEqualsWithDelta(50, (float) $dollarLine->exchange_rate, 0.000001);
        $this->assertNull($poundLine->currency);
        $this->assertNull($poundLine->foreign_amount);
        $this->assertSame('5000.00', $poundLine->credit);
    }

    public function test_dollars_do_not_balance_against_the_same_number_of_pounds(): void
    {
        $this->post100Dollars(100, 50)->assertSessionHasErrors('lines');

        $this->assertSame(0, JournalEntry::count());
    }

    public function test_a_dollar_line_needs_a_rate(): void
    {
        $this->post100Dollars(100, null)->assertSessionHasErrors('lines.0.exchange_rate');

        $this->assertSame(0, JournalEntry::count());
    }

    public function test_the_import_converts_with_the_rate_column(): void
    {
        $this->import("A1,2026-12-31,Bought dollars,1100,100,,50,Shop\nA1,2026-12-31,Bought dollars,1200,,5000,,Shop\n")
            ->assertSessionHasNoErrors();
        $this->actingAs($this->user)->post(route('journals.import.confirm', JournalImport::firstOrFail()));

        $line = JournalEntry::firstOrFail()->lines->first();
        $this->assertSame('5000.00', $line->debit);
        $this->assertSame('100.00', $line->foreign_amount);
    }

    public function test_the_import_refuses_a_dollar_line_without_a_rate(): void
    {
        $this->import("A1,2026-12-31,Bought dollars,1100,100,,,Shop\nA1,2026-12-31,Bought dollars,1200,,100,,Shop\n")
            ->assertSessionHasErrors();

        $this->assertSame(0, JournalImport::count());
    }

    private function import(string $rows)
    {
        $header = "entry,date,description,account_code,debit,credit,exchange_rate,cost_center\n";

        return $this->actingAs($this->user)->post(route('journals.import'), [
            'file' => UploadedFile::fake()->createWithContent('journals.csv', $header.$rows),
        ]);
    }
}
