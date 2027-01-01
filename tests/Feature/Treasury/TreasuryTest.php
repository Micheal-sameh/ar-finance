<?php

namespace Tests\Feature\Treasury;

use App\Enums\AccountType;
use App\Enums\GlMappingRole;
use App\Enums\TenantModule;
use App\Models\Account;
use App\Models\GlMapping;
use App\Models\Tenant;
use App\Models\User;
use App\Modules\Treasury\Enums\TreasuryTransferStatus;
use App\Modules\Treasury\Models\TreasuryTransfer;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TreasuryTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $treasury;

    private Tenant $church;

    private Tenant $otherChurch;

    private User $treasurer;

    private User $churchAdmin;

    private User $otherChurchAdmin;

    /** @var array<string, Account> */
    private array $accounts = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $this->treasury = Tenant::create(['name' => 'Treasury', 'slug' => 'treasury', 'base_currency' => 'EGP', 'modules' => ['treasury'], 'is_treasury' => true]);
        $this->church = Tenant::create(['name' => 'St. Mary', 'slug' => 'st-mary', 'base_currency' => 'EGP', 'modules' => ['treasury']]);
        $this->otherChurch = Tenant::create(['name' => 'St. George', 'slug' => 'st-george', 'base_currency' => 'EGP', 'modules' => ['treasury']]);

        $this->treasurer = $this->user('Treasurer', $this->treasury);
        $this->churchAdmin = $this->user('Admin', $this->church);
        $this->otherChurchAdmin = $this->user('Admin', $this->otherChurch);

        $this->treasuryAccounts(['safe' => ['1010', 'Safe', AccountType::Asset], 'bank' => ['1020', 'Bank', AccountType::Asset]]);
        $this->mapped($this->treasury, GlMappingRole::TreasuryHeld, $this->account($this->treasury, '2100', 'Held for tenants', AccountType::Liability), 'held');
        $this->mapped($this->treasury, GlMappingRole::TreasuryAdvances, $this->account($this->treasury, '1500', 'Advances to tenants', AccountType::Asset), 'advances');

        foreach (['church' => $this->church, 'other' => $this->otherChurch] as $key => $tenant) {
            $this->mapped($tenant, GlMappingRole::TreasuryCash, $this->account($tenant, '1010', 'Cash', AccountType::Asset), "{$key}_cash");
            $this->mapped($tenant, GlMappingRole::TreasuryReceivable, $this->account($tenant, '1600', 'Due from treasury', AccountType::Asset), "{$key}_receivable");
            $this->mapped($tenant, GlMappingRole::TreasuryPayable, $this->account($tenant, '2600', 'Due to treasury', AccountType::Liability), "{$key}_payable");
        }
    }

    private function user(string $role, Tenant $tenant): User
    {
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole($role);

        return $user;
    }

    private function account(Tenant $tenant, string $code, string $name, AccountType $type): Account
    {
        return Account::create([
            'tenant_id' => $tenant->id,
            'code' => $code,
            'name' => $name,
            'type' => $type,
            'normal_balance' => $type === AccountType::Asset ? 'debit' : 'credit',
        ]);
    }

    /**
     * @param  array<string, array{0: string, 1: string, 2: AccountType}>  $definitions
     */
    private function treasuryAccounts(array $definitions): void
    {
        foreach ($definitions as $key => [$code, $name, $type]) {
            $this->accounts[$key] = $this->account($this->treasury, $code, $name, $type);
        }
    }

    private function mapped(Tenant $tenant, GlMappingRole $role, Account $account, string $key): void
    {
        GlMapping::create(['tenant_id' => $tenant->id, 'role' => $role->value, 'account_id' => $account->id]);
        $this->accounts[$key] = $account;
    }

    /** Debit minus credit of an account. */
    private function balance(string $key): float
    {
        $totals = DB::table('journal_lines')->where('account_id', $this->accounts[$key]->id)
            ->selectRaw('COALESCE(SUM(debit), 0) as debit, COALESCE(SUM(credit), 0) as credit')->first();

        return round((float) $totals->debit - (float) $totals->credit, 2);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function requestAs(User $user, string $type, float $amount, array $overrides = [], string $accountKey = 'church_cash')
    {
        return $this->actingAs($user)->post(route('treasury.request'), array_merge([
            'type' => $type,
            'amount' => $amount,
            'transfer_date' => '2026-11-01',
            'tenant_account_id' => $this->accounts[$accountKey]->id,
        ], $overrides));
    }

    private function accept(TreasuryTransfer $transfer, float $amount, string $location = 'safe', ?string $date = null)
    {
        return $this->actingAs($this->treasurer)->post(route('treasury.accept', $transfer), array_filter([
            'accepted_amount' => $amount,
            'treasury_account_id' => $this->accounts[$location]->id,
            'transfer_date' => $date,
        ]));
    }

    private function deposit(float $amount = 1000, ?float $accepted = null, string $location = 'safe', ?string $date = null): TreasuryTransfer
    {
        $this->requestAs($this->churchAdmin, 'deposit', $amount)->assertSessionHasNoErrors();
        $transfer = TreasuryTransfer::query()->latest('id')->first();
        $this->accept($transfer, $accepted ?? $amount, $location, $date)->assertSessionHas('success');

        return $transfer->fresh();
    }

    public function test_a_request_posts_nothing_until_the_treasurer_accepts(): void
    {
        $this->requestAs($this->churchAdmin, 'deposit', 1000)->assertSessionHas('success');

        $transfer = TreasuryTransfer::query()->firstOrFail();
        $this->assertSame(TreasuryTransferStatus::Requested, $transfer->status);
        $this->assertSame($this->church->id, $transfer->tenant_id);
        $this->assertSame($this->treasury->id, $transfer->treasury_tenant_id);
        $this->assertSame(0, DB::table('journal_entries')->count());
    }

    public function test_accepting_a_deposit_posts_one_balanced_entry_in_each_ledger(): void
    {
        $this->requestAs($this->churchAdmin, 'deposit', 1000);
        $transfer = TreasuryTransfer::query()->firstOrFail();

        $this->accept($transfer, 900)->assertSessionHas('success');

        $transfer->refresh();
        $this->assertSame(TreasuryTransferStatus::Accepted, $transfer->status);
        $this->assertSame('900.00', $transfer->accepted_amount);

        // Tenant: Dr due from treasury / Cr cash. Treasury: Dr safe / Cr held for tenants.
        $this->assertSame(900.0, $this->balance('church_receivable'));
        $this->assertSame(-900.0, $this->balance('church_cash'));
        $this->assertSame(900.0, $this->balance('safe'));
        $this->assertSame(-900.0, $this->balance('held'));

        $entries = DB::table('journal_entries')->where('source_type', 'treasury')->get();
        $this->assertCount(2, $entries);
        $this->assertEqualsCanonicalizing([$this->church->id, $this->treasury->id], $entries->pluck('tenant_id')->all());

        foreach ($entries as $entry) {
            $lines = DB::table('journal_lines')->where('journal_entry_id', $entry->id)->get();
            $this->assertCount(2, $lines);
            $this->assertEquals($lines->sum('debit'), $lines->sum('credit'));
        }
    }

    public function test_the_accepted_amount_cannot_exceed_the_requested_one(): void
    {
        $this->requestAs($this->churchAdmin, 'deposit', 500);
        $transfer = TreasuryTransfer::query()->firstOrFail();

        $this->accept($transfer, 600)->assertSessionHas('error');

        $this->assertSame(TreasuryTransferStatus::Requested, $transfer->fresh()->status);
        $this->assertSame(0, DB::table('journal_entries')->count());
    }

    public function test_a_request_can_only_be_decided_once(): void
    {
        $transfer = $this->deposit(500);

        $this->accept($transfer, 500)->assertSessionHas('error');
        $this->actingAs($this->treasurer)->post(route('treasury.reject', $transfer))->assertSessionHas('error');
        $this->assertSame(500.0, $this->balance('safe'));
    }

    public function test_rejecting_a_request_posts_nothing(): void
    {
        $this->requestAs($this->churchAdmin, 'deposit', 500);
        $transfer = TreasuryTransfer::query()->firstOrFail();

        $this->actingAs($this->treasurer)->post(route('treasury.reject', $transfer), ['reason' => 'Not counted'])->assertSessionHas('success');

        $this->assertSame(TreasuryTransferStatus::Rejected, $transfer->fresh()->status);
        $this->assertSame('Not counted', $transfer->fresh()->reject_reason);
        $this->assertSame(0, DB::table('journal_entries')->count());
    }

    public function test_a_withdrawal_is_limited_to_what_the_treasury_holds_for_the_tenant(): void
    {
        $this->deposit(1000);

        $this->requestAs($this->churchAdmin, 'withdrawal', 1500)->assertSessionHas('error');
        $this->assertSame(1, TreasuryTransfer::query()->count());

        $this->requestAs($this->churchAdmin, 'withdrawal', 400)->assertSessionHas('success');
        $withdrawal = TreasuryTransfer::query()->latest('id')->first();
        $this->accept($withdrawal, 400)->assertSessionHas('success');

        // Tenant: Dr cash / Cr due from treasury. Treasury: Dr held / Cr safe.
        $this->assertSame(600.0, $this->balance('church_receivable'));
        $this->assertSame(-600.0, $this->balance('church_cash'));
        $this->assertSame(600.0, $this->balance('safe'));
        $this->assertSame(-600.0, $this->balance('held'));
    }

    public function test_funding_another_tenant_is_an_advance_that_leaves_the_depositors_claim_untouched(): void
    {
        $this->deposit(1000);

        $this->actingAs($this->treasurer)->post(route('treasury.fund'), [
            'tenant_id' => $this->otherChurch->id,
            'amount' => 400,
            'transfer_date' => '2026-11-02',
            'treasury_account_id' => $this->accounts['safe']->id,
        ])->assertSessionHas('success');

        // Treasury: Dr advances / Cr safe. Other tenant: Dr cash / Cr due to treasury.
        $this->assertSame(400.0, $this->balance('advances'));
        $this->assertSame(600.0, $this->balance('safe'));
        $this->assertSame(400.0, $this->balance('other_cash'));
        $this->assertSame(-400.0, $this->balance('other_payable'));
        // What the treasury owes the depositing tenant did not move.
        $this->assertSame(-1000.0, $this->balance('held'));
        $this->assertSame(1000.0, $this->balance('church_receivable'));
    }

    public function test_funding_is_refused_when_the_safe_does_not_hold_enough(): void
    {
        $this->deposit(100);

        $this->actingAs($this->treasurer)->post(route('treasury.fund'), [
            'tenant_id' => $this->otherChurch->id,
            'amount' => 250,
            'transfer_date' => '2026-11-02',
            'treasury_account_id' => $this->accounts['safe']->id,
        ])->assertSessionHas('error');

        $this->assertSame(1, TreasuryTransfer::query()->count());
        $this->assertSame(0.0, $this->balance('other_cash'));
    }

    public function test_funding_needs_the_tenants_treasury_cash_account_to_be_mapped(): void
    {
        $this->deposit(500);
        GlMapping::query()->withoutGlobalScopes()->where('tenant_id', $this->otherChurch->id)->where('role', GlMappingRole::TreasuryCash->value)->delete();

        $this->actingAs($this->treasurer)->post(route('treasury.fund'), [
            'tenant_id' => $this->otherChurch->id,
            'amount' => 100,
            'transfer_date' => '2026-11-02',
            'treasury_account_id' => $this->accounts['safe']->id,
        ])->assertSessionHas('error');

        $this->assertSame(500.0, $this->balance('safe'));
    }

    public function test_a_repayment_is_limited_to_what_the_tenant_owes_and_clears_the_advance(): void
    {
        $this->deposit(1000);
        $this->actingAs($this->treasurer)->post(route('treasury.fund'), [
            'tenant_id' => $this->otherChurch->id,
            'amount' => 400,
            'transfer_date' => '2026-11-02',
            'treasury_account_id' => $this->accounts['safe']->id,
        ]);

        $this->requestAs($this->otherChurchAdmin, 'repayment', 500, [], 'other_cash')->assertSessionHas('error');

        $this->requestAs($this->otherChurchAdmin, 'repayment', 400, [], 'other_cash')->assertSessionHas('success');
        $this->accept(TreasuryTransfer::query()->latest('id')->first(), 400)->assertSessionHas('success');

        $this->assertSame(0.0, $this->balance('advances'));
        $this->assertSame(0.0, $this->balance('other_payable'));
        $this->assertSame(0.0, $this->balance('other_cash'));
        $this->assertSame(1000.0, $this->balance('safe'));
    }

    public function test_the_treasurer_moves_money_between_cash_and_bank_in_one_entry(): void
    {
        $this->deposit(1000);

        $this->actingAs($this->treasurer)->post(route('treasury.move'), [
            'amount' => 300,
            'transfer_date' => '2026-11-02',
            'treasury_account_id' => $this->accounts['safe']->id,
            'counter_account_id' => $this->accounts['bank']->id,
        ])->assertSessionHas('success');

        $this->assertSame(700.0, $this->balance('safe'));
        $this->assertSame(300.0, $this->balance('bank'));

        $move = TreasuryTransfer::query()->where('type', 'move')->firstOrFail();
        $this->assertNull($move->tenant_id);
        $entry = DB::table('journal_entries')->where('source_type', 'treasury')->where('source_id', $move->id)->get();
        $this->assertCount(1, $entry);

        // And back again, bank to cash.
        $this->actingAs($this->treasurer)->post(route('treasury.move'), [
            'amount' => 100,
            'transfer_date' => '2026-11-03',
            'treasury_account_id' => $this->accounts['bank']->id,
            'counter_account_id' => $this->accounts['safe']->id,
        ])->assertSessionHas('success');

        $this->assertSame(800.0, $this->balance('safe'));
        $this->assertSame(200.0, $this->balance('bank'));
    }

    public function test_a_move_needs_two_different_accounts_and_enough_money(): void
    {
        $this->deposit(100);

        $this->actingAs($this->treasurer)->post(route('treasury.move'), [
            'amount' => 50,
            'transfer_date' => '2026-11-02',
            'treasury_account_id' => $this->accounts['safe']->id,
            'counter_account_id' => $this->accounts['safe']->id,
        ])->assertSessionHasErrors('counter_account_id');

        $this->actingAs($this->treasurer)->post(route('treasury.move'), [
            'amount' => 500,
            'transfer_date' => '2026-11-02',
            'treasury_account_id' => $this->accounts['safe']->id,
            'counter_account_id' => $this->accounts['bank']->id,
        ])->assertSessionHas('error');

        $this->assertSame(100.0, $this->balance('safe'));
        $this->assertSame(0.0, $this->balance('bank'));
    }

    public function test_a_failure_on_one_side_leaves_no_entry_on_the_other(): void
    {
        GlMapping::query()->withoutGlobalScopes()->where('tenant_id', $this->treasury->id)->where('role', GlMappingRole::TreasuryHeld->value)->delete();
        $this->requestAs($this->churchAdmin, 'deposit', 500);
        $transfer = TreasuryTransfer::query()->firstOrFail();

        $this->accept($transfer, 500)->assertSessionHas('error');

        $this->assertSame(TreasuryTransferStatus::Requested, $transfer->fresh()->status);
        $this->assertSame(0, DB::table('journal_entries')->count());
    }

    public function test_voiding_a_deposit_reverses_both_ledgers(): void
    {
        $transfer = $this->deposit(1000);

        $this->actingAs($this->treasurer)->post(route('treasury.void', $transfer))->assertSessionHas('success');

        $this->assertSame(TreasuryTransferStatus::Voided, $transfer->fresh()->status);
        foreach (['church_receivable', 'church_cash', 'safe', 'held'] as $key) {
            $this->assertSame(0.0, $this->balance($key));
        }
    }

    public function test_voiding_a_deposit_is_refused_once_the_money_has_left_the_safe(): void
    {
        $transfer = $this->deposit(1000);
        $this->actingAs($this->treasurer)->post(route('treasury.move'), [
            'amount' => 1000,
            'transfer_date' => '2026-11-02',
            'treasury_account_id' => $this->accounts['safe']->id,
            'counter_account_id' => $this->accounts['bank']->id,
        ]);

        $this->actingAs($this->treasurer)->post(route('treasury.void', $transfer))->assertSessionHas('error');

        $this->assertSame(TreasuryTransferStatus::Accepted, $transfer->fresh()->status);
        $this->assertSame(1000.0, $this->balance('church_receivable'));
    }

    public function test_the_tenants_books_agree_with_the_treasurys_position(): void
    {
        $this->deposit(1000);
        $this->actingAs($this->treasurer)->post(route('treasury.fund'), [
            'tenant_id' => $this->otherChurch->id,
            'amount' => 400,
            'transfer_date' => '2026-11-02',
            'treasury_account_id' => $this->accounts['safe']->id,
        ]);

        $this->actingAs($this->treasurer)->get(route('treasury.index'))->assertInertia(fn ($page) => $page
            ->where('summary.mode', 'treasury')
            ->has('summary.positions', 2)
            ->where('summary.positions.0.matches', true)
            ->where('summary.positions.1.matches', true));

        $this->actingAs($this->churchAdmin)->get(route('treasury.index'))->assertInertia(fn ($page) => $page
            ->where('summary.mode', 'tenant')
            ->where('summary.held', 1000)
            ->where('summary.owed', 0));
    }

    public function test_only_people_with_the_right_permission_and_tenant_can_act(): void
    {
        $viewer = $this->user('Viewer', $this->church);

        $this->requestAs($viewer, 'deposit', 100)->assertForbidden();
        // The treasurer cannot ask the treasury for money: the treasury is not a depositor.
        $this->requestAs($this->treasurer, 'deposit', 100, [], 'safe')->assertForbidden();

        $this->requestAs($this->churchAdmin, 'deposit', 100);
        $transfer = TreasuryTransfer::query()->firstOrFail();

        // A tenant admin cannot accept their own request, even as an Admin role.
        $this->accept($transfer, 100)->assertSessionHasNoErrors();
        $this->actingAs($this->churchAdmin)->post(route('treasury.accept', $transfer), ['accepted_amount' => 100, 'treasury_account_id' => $this->accounts['safe']->id])->assertForbidden();
        $this->actingAs($this->churchAdmin)->post(route('treasury.fund'), ['tenant_id' => $this->church->id, 'amount' => 1, 'transfer_date' => '2026-11-01', 'treasury_account_id' => $this->accounts['safe']->id])->assertForbidden();
        $this->actingAs($this->churchAdmin)->post(route('treasury.move'), ['amount' => 1, 'transfer_date' => '2026-11-01', 'treasury_account_id' => $this->accounts['safe']->id, 'counter_account_id' => $this->accounts['bank']->id])->assertForbidden();
    }

    public function test_another_tenant_cannot_see_or_decide_a_transfer_it_is_not_part_of(): void
    {
        $this->requestAs($this->churchAdmin, 'deposit', 100);
        $transfer = TreasuryTransfer::query()->firstOrFail();

        $this->actingAs($this->otherChurchAdmin)->post(route('treasury.accept', $transfer), ['accepted_amount' => 100, 'treasury_account_id' => $this->accounts['safe']->id])->assertNotFound();
        $this->actingAs($this->otherChurchAdmin)->post(route('treasury.void', $transfer))->assertNotFound();

        $this->actingAs($this->otherChurchAdmin)->get(route('treasury.index'))->assertInertia(fn ($page) => $page->has('transfers.data', 0));
        $this->actingAs($this->churchAdmin)->get(route('treasury.index'))->assertInertia(fn ($page) => $page->has('transfers.data', 1));
    }

    public function test_an_account_from_another_tenant_is_rejected(): void
    {
        $this->requestAs($this->churchAdmin, 'deposit', 100, [], 'other_cash')->assertSessionHasErrors('tenant_account_id');
        $this->assertSame(0, TreasuryTransfer::query()->count());
    }

    public function test_the_module_must_be_switched_on(): void
    {
        $this->church->update(['modules' => []]);

        $this->actingAs($this->churchAdmin)->get(route('treasury.index'))->assertNotFound();
    }

    public function test_an_invalid_request_is_rejected(): void
    {
        $this->requestAs($this->churchAdmin, 'deposit', 0)->assertSessionHasErrors('amount');
        $this->requestAs($this->churchAdmin, 'deposit', 100, ['transfer_date' => '2999-01-01'])->assertSessionHasErrors('transfer_date');
        $this->requestAs($this->churchAdmin, 'funding', 100)->assertSessionHasErrors('type');
    }

    public function test_a_control_account_cannot_be_the_cash_side_of_a_transfer(): void
    {
        // The tenant cannot take deposit money out of its own "Due from treasury" account.
        $this->requestAs($this->churchAdmin, 'deposit', 100, [], 'church_receivable')->assertSessionHas('error');
        $this->assertSame(0, TreasuryTransfer::query()->count());

        // Nor can the treasurer park received cash in the "Advances to tenants" account.
        $this->requestAs($this->churchAdmin, 'deposit', 100);
        $transfer = TreasuryTransfer::query()->firstOrFail();
        $this->accept($transfer, 100, 'advances')->assertSessionHas('error');
        $this->assertSame(0, DB::table('journal_entries')->count());
        $this->assertSame(TreasuryTransferStatus::Requested, $transfer->fresh()->status);
    }

    public function test_control_accounts_are_not_offered_in_the_pickers(): void
    {
        $this->actingAs($this->churchAdmin)->get(route('treasury.index'))->assertInertia(fn ($page) => $page
            ->where('options.accounts', fn ($accounts) => collect($accounts)->pluck('id')->doesntContain($this->accounts['church_receivable']->id)
                && collect($accounts)->pluck('id')->contains($this->accounts['church_cash']->id)));

        $this->actingAs($this->treasurer)->get(route('treasury.index'))->assertInertia(fn ($page) => $page
            ->where('options.locations', fn ($locations) => collect($locations)->pluck('id')->doesntContain($this->accounts['advances']->id)
                && collect($locations)->pluck('id')->contains($this->accounts['safe']->id)));
    }

    public function test_marking_a_tenant_as_the_treasury_switches_its_module_on(): void
    {
        $this->treasury->update(['modules' => []]);
        $admin = $this->user('Platform Admin', $this->church);

        $this->actingAs($admin)->put(route('platform.tenants.update', $this->treasury), [
            'name' => 'Treasury',
            'slug' => 'treasury',
            'base_currency' => 'EGP',
            'is_treasury' => true,
        ])->assertSessionHasNoErrors();

        $this->assertTrue($this->treasury->fresh()->hasModule(TenantModule::Treasury));
        $this->actingAs($this->treasurer)->get(route('treasury.index'))->assertOk();
    }

    /**
     * Posts a manual entry between two accounts of one tenant: a positive
     * amount debits $cashKey, a negative one credits it.
     */
    private function adjust(string $cashKey, string $offsetKey, float $amount): void
    {
        $cash = $this->accounts[$cashKey];
        $entry = DB::table('journal_entries')->insertGetId([
            'tenant_id' => $cash->tenant_id,
            'date' => '2026-11-01',
            'description' => 'Manual adjustment',
            'source_type' => 'manual',
            'created_by' => $this->treasurer->id,
            'posted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ([[$cash->id, max($amount, 0), max(-$amount, 0)], [$this->accounts[$offsetKey]->id, max(-$amount, 0), max($amount, 0)]] as [$accountId, $debit, $credit]) {
            DB::table('journal_lines')->insert(['journal_entry_id' => $entry, 'account_id' => $accountId, 'debit' => $debit, 'credit' => $credit, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function fund(float $amount, string $location = 'safe', string $date = '2026-11-02')
    {
        return $this->actingAs($this->treasurer)->post(route('treasury.fund'), [
            'tenant_id' => $this->otherChurch->id,
            'amount' => $amount,
            'transfer_date' => $date,
            'treasury_account_id' => $this->accounts[$location]->id,
        ]);
    }

    private function move(float $amount, string $from = 'safe', string $to = 'bank')
    {
        return $this->actingAs($this->treasurer)->post(route('treasury.move'), [
            'amount' => $amount,
            'transfer_date' => '2026-11-02',
            'treasury_account_id' => $this->accounts[$from]->id,
            'counter_account_id' => $this->accounts[$to]->id,
        ]);
    }

    public function test_voiding_a_withdrawal_is_refused_once_the_tenant_has_spent_the_money(): void
    {
        $this->adjust('church_cash', 'church_payable', 2000);
        $this->deposit(1000);
        $this->requestAs($this->churchAdmin, 'withdrawal', 400);
        $withdrawal = TreasuryTransfer::query()->latest('id')->first();
        $this->accept($withdrawal, 400)->assertSessionHas('success');

        // The tenant spends nearly everything it holds.
        $this->adjust('church_cash', 'church_payable', -1300);

        $this->actingAs($this->treasurer)->post(route('treasury.void', $withdrawal))->assertSessionHas('error');
        $this->assertSame(TreasuryTransferStatus::Accepted, $withdrawal->fresh()->status);

        $this->adjust('church_cash', 'church_payable', 1300);
        $this->actingAs($this->treasurer)->post(route('treasury.void', $withdrawal))->assertSessionHas('success');

        // Back to the state right after the deposit.
        $this->assertSame(1000.0, $this->balance('church_receivable'));
        $this->assertSame(-1000.0, $this->balance('held'));
        $this->assertSame(1000.0, $this->balance('safe'));
    }

    public function test_voiding_a_funding_is_refused_once_the_tenant_has_spent_it_and_otherwise_reverses_both_ledgers(): void
    {
        $this->deposit(1000);
        $this->fund(400)->assertSessionHas('success');
        $funding = TreasuryTransfer::query()->where('type', 'funding')->firstOrFail();

        $this->adjust('other_cash', 'other_receivable', -300);
        $this->actingAs($this->treasurer)->post(route('treasury.void', $funding))->assertSessionHas('error');

        $this->adjust('other_cash', 'other_receivable', 300);
        $this->actingAs($this->treasurer)->post(route('treasury.void', $funding))->assertSessionHas('success');

        $this->assertSame(0.0, $this->balance('advances'));
        $this->assertSame(0.0, $this->balance('other_payable'));
        $this->assertSame(1000.0, $this->balance('safe'));
        $this->assertSame(0.0, $this->balance('other_cash'));
    }

    public function test_voiding_a_repayment_brings_the_advance_back(): void
    {
        $this->deposit(1000);
        $this->fund(400);
        $this->requestAs($this->otherChurchAdmin, 'repayment', 400, [], 'other_cash');
        $repayment = TreasuryTransfer::query()->latest('id')->first();
        $this->accept($repayment, 400)->assertSessionHas('success');

        $this->actingAs($this->treasurer)->post(route('treasury.void', $repayment))->assertSessionHas('success');

        $this->assertSame(400.0, $this->balance('advances'));
        $this->assertSame(-400.0, $this->balance('other_payable'));
        $this->assertSame(600.0, $this->balance('safe'));
    }

    public function test_voiding_a_move_puts_the_money_back_and_is_refused_when_the_destination_spent_it(): void
    {
        $this->deposit(1000);
        $this->move(300)->assertSessionHas('success');
        $move = TreasuryTransfer::query()->where('type', 'move')->firstOrFail();

        $this->move(250, 'bank', 'safe')->assertSessionHas('success');
        $this->actingAs($this->treasurer)->post(route('treasury.void', $move))->assertSessionHas('error');

        $this->assertSame(TreasuryTransferStatus::Accepted, $move->fresh()->status);

        $this->move(250)->assertSessionHas('success');
        $this->actingAs($this->treasurer)->post(route('treasury.void', $move))->assertSessionHas('success');
        $this->assertSame(1000.0, $this->balance('safe'));
        $this->assertSame(0.0, $this->balance('bank'));
    }

    public function test_a_transfer_cannot_be_voided_twice_or_before_it_is_accepted(): void
    {
        $this->requestAs($this->churchAdmin, 'deposit', 500);
        $pending = TreasuryTransfer::query()->firstOrFail();
        $this->actingAs($this->treasurer)->post(route('treasury.void', $pending))->assertSessionHas('error');

        $this->accept($pending, 500);
        $this->actingAs($this->treasurer)->post(route('treasury.void', $pending))->assertSessionHas('success');
        $this->actingAs($this->treasurer)->post(route('treasury.void', $pending))->assertSessionHas('error');
        $this->assertSame(0.0, $this->balance('safe'));
    }

    public function test_other_roles_cannot_reject_void_or_open_the_treasury(): void
    {
        $viewer = $this->user('Viewer', $this->church);
        $transfer = $this->deposit(500);

        $this->actingAs($this->churchAdmin)->post(route('treasury.reject', $transfer))->assertForbidden();
        $this->actingAs($this->churchAdmin)->post(route('treasury.void', $transfer))->assertForbidden();
        $this->actingAs($viewer)->get(route('treasury.index'))->assertForbidden();
        $this->assertSame(TreasuryTransferStatus::Accepted, $transfer->fresh()->status);
    }

    public function test_a_tenant_admin_does_not_hold_the_manage_permission_even_inside_the_treasury(): void
    {
        $this->assertFalse($this->user('Admin', $this->treasury)->can('treasury.manage'));
        $this->assertFalse($this->user('Super Admin', $this->treasury)->can('treasury.manage'));
        $this->assertTrue($this->treasurer->can('treasury.manage'));
    }

    public function test_a_withdrawal_is_refused_when_the_chosen_safe_does_not_hold_enough(): void
    {
        $this->deposit(1000);
        $this->move(800);

        $this->requestAs($this->churchAdmin, 'withdrawal', 500);
        $withdrawal = TreasuryTransfer::query()->latest('id')->first();

        $this->accept($withdrawal, 500)->assertSessionHas('error');
        $this->assertSame(TreasuryTransferStatus::Requested, $withdrawal->fresh()->status);

        // The bank only received its 800 on the 2nd, so it cannot pay out on the 1st.
        $this->accept($withdrawal, 500, 'bank')->assertSessionHas('error');
        $this->accept($withdrawal, 500, 'bank', '2026-11-02')->assertSessionHas('success');
    }

    public function test_two_pending_withdrawals_cannot_together_exceed_what_is_held(): void
    {
        $this->deposit(1000);
        $this->requestAs($this->churchAdmin, 'withdrawal', 700)->assertSessionHas('success');
        $first = TreasuryTransfer::query()->latest('id')->first();
        // The same content within a minute is answered by the idempotency guard instead.
        $this->travel(61)->seconds();
        $this->requestAs($this->churchAdmin, 'withdrawal', 700)->assertSessionHas('success');
        $second = TreasuryTransfer::query()->latest('id')->first();

        $this->accept($first, 700)->assertSessionHas('success');
        $this->accept($second, 700)->assertSessionHas('error');

        $this->assertSame(TreasuryTransferStatus::Requested, $second->fresh()->status);
        $this->assertSame(-300.0, $this->balance('held'));
    }

    public function test_accounts_in_different_currencies_are_refused(): void
    {
        $this->requestAs($this->churchAdmin, 'deposit', 100);
        $transfer = TreasuryTransfer::query()->firstOrFail();
        $this->accounts['safe']->update(['currency' => 'USD']);

        $this->accept($transfer, 100)->assertSessionHas('error');
        $this->assertSame(0, DB::table('journal_entries')->count());
    }

    public function test_a_tenant_with_a_different_base_currency_is_refused(): void
    {
        $this->deposit(500);
        $this->otherChurch->update(['base_currency' => 'USD']);

        $this->fund(100)->assertSessionHas('error');
        $this->assertSame(500.0, $this->balance('safe'));
    }

    public function test_a_request_cannot_be_accepted_after_the_tenant_was_deactivated_or_left_the_treasury(): void
    {
        $this->requestAs($this->churchAdmin, 'deposit', 100);
        $transfer = TreasuryTransfer::query()->firstOrFail();

        $this->church->update(['is_active' => false]);
        $this->accept($transfer, 100)->assertSessionHas('error');

        $this->church->update(['is_active' => true, 'modules' => []]);
        $this->accept($transfer, 100)->assertSessionHas('error');

        $this->assertSame(0, DB::table('journal_entries')->count());
    }

    public function test_a_mapping_that_changed_after_the_request_is_used_at_acceptance(): void
    {
        $this->requestAs($this->churchAdmin, 'deposit', 100);
        $transfer = TreasuryTransfer::query()->firstOrFail();
        $other = $this->account($this->church, '1620', 'Due from treasury (new)', AccountType::Asset);
        GlMapping::query()->withoutGlobalScopes()->where('tenant_id', $this->church->id)->where('role', GlMappingRole::TreasuryReceivable->value)->update(['account_id' => $other->id]);

        $this->accept($transfer, 100)->assertSessionHas('success');

        $this->assertSame(100.0, DB::table('journal_lines')->where('account_id', $other->id)->sum('debit') + 0.0);
        $this->assertSame(0.0, $this->balance('church_receivable'));
    }

    public function test_the_dashboard_flags_a_tenant_whose_books_do_not_agree(): void
    {
        $this->deposit(1000);
        // Someone posts straight to the tenant's "due from treasury" account, bypassing the treasury.
        $this->adjust('church_receivable', 'church_payable', 50);

        $this->actingAs($this->treasurer)->get(route('treasury.index'))->assertInertia(fn ($page) => $page
            ->where('summary.positions.0.matches', false)
            ->where('summary.positions.0.held', 1000)
            ->where('summary.positions.0.tenant_due_from', 1050));
    }

    public function test_nobody_can_decide_their_own_request_even_when_they_belong_to_both_tenants(): void
    {
        $both = $this->user('Treasurer', $this->church);
        $both->assignRole('Admin');
        $both->tenants()->syncWithoutDetaching([$this->treasury->id]);

        $this->requestAs($both, 'deposit', 100)->assertSessionHas('success');
        $transfer = TreasuryTransfer::query()->firstOrFail();

        $this->withSession(['active_tenant_id' => $this->treasury->id])->actingAs($both)
            ->post(route('treasury.accept', $transfer), ['accepted_amount' => 100, 'treasury_account_id' => $this->accounts['safe']->id])
            ->assertSessionHas('error');
        $this->withSession(['active_tenant_id' => $this->treasury->id])->actingAs($both)->post(route('treasury.reject', $transfer))->assertSessionHas('error');
        $this->assertSame(TreasuryTransferStatus::Requested, $transfer->fresh()->status);

        // Someone else can.
        $this->accept($transfer, 100)->assertSessionHas('success');
    }

    public function test_a_platform_admin_without_a_switched_in_tenant_can_decide_a_request(): void
    {
        $platformAdmin = User::factory()->create();
        $platformAdmin->assignRole('Platform Admin');
        $this->requestAs($this->churchAdmin, 'deposit', 100);
        $transfer = TreasuryTransfer::query()->firstOrFail();

        $this->actingAs($platformAdmin)->post(route('treasury.accept', $transfer), ['accepted_amount' => 100, 'treasury_account_id' => $this->accounts['safe']->id])
            ->assertSessionHas('success');

        $this->assertSame(100.0, $this->balance('safe'));
    }

    public function test_the_treasury_cannot_stop_being_the_treasury_while_it_has_transfers(): void
    {
        $payload = ['name' => 'Treasury', 'slug' => 'treasury', 'base_currency' => 'EGP', 'is_treasury' => false];
        $admin = $this->user('Platform Admin', $this->church);

        $this->requestAs($this->churchAdmin, 'deposit', 100);
        $this->actingAs($admin)->put(route('platform.tenants.update', $this->treasury), $payload)->assertSessionHasErrors('is_treasury');
        $this->assertTrue($this->treasury->fresh()->is_treasury);

        TreasuryTransfer::query()->delete();
        $this->actingAs($admin)->put(route('platform.tenants.update', $this->treasury), $payload)->assertSessionHasNoErrors();
        $this->assertFalse($this->treasury->fresh()->is_treasury);
    }

    public function test_an_account_a_transfer_points_at_cannot_be_deleted(): void
    {
        $spare = $this->account($this->church, '1011', 'Spare cash', AccountType::Asset);
        $this->accounts['spare'] = $spare;
        $this->requestAs($this->churchAdmin, 'deposit', 100, [], 'spare');
        $transfer = TreasuryTransfer::query()->firstOrFail();
        $this->actingAs($this->treasurer)->post(route('treasury.reject', $transfer));

        $this->actingAs($this->churchAdmin)->delete(route('accounts.destroy', $spare))->assertSessionHas('error');

        $this->assertDatabaseHas('accounts', ['id' => $spare->id]);
    }

    public function test_the_trial_balance_reflects_a_treasury_transfer_in_both_ledgers(): void
    {
        $this->deposit(1000);
        $query = ['from' => '2026-01-01', 'to' => '2026-12-31'];
        $row = fn ($rows, string $code) => collect($rows)->firstWhere('code', $code);

        $this->actingAs($this->treasurer)->get(route('reports.trial-balance', $query))->assertInertia(fn ($page) => $page
            ->where('report.is_balanced', true)
            ->where('report.rows', fn ($rows) => $row($rows, '1010')['closing_debit'] == 1000 && $row($rows, '2100')['closing_credit'] == 1000));

        $this->actingAs($this->churchAdmin)->get(route('reports.trial-balance', $query))->assertInertia(fn ($page) => $page
            ->where('report.is_balanced', true)
            ->where('report.rows', fn ($rows) => $row($rows, '1600')['closing_debit'] == 1000 && $row($rows, '1010')['closing_credit'] == 1000));
    }

    public function test_the_treasurer_books_an_accepted_request_on_the_day_the_money_changed_hands(): void
    {
        $transfer = $this->deposit(500, null, 'safe', '2026-11-05');

        $this->assertSame('2026-11-05', $transfer->transfer_date->toDateString());
        $dates = DB::table('journal_entries')->where('source_type', 'treasury')->pluck('date')->map(fn ($date) => substr((string) $date, 0, 10))->unique()->values()->all();
        $this->assertSame(['2026-11-05'], $dates);
    }

    public function test_a_back_dated_payment_cannot_spend_money_that_only_arrived_later(): void
    {
        $this->deposit(300, null, 'safe', '2026-11-01');
        $this->fund(250, 'safe', '2026-11-03')->assertSessionHas('success');
        $this->deposit(1000, null, 'safe', '2026-11-10');

        // 1,050 sits in the safe today, but only 50 of it was there between the 3rd and the 10th.
        $this->fund(100, 'safe', '2026-11-02')->assertSessionHas('error');
        $this->fund(40, 'safe', '2026-11-02')->assertSessionHas('success');
        // Only 10 is now left in the safe from the 3rd to the 10th, so a 100 move on the 2nd is refused too.
        $this->move(100, 'safe', 'bank')->assertSessionHas('error');
        $this->move(10, 'safe', 'bank')->assertSessionHas('success');
    }

    public function test_the_audit_trail_of_a_transfer_is_written_to_both_ledgers(): void
    {
        $transfer = $this->deposit(500);

        $rows = DB::table('audit_logs')->where('auditable_type', TreasuryTransfer::class)->where('auditable_id', $transfer->id)->get();

        $this->assertEqualsCanonicalizing([$this->church->id, $this->treasury->id], $rows->where('action', 'updated')->pluck('tenant_id')->all());
        $this->assertEqualsCanonicalizing([$this->church->id, $this->treasury->id], $rows->where('action', 'created')->pluck('tenant_id')->all());
    }

    public function test_the_database_allows_only_one_treasury(): void
    {
        $this->expectException(QueryException::class);

        Tenant::create(['name' => 'Second', 'slug' => 'second', 'base_currency' => 'EGP', 'is_treasury' => true]);
    }

    public function test_un_marking_a_treasury_lets_another_tenant_take_the_role(): void
    {
        $this->treasury->update(['is_treasury' => false]);

        $this->church->update(['is_treasury' => true]);

        $this->assertTrue($this->church->fresh()->is_treasury);
        $this->assertFalse($this->treasury->fresh()->is_treasury);
    }

    public function test_transfer_dates_must_be_sensible(): void
    {
        $this->requestAs($this->churchAdmin, 'deposit', 100, ['transfer_date' => '1990-01-01'])->assertSessionHasErrors('transfer_date');
    }

    /**
     * @return array<string, mixed>
     */
    private function unmarkTreasuryPayload(): array
    {
        return ['name' => 'Treasury', 'slug' => 'treasury', 'base_currency' => 'EGP', 'modules' => ['treasury'], 'is_treasury' => false];
    }

    public function test_the_treasury_cannot_stop_being_one_while_it_holds_money_for_a_tenant(): void
    {
        $this->deposit(500);
        $admin = $this->user('Platform Admin', $this->church);

        $this->actingAs($admin)->put(route('platform.tenants.update', $this->treasury), $this->unmarkTreasuryPayload())->assertSessionHasErrors('is_treasury');

        $this->assertTrue($this->treasury->fresh()->is_treasury);
    }

    public function test_the_treasury_cannot_stop_being_one_with_a_request_waiting(): void
    {
        $this->requestAs($this->churchAdmin, 'deposit', 100)->assertSessionHasNoErrors();
        $admin = $this->user('Platform Admin', $this->church);

        $this->actingAs($admin)->put(route('platform.tenants.update', $this->treasury), $this->unmarkTreasuryPayload())->assertSessionHasErrors('is_treasury');
    }

    public function test_a_settled_treasury_can_stop_being_one(): void
    {
        $transfer = $this->deposit(500);
        $this->actingAs($this->treasurer)->post(route('treasury.void', $transfer))->assertSessionHas('success');
        $admin = $this->user('Platform Admin', $this->church);

        $this->actingAs($admin)->put(route('platform.tenants.update', $this->treasury), $this->unmarkTreasuryPayload())->assertSessionHasNoErrors();

        $this->assertFalse($this->treasury->fresh()->is_treasury);
    }

    public function test_a_viewer_cannot_accept_fund_or_move(): void
    {
        $this->requestAs($this->churchAdmin, 'deposit', 100);
        $transfer = TreasuryTransfer::query()->firstOrFail();
        $viewer = $this->user('Viewer', $this->treasury);

        $this->actingAs($viewer)->post(route('treasury.accept', $transfer), ['accepted_amount' => 100, 'treasury_account_id' => $this->accounts['safe']->id])->assertForbidden();
        $this->actingAs($viewer)->post(route('treasury.fund'), ['tenant_id' => $this->church->id, 'amount' => 1, 'transfer_date' => '2026-11-01', 'treasury_account_id' => $this->accounts['safe']->id])->assertForbidden();
        $this->actingAs($viewer)->post(route('treasury.move'), ['amount' => 1, 'transfer_date' => '2026-11-01', 'treasury_account_id' => $this->accounts['safe']->id, 'counter_account_id' => $this->accounts['bank']->id])->assertForbidden();
    }

    public function test_only_one_tenant_can_be_the_treasury(): void
    {
        $admin = $this->user('Platform Admin', $this->church);

        $this->actingAs($admin)->put(route('platform.tenants.update', $this->church), [
            'name' => 'St. Mary',
            'slug' => 'st-mary',
            'base_currency' => 'EGP',
            'is_treasury' => true,
        ])->assertSessionHasErrors('is_treasury');

        $this->assertFalse($this->church->fresh()->is_treasury);
    }

    /**
     * @return array<int, array{0: string}>
     */
    public static function platformRoles(): array
    {
        return [['Platform Admin'], ['Portal Manager']];
    }

    #[DataProvider('platformRoles')]
    public function test_a_platform_user_with_no_service_switched_in_can_manage_the_treasury(string $role): void
    {
        $platform = User::factory()->create(['tenant_id' => null]);
        $platform->assignRole($role);
        $this->deposit(1000);

        $this->actingAs($platform)->get(route('treasury.index'))->assertInertia(fn ($page) => $page->where('canManage', true));

        $this->actingAs($platform)->post(route('treasury.fund'), [
            'tenant_id' => $this->otherChurch->id, 'amount' => 50, 'transfer_date' => '2026-11-02', 'treasury_account_id' => $this->accounts['safe']->id,
        ])->assertSessionHas('success');

        $this->actingAs($platform)->post(route('treasury.move'), [
            'amount' => 10, 'transfer_date' => '2026-11-02', 'treasury_account_id' => $this->accounts['safe']->id, 'counter_account_id' => $this->accounts['bank']->id,
        ])->assertSessionHas('success');
    }

    #[DataProvider('platformRoles')]
    public function test_a_platform_user_can_decide_and_void_while_switched_into_another_service(string $role): void
    {
        $platform = User::factory()->create(['tenant_id' => null]);
        $platform->assignRole($role);

        $this->requestAs($this->churchAdmin, 'deposit', 300)->assertSessionHasNoErrors();
        $transfer = TreasuryTransfer::query()->latest('id')->first();

        $this->actingAs($platform)->withSession(['acting_tenant_id' => $this->otherChurch->id])
            ->post(route('treasury.accept', $transfer), ['accepted_amount' => 300, 'treasury_account_id' => $this->accounts['safe']->id])
            ->assertSessionHas('success');

        $this->actingAs($platform)->withSession(['acting_tenant_id' => $this->otherChurch->id])
            ->post(route('treasury.void', $transfer))
            ->assertSessionHas('success');
    }

    public function test_a_platform_user_is_not_blocked_from_deciding_a_request_they_made(): void
    {
        $platform = User::factory()->create(['tenant_id' => null]);
        $platform->assignRole('Platform Admin');
        $session = ['acting_tenant_id' => $this->church->id];

        $this->actingAs($platform)->withSession($session)->post(route('treasury.request'), [
            'type' => 'deposit', 'amount' => 200, 'transfer_date' => '2026-11-01', 'tenant_account_id' => $this->accounts['church_cash']->id,
        ])->assertSessionHasNoErrors();
        $transfer = TreasuryTransfer::query()->latest('id')->first();

        $this->actingAs($platform)->post(route('treasury.accept', $transfer), ['accepted_amount' => 200, 'treasury_account_id' => $this->accounts['safe']->id])
            ->assertSessionHas('success');
    }
}
