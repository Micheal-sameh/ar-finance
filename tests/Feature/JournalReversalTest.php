<?php

namespace Tests\Feature;

use App\DTOs\CreateJournalEntryData;
use App\DTOs\JournalLineData;
use App\Enums\AccountType;
use App\Enums\JournalSourceType;
use App\Models\Account;
use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\CostCenter;
use App\Models\JournalEntry;
use App\Models\Tenant;
use App\Models\User;
use App\Services\JournalService;
use App\Services\ReportService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JournalReversalTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $user;

    private Account $dollars;

    private Account $pounds;

    private CostCenter $center;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $this->tenant = Tenant::create(['name' => 'Test Co', 'slug' => 'test-co', 'base_currency' => 'EGP']);
        $this->user = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $this->user->assignRole('Super Admin');
        $this->dollars = $this->account('1100', 'USD');
        $this->pounds = $this->account('1200', 'EGP');
        $this->center = CostCenter::create(['tenant_id' => $this->tenant->id, 'name' => 'Shop', 'type' => 'profit']);
    }

    private function account(string $code, string $currency): Account
    {
        return Account::create([
            'tenant_id' => $this->tenant->id, 'code' => $code, 'name' => "{$currency} {$code}", 'type' => AccountType::Asset,
            'normal_balance' => 'debit', 'currency' => $currency,
        ]);
    }

    /** 100 USD at 50 bought with 5000 EGP. */
    private function entry(JournalSourceType $source = JournalSourceType::Manual, bool $withCenter = true): JournalEntry
    {
        $this->actingAs($this->user);
        $center = $withCenter ? $this->center->id : null;

        return app(JournalService::class)->postJournalEntry(new CreateJournalEntryData(
            date: '2026-12-15',
            description: 'Bought dollars',
            reference: 'REF-1',
            sourceType: $source,
            sourceId: null,
            createdBy: $this->user->id,
            lines: [
                JournalLineData::foreign($this->dollars->id, 100, 0, 'USD', 50, $center, 'Dollar side'),
                new JournalLineData($this->pounds->id, 0, 5000, $center, 'Pound side'),
            ],
            receiptNumber: '57',
        ));
    }

    private function reverse(JournalEntry $entry, string $date = '2026-12-31')
    {
        return $this->actingAs($this->user)->from(route('journals.show', $entry))
            ->post(route('journals.reverse', $entry), ['date' => $date]);
    }

    private function assertRefused(JournalEntry $entry, string $message): void
    {
        $count = JournalEntry::count();

        $response = $this->reverse($entry);

        $response->assertRedirect(route('journals.show', $entry));
        $this->assertStringContainsString($message, (string) session('error'));
        $this->assertSame($count, JournalEntry::count());
    }

    public function test_reversing_posts_the_mirror_entry_and_keeps_both(): void
    {
        $original = $this->entry();

        $response = $this->reverse($original);

        $reversal = JournalEntry::where('source_type', JournalSourceType::Reversal)->sole();
        $response->assertRedirect(route('journals.show', $reversal));
        $this->assertSame($original->id, $reversal->source_id);
        $this->assertSame('2026-12-31', $reversal->date->toDateString());
        $this->assertSame("Reversal of #{$original->id}: Bought dollars", $reversal->description);
        $this->assertSame('REF-1', $reversal->reference);
        $this->assertNull($reversal->receipt_number);
        $this->assertSame('2026-12-15', $original->fresh()->date->toDateString());

        [$dollarLine, $poundLine] = $reversal->lines->all();
        $this->assertSame(
            ['0.00', '5000.00', 'USD', '100.00', $this->center->id, 'Dollar side'],
            [$dollarLine->debit, $dollarLine->credit, $dollarLine->currency, $dollarLine->foreign_amount, $dollarLine->cost_center_id, $dollarLine->description],
        );
        $this->assertEqualsWithDelta(50, (float) $dollarLine->exchange_rate, 0.000001);
        $this->assertSame(
            ['5000.00', '0.00', null, null, $this->center->id, 'Pound side'],
            [$poundLine->debit, $poundLine->credit, $poundLine->currency, $poundLine->foreign_amount, $poundLine->cost_center_id, $poundLine->description],
        );

        $balances = app(ReportService::class)->accountBalances();
        $this->assertEqualsWithDelta(0, $balances[$this->dollars->id], 0.001);
        $this->assertEqualsWithDelta(0, $balances[$this->pounds->id], 0.001);
    }

    public function test_each_entry_page_links_to_the_other(): void
    {
        $original = $this->entry();

        $this->get(route('journals.show', $original))->assertInertia(fn ($page) => $page
            ->where('correction.is_manual', true)
            ->where('correction.reversed_by_id', null)
            ->where('correction.blocked_reason', null));

        $this->reverse($original);
        $reversal = JournalEntry::where('source_type', JournalSourceType::Reversal)->sole();

        $this->get(route('journals.show', $original))->assertInertia(fn ($page) => $page
            ->where('correction.reversed_by_id', $reversal->id)
            ->where('correction.reversal_of_id', null));
        $this->get(route('journals.show', $reversal))->assertInertia(fn ($page) => $page
            ->where('correction.is_manual', false)
            ->where('correction.reversal_of_id', $original->id));
    }

    public function test_a_recurring_entry_can_be_reversed(): void
    {
        $entry = $this->entry(JournalSourceType::Recurring);

        $this->reverse($entry)->assertSessionHasNoErrors();

        $this->assertSame(2, JournalEntry::count());
    }

    public function test_an_entry_cannot_be_reversed_twice(): void
    {
        $original = $this->entry();
        $this->reverse($original);

        $this->assertRefused($original, 'already reversed');
    }

    public function test_a_reversal_cannot_be_reversed(): void
    {
        $this->reverse($this->entry());

        $this->assertRefused(JournalEntry::where('source_type', JournalSourceType::Reversal)->sole(), 'Only manual');
    }

    public function test_an_entry_posted_by_another_module_cannot_be_reversed(): void
    {
        $this->assertRefused($this->entry(JournalSourceType::Invoice), 'Only manual');
    }

    public function test_an_entry_matched_to_a_bank_transaction_cannot_be_reversed(): void
    {
        $original = $this->entry();
        $bankAccount = BankAccount::create(['tenant_id' => $this->tenant->id, 'account_id' => $this->pounds->id, 'name' => 'Current', 'bank_name' => 'Bank', 'account_number' => '1']);
        BankTransaction::create([
            'tenant_id' => $this->tenant->id, 'bank_account_id' => $bankAccount->id, 'date' => '2026-12-15',
            'description' => 'Withdrawal', 'amount' => -5000, 'matched_journal_line_id' => $original->lines->last()->id,
        ]);

        $this->assertRefused($original, 'matched to a bank transaction');
        $this->get(route('journals.show', $original))->assertInertia(fn ($page) => $page
            ->where('correction.blocked_reason', fn ($reason) => str_contains($reason, 'bank transaction')));
    }

    public function test_a_posting_rejection_is_shown_as_an_error_and_posts_nothing(): void
    {
        $original = $this->entry();
        $this->account('1201', 'EGP')->update(['parent_id' => $this->pounds->id]);

        $this->assertRefused($original, 'parent account');
    }

    public function test_an_entry_without_cost_centers_is_reversed_without_them(): void
    {
        $this->reverse($this->entry(withCenter: false))->assertSessionMissing('error');

        $reversal = JournalEntry::where('source_type', JournalSourceType::Reversal)->sole();
        $this->assertSame([null, null], $reversal->lines->pluck('cost_center_id')->all());
    }

    public function test_the_reversal_date_is_required(): void
    {
        $original = $this->entry();

        $this->reverse($original, '')->assertSessionHasErrors('date');

        $this->assertSame(1, JournalEntry::count());
    }

    public function test_a_viewer_cannot_reverse_or_copy(): void
    {
        $original = $this->entry();
        $viewer = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $viewer->assignRole('Viewer');

        $this->actingAs($viewer)->post(route('journals.reverse', $original), ['date' => '2026-12-31'])->assertForbidden();
        $this->actingAs($viewer)->get(route('journals.create', ['copy' => $original->id]))->assertForbidden();

        $this->assertSame(1, JournalEntry::count());
    }

    public function test_another_service_cannot_reverse_or_copy_the_entry(): void
    {
        $original = $this->entry();
        $other = Tenant::create(['name' => 'Other', 'slug' => 'other']);
        $stranger = User::factory()->create(['tenant_id' => $other->id]);
        $stranger->assignRole('Super Admin');

        $this->actingAs($stranger)->post(route('journals.reverse', $original), ['date' => '2026-12-31'])->assertNotFound();
        $this->actingAs($stranger)->get(route('journals.create', ['copy' => $original->id]))->assertNotFound();

        $this->assertSame(1, JournalEntry::withoutGlobalScopes()->count());
    }

    public function test_the_copy_prefill_posts_back_as_the_same_lines(): void
    {
        $original = $this->entry();
        $copy = null;

        $this->get(route('journals.create', ['copy' => $original->id]))->assertOk()->assertInertia(function ($page) use (&$copy) {
            $copy = $page->toArray()['props']['copy'];
        });

        $this->assertSame($original->id, $copy['entry_id']);
        $this->assertSame('', $copy['receipt_number']);
        $this->assertSame('100.00', $copy['lines'][0]['debit']);

        // The form sends 0 for the side it leaves blank.
        $lines = array_map(fn (array $line) => [...$line, 'debit' => $line['debit'] ?: 0, 'credit' => $line['credit'] ?: 0], $copy['lines']);

        $this->post(route('journals.store'), [...$copy, 'date' => '2026-12-31', 'lines' => $lines])->assertSessionHasNoErrors();

        $columns = ['account_id', 'debit', 'credit', 'currency', 'exchange_rate', 'foreign_amount', 'cost_center_id', 'description'];
        $corrected = JournalEntry::latest('id')->first();
        $this->assertNotSame($original->id, $corrected->id);
        $this->assertSame(
            $original->lines()->get()->map->only($columns)->all(),
            $corrected->lines->map->only($columns)->all(),
        );
    }

    public function test_the_copy_leaves_amounts_blank_when_the_account_currency_has_changed(): void
    {
        $original = $this->entry();
        $this->pounds->update(['currency' => 'USD']);

        $this->get(route('journals.create', ['copy' => $original->id]))->assertInertia(fn ($page) => $page
            ->where('copy.lines.1.debit', '')
            ->where('copy.lines.1.credit', '')
            ->where('copy.has_blank_amounts', true));
    }

    public function test_a_copy_of_an_entry_without_cost_centers_asks_for_them_before_posting(): void
    {
        $original = $this->entry(withCenter: false);
        $copy = null;

        $this->get(route('journals.create', ['copy' => $original->id]))->assertInertia(function ($page) use (&$copy) {
            $copy = $page->toArray()['props']['copy'];
        });

        $this->assertSame([null, null], array_column($copy['lines'], 'cost_center_id'));

        $lines = array_map(fn (array $line) => [...$line, 'debit' => $line['debit'] ?: 0, 'credit' => $line['credit'] ?: 0], $copy['lines']);

        $this->post(route('journals.store'), [...$copy, 'date' => '2026-12-31', 'lines' => $lines])
            ->assertSessionHasErrors(['lines.0.cost_center_id', 'lines.1.cost_center_id']);

        $this->assertSame(1, JournalEntry::count());
    }

    public function test_only_manual_entries_can_be_copied(): void
    {
        $invoice = $this->entry(JournalSourceType::Invoice);

        $this->get(route('journals.create', ['copy' => $invoice->id]))
            ->assertRedirect(route('journals.index'))
            ->assertSessionHas('error');
    }
}
