<?php

namespace Tests\Feature;

use App\DTOs\CreateJournalEntryData;
use App\DTOs\JournalLineData;
use App\Enums\AccountType;
use App\Enums\JournalImportStatus;
use App\Enums\JournalSourceType;
use App\Exceptions\PeriodLockedException;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\CostCenter;
use App\Models\Expense;
use App\Models\FixedAsset;
use App\Models\JournalImport;
use App\Models\Tenant;
use App\Models\User;
use App\Services\JournalImportService;
use App\Services\JournalService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PeriodLockTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Tenant $tenant;

    private Account $cash;

    private Account $capital;

    private CostCenter $center;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo('2026-03-15 10:00:00');
        $this->seed(RolePermissionSeeder::class);

        $this->tenant = Tenant::create(['name' => 'Test Co', 'slug' => 'test-co']);
        $this->user = $this->userWithRole('Super Admin');
        $this->cash = $this->account('1000', 'Cash', AccountType::Asset, 'debit');
        $this->capital = $this->account('3000', 'Capital', AccountType::Equity, 'credit');
        $this->center = CostCenter::create(['tenant_id' => $this->tenant->id, 'name' => 'Admin', 'type' => 'cost']);
    }

    private function userWithRole(string $role, ?Tenant $tenant = null): User
    {
        $user = User::factory()->create(['tenant_id' => ($tenant ?? $this->tenant)->id]);
        $user->assignRole($role);

        return $user;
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

    private function lock(?string $date)
    {
        return $this->actingAs($this->user)->put(route('period-lock.update'), ['lock_date' => $date]);
    }

    private function postManualEntry(string $date)
    {
        return $this->actingAs($this->user)->post(route('journals.store'), [
            'date' => $date,
            'description' => 'Owner deposit',
            'lines' => [
                ['account_id' => $this->cash->id, 'debit' => 100, 'credit' => 0, 'cost_center_id' => $this->center->id],
                ['account_id' => $this->capital->id, 'debit' => 0, 'credit' => 100, 'cost_center_id' => $this->center->id],
            ],
        ]);
    }

    public function test_the_lock_can_be_set_moved_back_and_cleared_and_each_change_is_audited(): void
    {
        $this->lock('2026-02-28')->assertSessionHas('success');
        $this->lock('2026-01-31')->assertSessionHas('success');
        $this->lock(null)->assertSessionHas('success');

        $this->assertNull($this->tenant->refresh()->lock_date);

        $changes = AuditLog::where('action', 'period_lock')->orderBy('id')->get();
        $this->assertSame([null, '2026-02-28', '2026-01-31'], $changes->map(fn (AuditLog $log) => $log->before['lock_date'])->all());
        $this->assertSame(['2026-02-28', '2026-01-31', null], $changes->map(fn (AuditLog $log) => $log->after['lock_date'])->all());
        $this->assertSame([$this->user->id], $changes->pluck('user_id')->unique()->all());
        $this->assertSame([$this->tenant->id], $changes->pluck('tenant_id')->unique()->all());
    }

    public function test_saving_the_same_date_again_records_nothing(): void
    {
        $this->lock('2026-02-28');
        $this->lock('2026-02-28');

        $this->assertSame(1, AuditLog::where('action', 'period_lock')->count());
    }

    public function test_the_screen_shows_the_current_lock_and_its_history(): void
    {
        $this->lock('2026-02-28');

        $this->actingAs($this->user)->get(route('period-lock.show'))->assertInertia(fn ($page) => $page
            ->component('Accounting/PeriodLock/Index')
            ->where('lockDate', '2026-02-28')
            ->where('history.0.to', '2026-02-28')
            ->where('history.0.from', null)
            ->where('history.0.user', $this->user->name)
        );
    }

    public function test_a_lock_date_after_today_is_rejected(): void
    {
        $this->lock('2026-03-16')->assertSessionHasErrors('lock_date');

        $this->assertNull($this->tenant->refresh()->lock_date);
    }

    public function test_only_users_with_the_permission_can_see_or_change_the_lock(): void
    {
        foreach (['Accountant', 'Viewer'] as $role) {
            $user = $this->userWithRole($role);

            $this->actingAs($user)->get(route('period-lock.show'))->assertForbidden();
            $this->actingAs($user)->put(route('period-lock.update'), ['lock_date' => '2026-02-28'])->assertForbidden();
        }

        $this->actingAs($this->userWithRole('Admin'))->get(route('period-lock.show'))->assertOk();
        $this->assertNull($this->tenant->refresh()->lock_date);
    }

    public function test_a_journal_entry_on_the_lock_date_is_rejected_and_the_next_day_posts(): void
    {
        $this->lock('2026-02-28');

        $this->postManualEntry('2026-02-28')->assertSessionHasErrors([
            'date' => "Test Co's books are closed up to 2026-02-28, so nothing dated 2026-02-28 can be posted. Use a later date, or ask for the period to be reopened.",
        ]);
        $this->assertDatabaseCount('journal_entries', 0);

        $this->postManualEntry('2026-03-01')->assertSessionHasNoErrors();
        $this->assertDatabaseCount('journal_entries', 1);
    }

    public function test_a_date_written_in_another_format_is_still_checked(): void
    {
        $this->lock('2026-02-28');

        $this->postManualEntry('28 February 2026')->assertSessionHasErrors('date');

        $this->assertDatabaseCount('journal_entries', 0);
    }

    public function test_reopening_lets_the_date_be_posted_again(): void
    {
        $this->lock('2026-02-28');
        $this->lock('2026-01-31');

        $this->postManualEntry('2026-02-10')->assertSessionHasNoErrors();

        $this->assertDatabaseCount('journal_entries', 1);
    }

    public function test_one_services_lock_does_not_close_another_services_books(): void
    {
        $other = Tenant::create(['name' => 'Other Co', 'slug' => 'other-co']);
        $this->actingAs($this->userWithRole('Super Admin', $other))->put(route('period-lock.update'), ['lock_date' => '2026-02-28']);

        $this->postManualEntry('2026-02-10')->assertSessionHasNoErrors();

        $this->assertNull($this->tenant->refresh()->lock_date);
    }

    public function test_the_ledger_service_itself_refuses_a_locked_date(): void
    {
        $this->lock('2026-02-28');

        $this->expectException(PeriodLockedException::class);

        app(JournalService::class)->postJournalEntry(new CreateJournalEntryData(
            date: '2026-02-01',
            description: 'Direct posting',
            reference: null,
            sourceType: JournalSourceType::Manual,
            sourceId: null,
            createdBy: $this->user->id,
            lines: [
                new JournalLineData(accountId: $this->cash->id, debit: 10, credit: 0),
                new JournalLineData(accountId: $this->capital->id, debit: 0, credit: 10),
            ],
        ));
    }

    public function test_approving_a_locked_expense_flashes_the_reason_and_leaves_it_pending(): void
    {
        $rent = $this->account('5000', 'Rent', AccountType::Expense, 'debit');
        $payable = $this->account('2000', 'Payable', AccountType::Liability, 'credit');
        $this->actingAs($this->user)->post(route('expenses.store'), [
            'description' => 'February rent',
            'account_id' => $rent->id,
            'amount' => 50,
            'date' => '2026-02-01',
            'cost_center_id' => $this->center->id,
            'payable_account_id' => $payable->id,
        ])->assertSessionHasNoErrors();
        $expense = Expense::firstOrFail();
        $this->lock('2026-02-28');

        $this->actingAs($this->user)->post(route('expenses.approve', $expense))->assertRedirect()->assertSessionHas('error');

        $this->assertSame('pending', $expense->refresh()->status->value);
        $this->assertDatabaseCount('journal_entries', 0);
    }

    public function test_an_account_with_an_opening_balance_is_not_created_when_today_is_locked(): void
    {
        $this->lock('2026-03-15');

        $this->actingAs($this->user)->post(route('accounts.store'), [
            'code' => '1200',
            'name' => 'Safe',
            'type' => 'asset',
            'normal_balance' => 'debit',
            'currency' => 'EGP',
            'is_active' => true,
            'opening_balance' => 500,
        ])->assertRedirect()->assertSessionHas('error');

        $this->assertDatabaseMissing('accounts', ['code' => '1200']);
        $this->assertDatabaseCount('journal_entries', 0);
    }

    public function test_posting_from_a_locked_bank_transaction_flashes_the_reason(): void
    {
        $this->actingAs($this->user);
        $bankAccount = BankAccount::create(['tenant_id' => $this->tenant->id, 'name' => 'Main', 'account_id' => $this->cash->id]);
        $transaction = BankTransaction::create(['bank_account_id' => $bankAccount->id, 'date' => '2026-02-20', 'description' => 'Deposit', 'amount' => 25]);
        $this->lock('2026-02-28');

        $this->actingAs($this->user)->post(route('bank-transactions.create-and-match', $transaction), [
            'offset_account_id' => $this->capital->id,
            'description' => 'Deposit',
        ])->assertRedirect()->assertSessionHas('error');

        $this->assertDatabaseCount('journal_entries', 0);
    }

    public function test_running_depreciation_for_a_locked_month_says_the_books_are_closed(): void
    {
        FixedAsset::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Laptop',
            'purchase_date' => '2025-01-01',
            'cost' => 1200,
            'salvage_value' => 0,
            'useful_life_years' => 2,
            'depreciation_method' => 'straight_line',
            'asset_account_id' => $this->account('1500', 'Equipment', AccountType::Asset, 'debit')->id,
            'depreciation_account_id' => $this->account('6200', 'Depreciation', AccountType::Expense, 'debit')->id,
            'accumulated_depreciation_account_id' => $this->account('1510', 'Accumulated', AccountType::Asset, 'credit')->id,
        ]);
        $this->lock('2026-02-28');

        $this->actingAs($this->user)->post(route('fixed-assets.run-depreciation'), ['month' => '2026-02'])
            ->assertSessionHas('error', fn (string $message) => str_contains($message, 'closed up to 2026-02-28'))
            ->assertSessionMissing('success');

        $this->assertDatabaseCount('journal_entries', 0);
    }

    private function upload(string $rows)
    {
        $header = "entry,date,description,reference,account_code,debit,credit,cost_center,line_description\n";

        return $this->actingAs($this->user)->post(route('journals.import'), [
            'file' => UploadedFile::fake()->createWithContent('journals.csv', $header.$rows),
        ]);
    }

    public function test_the_import_preview_reports_each_entry_dated_in_a_locked_period(): void
    {
        $this->lock('2026-02-28');

        $this->upload(
            "1,2026-02-28,Old,,1000,10,0,Admin,\n1,2026-02-28,Old,,3000,0,10,Admin,\n".
            "2,2026-03-01,New,,1000,10,0,Admin,\n2,2026-03-01,New,,3000,0,10,Admin,\n"
        )->assertSessionHasErrors('file');

        $error = session('errors')->first('file');
        $this->assertStringContainsString('Entry "1" (row 2)', $error);
        $this->assertStringContainsString('closed up to 2026-02-28', $error);
        $this->assertStringNotContainsString('Entry "2"', $error);
        $this->assertDatabaseCount('journal_imports', 0);
    }

    public function test_a_lock_set_after_the_preview_fails_the_save_with_the_reason(): void
    {
        Queue::fake();
        $this->upload("1,2026-02-10,Old,,1000,10,0,Admin,\n1,2026-02-10,Old,,3000,0,10,Admin,\n")->assertSessionHasNoErrors();
        $import = JournalImport::firstOrFail();
        $this->actingAs($this->user)->post(route('journals.import.confirm', $import));
        $this->lock('2026-02-28');

        app(JournalImportService::class)->run($import->id);

        $import->refresh();
        $this->assertSame(JournalImportStatus::Failed, $import->status);
        $this->assertStringContainsString('closed up to 2026-02-28', $import->errors[0]);
        $this->assertDatabaseCount('journal_entries', 0);
    }
}
