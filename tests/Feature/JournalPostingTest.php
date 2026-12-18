<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Models\Account;
use App\Models\CostCenter;
use App\Models\ReceiptBook;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JournalPostingTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $this->tenant = Tenant::create(['name' => 'Test Co', 'slug' => 'test-co']);
        $this->user = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $this->user->assignRole('Super Admin');
    }

    private function account(string $code, string $name, AccountType $type, string $normalBalance): Account
    {
        return Account::create([
            'tenant_id' => $this->tenant->id,
            'code' => $code,
            'name' => $name,
            'type' => $type,
            'normal_balance' => $normalBalance,
        ]);
    }

    public function test_balanced_journal_entry_posts_through_the_http_form(): void
    {
        $cash = $this->account('1000', 'Cash', AccountType::Asset, 'debit');
        $revenue = $this->account('4000', 'Sales Revenue', AccountType::Revenue, 'credit');
        $center = CostCenter::create(['tenant_id' => $this->tenant->id, 'name' => 'General', 'type' => 'profit']);

        $response = $this->actingAs($this->user)->post(route('journals.store'), [
            'date' => now()->toDateString(),
            'description' => 'Cash sale',
            'reference' => 'INV-001',
            'lines' => [
                ['account_id' => $cash->id, 'debit' => 0, 'credit' => 150, 'cost_center_id' => $center->id],
                ['account_id' => $revenue->id, 'debit' => 150, 'credit' => 0, 'cost_center_id' => $center->id],
            ],
        ]);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $this->assertDatabaseHas('journal_entries', ['description' => 'Cash sale']);
        $this->assertDatabaseHas('journal_lines', ['account_id' => $cash->id, 'credit' => 150]);
        $this->assertDatabaseHas('journal_lines', ['account_id' => $revenue->id, 'debit' => 150]);
    }

    public function test_a_receipt_number_is_optional_saved_searchable_and_length_limited(): void
    {
        ReceiptBook::factory()->create(['tenant_id' => $this->tenant->id, 'book_number' => 1, 'serial_from' => 1, 'serial_to' => 100]);
        $cash = $this->account('1000', 'Cash', AccountType::Asset, 'debit');
        $revenue = $this->account('4000', 'Sales Revenue', AccountType::Revenue, 'credit');
        $center = CostCenter::create(['tenant_id' => $this->tenant->id, 'name' => 'General', 'type' => 'profit']);
        $payload = fn (string $description, array $extra = []) => [
            'date' => now()->toDateString(),
            'description' => $description,
            'lines' => [
                ['account_id' => $cash->id, 'debit' => 0, 'credit' => 50, 'cost_center_id' => $center->id],
                ['account_id' => $revenue->id, 'debit' => 50, 'credit' => 0, 'cost_center_id' => $center->id],
            ],
        ] + $extra;

        $this->actingAs($this->user)->post(route('journals.store'), $payload('With receipt', ['receipt_number' => '57']))->assertSessionHasNoErrors();
        $this->actingAs($this->user)->post(route('journals.store'), $payload('Without receipt'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('journal_entries', ['description' => 'With receipt', 'receipt_number' => '57']);
        $this->assertDatabaseHas('journal_entries', ['description' => 'Without receipt', 'receipt_number' => null]);

        $this->actingAs($this->user)->get(route('journals.index', ['search' => '57']))
            ->assertInertia(fn ($page) => $page->has('entries.data', 1)->where('entries.data.0.receipt_number', '57'));

        $this->actingAs($this->user)->post(route('journals.store'), $payload('Too long', ['receipt_number' => str_repeat('9', 51)]))
            ->assertSessionHasErrors('receipt_number');
    }

    public function test_a_receipt_number_must_be_a_serial_in_a_book_given_to_this_service(): void
    {
        $cash = $this->account('1000', 'Cash', AccountType::Asset, 'debit');
        $revenue = $this->account('4000', 'Sales Revenue', AccountType::Revenue, 'credit');
        $center = CostCenter::create(['tenant_id' => $this->tenant->id, 'name' => 'General', 'type' => 'profit']);
        $other = Tenant::create(['name' => 'Other', 'slug' => 'other', 'base_currency' => 'EGP']);
        ReceiptBook::factory()->create(['tenant_id' => $this->tenant->id, 'book_number' => 1, 'serial_from' => 1, 'serial_to' => 100]);
        ReceiptBook::factory()->create(['tenant_id' => $other->id, 'book_number' => 2, 'serial_from' => 101, 'serial_to' => 200]);
        $post = fn (string $receipt) => $this->actingAs($this->user)->post(route('journals.store'), [
            'date' => now()->toDateString(),
            'description' => 'Receipt check',
            'receipt_number' => $receipt,
            'lines' => [
                ['account_id' => $cash->id, 'debit' => 0, 'credit' => 10, 'cost_center_id' => $center->id],
                ['account_id' => $revenue->id, 'debit' => 10, 'credit' => 0, 'cost_center_id' => $center->id],
            ],
        ]);

        $post('300')->assertSessionHasErrors(['receipt_number' => 'Receipt number 300 has not been given to any service — it is not in any receipt book.']);
        $post('150')->assertSessionHasErrors(['receipt_number' => 'Receipt number 150 belongs to a receipt book given to another service, not this one.']);
        $post('B7-3')->assertSessionHasErrors('receipt_number');
        $this->assertDatabaseCount('journal_entries', 0);

        $post('100')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('journal_entries', ['receipt_number' => '100']);
    }

    public function test_unbalanced_journal_entry_is_rejected_with_no_rows_written(): void
    {
        $cash = $this->account('1000', 'Cash', AccountType::Asset, 'debit');
        $revenue = $this->account('4000', 'Sales Revenue', AccountType::Revenue, 'credit');
        $center = CostCenter::create(['tenant_id' => $this->tenant->id, 'name' => 'General', 'type' => 'profit']);

        $response = $this->actingAs($this->user)->post(route('journals.store'), [
            'date' => now()->toDateString(),
            'description' => 'Broken entry',
            'lines' => [
                ['account_id' => $cash->id, 'debit' => 0, 'credit' => 100, 'cost_center_id' => $center->id],
                ['account_id' => $revenue->id, 'debit' => 90, 'credit' => 0, 'cost_center_id' => $center->id],
            ],
        ]);

        $response->assertSessionHasErrors('lines');
        $this->assertDatabaseMissing('journal_entries', ['description' => 'Broken entry']);
    }

    public function test_trial_balance_reflects_posted_entries_and_stays_balanced(): void
    {
        $cash = $this->account('1000', 'Cash', AccountType::Asset, 'debit');
        $revenue = $this->account('4000', 'Sales Revenue', AccountType::Revenue, 'credit');
        $center = CostCenter::create(['tenant_id' => $this->tenant->id, 'name' => 'General', 'type' => 'profit']);

        $this->actingAs($this->user)->post(route('journals.store'), [
            'date' => now()->toDateString(),
            'description' => 'Cash sale',
            'lines' => [
                ['account_id' => $cash->id, 'debit' => 0, 'credit' => 200, 'cost_center_id' => $center->id],
                ['account_id' => $revenue->id, 'debit' => 200, 'credit' => 0, 'cost_center_id' => $center->id],
            ],
        ])->assertSessionHasNoErrors();

        $response = $this->actingAs($this->user)->get(route('reports.trial-balance'));

        $response->assertInertia(fn ($page) => $page
            ->component('Accounting/Reports/TrialBalance')
            ->where('report.is_balanced', true)
            ->where('report.total_debit', 200)
            ->where('report.total_credit', 200)
        );
    }

    public function test_trial_balance_shows_opening_balance_as_of_from_and_closing_balance_as_of_to(): void
    {
        $cash = $this->account('1000', 'Cash', AccountType::Asset, 'debit');
        $revenue = $this->account('4000', 'Sales Revenue', AccountType::Revenue, 'credit');
        $center = CostCenter::create(['tenant_id' => $this->tenant->id, 'name' => 'General', 'type' => 'profit']);

        $this->actingAs($this->user)->post(route('journals.store'), [
            'date' => now()->subDays(10)->toDateString(),
            'description' => 'Earlier sale',
            'lines' => [
                ['account_id' => $cash->id, 'debit' => 0, 'credit' => 500, 'cost_center_id' => $center->id],
                ['account_id' => $revenue->id, 'debit' => 500, 'credit' => 0, 'cost_center_id' => $center->id],
            ],
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->user)->post(route('journals.store'), [
            'date' => now()->toDateString(),
            'description' => 'Cash sale in range',
            'lines' => [
                ['account_id' => $cash->id, 'debit' => 0, 'credit' => 200, 'cost_center_id' => $center->id],
                ['account_id' => $revenue->id, 'debit' => 200, 'credit' => 0, 'cost_center_id' => $center->id],
            ],
        ])->assertSessionHasNoErrors();

        $response = $this->actingAs($this->user)->get(route('reports.trial-balance', [
            'from' => now()->subDays(2)->toDateString(),
            'to' => now()->toDateString(),
        ]));

        $response->assertInertia(fn ($page) => $page
            ->component('Accounting/Reports/TrialBalance')
            ->where('report.total_opening_debit', 500)
            ->where('report.total_opening_credit', 500)
            ->where('report.total_debit', 200)
            ->where('report.total_credit', 200)
            ->where('report.total_closing_debit', 700)
            ->where('report.total_closing_credit', 700)
        );
    }

    public function test_journal_line_with_an_amount_requires_a_cost_center(): void
    {
        $cash = $this->account('1000', 'Cash', AccountType::Asset, 'debit');
        $revenue = $this->account('4000', 'Sales Revenue', AccountType::Revenue, 'credit');

        $response = $this->actingAs($this->user)->post(route('journals.store'), [
            'date' => now()->toDateString(),
            'description' => 'Missing cost center',
            'lines' => [
                ['account_id' => $cash->id, 'debit' => 100, 'credit' => 0],
                ['account_id' => $revenue->id, 'debit' => 100, 'credit' => 0],
            ],
        ]);

        $response->assertSessionHasErrors(['lines.0.cost_center_id', 'lines.1.cost_center_id']);
        $this->assertDatabaseMissing('journal_entries', ['description' => 'Missing cost center']);
    }

    public function test_journal_entry_cannot_post_to_a_parent_account(): void
    {
        $parent = $this->account('1100', 'Current Assets', AccountType::Asset, 'debit');
        $cash = $this->account('1110', 'Cash', AccountType::Asset, 'debit');
        $cash->update(['parent_id' => $parent->id]);
        $revenue = $this->account('4000', 'Sales Revenue', AccountType::Revenue, 'credit');
        $center = CostCenter::create(['tenant_id' => $this->tenant->id, 'name' => 'General', 'type' => 'profit']);

        $response = $this->actingAs($this->user)->post(route('journals.store'), [
            'date' => now()->toDateString(),
            'description' => 'Posting to a parent account',
            'lines' => [
                ['account_id' => $parent->id, 'debit' => 0, 'credit' => 100, 'cost_center_id' => $center->id],
                ['account_id' => $revenue->id, 'debit' => 100, 'credit' => 0, 'cost_center_id' => $center->id],
            ],
        ]);

        $response->assertSessionHasErrors('lines');
        $this->assertDatabaseMissing('journal_entries', ['description' => 'Posting to a parent account']);
    }

    public function test_account_with_journal_lines_cannot_be_deleted(): void
    {
        $cash = $this->account('1000', 'Cash', AccountType::Asset, 'debit');
        $revenue = $this->account('4000', 'Sales Revenue', AccountType::Revenue, 'credit');
        $center = CostCenter::create(['tenant_id' => $this->tenant->id, 'name' => 'General', 'type' => 'profit']);

        $this->actingAs($this->user)->post(route('journals.store'), [
            'date' => now()->toDateString(),
            'description' => 'Cash sale',
            'lines' => [
                ['account_id' => $cash->id, 'debit' => 0, 'credit' => 50, 'cost_center_id' => $center->id],
                ['account_id' => $revenue->id, 'debit' => 50, 'credit' => 0, 'cost_center_id' => $center->id],
            ],
        ]);

        $this->actingAs($this->user)->delete(route('accounts.destroy', $cash));

        $this->assertDatabaseHas('accounts', ['id' => $cash->id]);
    }

    public function test_revenue_is_forced_to_debit_and_expense_to_credit_regardless_of_column_entered(): void
    {
        $revenue = $this->account('4000', 'Sales', AccountType::Revenue, 'credit');
        $expense = $this->account('5000', 'Rent', AccountType::Expense, 'debit');
        $profit = CostCenter::create(['tenant_id' => $this->tenant->id, 'name' => 'Shop', 'type' => 'profit']);
        $cost = CostCenter::create(['tenant_id' => $this->tenant->id, 'name' => 'Admin', 'type' => 'cost']);

        $this->actingAs($this->user)->post(route('journals.store'), [
            'date' => now()->toDateString(),
            'description' => 'Forced sides',
            'lines' => [
                ['account_id' => $revenue->id, 'debit' => 0, 'credit' => 80, 'cost_center_id' => $profit->id],
                ['account_id' => $expense->id, 'debit' => 80, 'credit' => 0, 'cost_center_id' => $cost->id],
            ],
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('journal_lines', ['account_id' => $revenue->id, 'debit' => 80, 'credit' => 0]);
        $this->assertDatabaseHas('journal_lines', ['account_id' => $expense->id, 'debit' => 0, 'credit' => 80]);
    }

    public function test_revenue_and_expense_lines_reject_the_wrong_center_type(): void
    {
        $revenue = $this->account('4000', 'Sales', AccountType::Revenue, 'credit');
        $expense = $this->account('5000', 'Rent', AccountType::Expense, 'debit');
        $profit = CostCenter::create(['tenant_id' => $this->tenant->id, 'name' => 'Shop', 'type' => 'profit']);
        $cost = CostCenter::create(['tenant_id' => $this->tenant->id, 'name' => 'Admin', 'type' => 'cost']);

        $this->actingAs($this->user)->post(route('journals.store'), [
            'date' => now()->toDateString(),
            'description' => 'Wrong centers',
            'lines' => [
                ['account_id' => $revenue->id, 'debit' => 80, 'credit' => 0, 'cost_center_id' => $cost->id],
                ['account_id' => $expense->id, 'debit' => 0, 'credit' => 80, 'cost_center_id' => $profit->id],
            ],
        ])->assertSessionHasErrors(['lines.0.cost_center_id', 'lines.1.cost_center_id']);
    }
}
