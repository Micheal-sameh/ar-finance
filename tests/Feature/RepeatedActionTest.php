<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Enums\GlMappingRole;
use App\Models\Account;
use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\Bill;
use App\Models\Client;
use App\Models\CostCenter;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\FixedAsset;
use App\Models\GlMapping;
use App\Models\Invoice;
use App\Models\PayrollRun;
use App\Models\PurchaseOrder;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vendor;
use App\Modules\Booking\DTOs\CreateBookingData;
use App\Modules\Booking\Exceptions\BookingConflictException;
use App\Modules\Booking\Models\BookableItem;
use App\Modules\Booking\Models\Booking;
use App\Modules\Booking\Services\BookingService;
use App\Modules\Donations\DTOs\CreateDonationData;
use App\Modules\Donations\Models\Donation;
use App\Modules\Donations\Services\DonationService;
use App\Services\BankReconciliationService;
use App\Services\BillService;
use App\Services\CurrencyRevaluationService;
use App\Services\ExpenseService;
use App\Services\FixedAssetService;
use App\Services\InvoiceService;
use App\Services\PayrollRunService;
use App\Services\PurchaseOrderService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

/**
 * Two requests can load the same record before either has written to it. Each
 * test plays that out: the second caller holds an out-of-date copy, or a
 * competing action lands just before the write.
 */
class RepeatedActionTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Account $asset;

    private Account $other;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(['*' => Http::response('', 404)]);
        $this->seed(RolePermissionSeeder::class);

        $this->tenant = Tenant::create(['name' => 'Test Co', 'slug' => 'test-co', 'base_currency' => 'EGP', 'modules' => ['donations']]);
        $user = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $user->assignRole('Super Admin');
        $this->actingAs($user);

        $this->asset = $this->account('1000', AccountType::Asset);
        $this->other = $this->account('5000', AccountType::Expense);
        GlMapping::create(['tenant_id' => $this->tenant->id, 'role' => GlMappingRole::BookingCashPayment, 'account_id' => $this->asset->id]);
    }

    public function test_a_booking_is_reversed_once(): void
    {
        $booking = $this->book();
        [$first, $second] = $this->twoCopies($booking);
        app(BookingService::class)->cancel($first);

        $this->assertRefused(fn () => app(BookingService::class)->cancel($second));
    }

    public function test_an_exclusive_slot_taken_while_booking_is_refused(): void
    {
        $item = $this->item();
        $this->whenTheWriteStarts(fn () => Booking::create([
            'tenant_id' => $this->tenant->id,
            'bookable_item_id' => $item->id,
            'user_id' => auth()->id(),
            'starts_at' => '2027-01-10 10:00:00',
            'ends_at' => '2027-01-10 12:00:00',
            'price' => 0,
            'status' => 'paid',
            'payment_method' => 'cash',
        ]));

        $this->expectException(BookingConflictException::class);

        $this->book($item);
    }

    public function test_a_donation_is_reversed_once(): void
    {
        [$first, $second] = $this->twoCopies($this->donation());
        app(DonationService::class)->reverse($first, auth()->id());

        $this->assertRefused(fn () => app(DonationService::class)->reverse($second, auth()->id()));
    }

    public function test_a_cancelled_donation_cannot_be_reopened_by_a_late_request(): void
    {
        [$first, $second] = $this->twoCopies($this->donation());
        app(DonationService::class)->reverse($first, auth()->id());

        $this->assertRefused(fn () => app(DonationService::class)->requestCancel($second, auth()->id(), null));
    }

    public function test_a_late_rejection_does_not_reopen_an_approved_cancellation(): void
    {
        $donation = app(DonationService::class)->requestCancel($this->donation(), auth()->id(), null);
        [$first, $second] = $this->twoCopies($donation);
        app(DonationService::class)->approveCancel($first, auth()->id());

        $this->assertRefused(fn () => app(DonationService::class)->rejectCancel($second));
    }

    public function test_an_invoice_is_posted_once_and_not_voided_afterwards(): void
    {
        [$first, $second] = $this->twoCopies($this->invoice());
        app(InvoiceService::class)->send($first);

        $this->assertRefused(fn () => app(InvoiceService::class)->send($second));
        $this->assertRefused(fn () => app(InvoiceService::class)->void($second->setAttribute('status', 'draft')));
    }

    public function test_an_invoice_payment_is_recorded_once(): void
    {
        [$first, $second] = $this->twoCopies($this->invoice('sent'));
        app(InvoiceService::class)->recordPayment($first, $this->asset->id);

        $this->assertRefused(fn () => app(InvoiceService::class)->recordPayment($second, $this->asset->id));
    }

    public function test_a_bill_is_approved_once(): void
    {
        $vendor = Vendor::create(['tenant_id' => $this->tenant->id, 'name' => 'Vendor']);
        $bill = Bill::create([
            'tenant_id' => $this->tenant->id, 'vendor_id' => $vendor->id, 'bill_number' => 'B-1',
            'bill_date' => '2026-11-01', 'due_date' => '2026-12-01', 'status' => 'draft', 'payable_account_id' => $this->asset->id,
        ]);
        $bill->lines()->create(['description' => 'Line', 'quantity' => 1, 'unit_price' => 100, 'account_id' => $this->other->id]);
        [$first, $second] = $this->twoCopies($bill);
        app(BillService::class)->approve($first);

        $this->assertRefused(fn () => app(BillService::class)->approve($second));
    }

    public function test_an_expense_is_approved_and_paid_once(): void
    {
        $expense = Expense::create([
            'tenant_id' => $this->tenant->id, 'description' => 'Paper', 'account_id' => $this->other->id,
            'amount' => 100, 'date' => '2026-11-01', 'payable_account_id' => $this->asset->id, 'status' => 'pending',
        ]);
        [$first, $second] = $this->twoCopies($expense);
        app(ExpenseService::class)->approve($first);
        $this->assertRefused(fn () => app(ExpenseService::class)->approve($second));

        [$first, $second] = $this->twoCopies($expense);
        app(ExpenseService::class)->markPaid($first, $this->asset->id);
        $this->assertRefused(fn () => app(ExpenseService::class)->markPaid($second, $this->asset->id));
    }

    public function test_a_payroll_run_is_approved_and_paid_once(): void
    {
        $employee = Employee::create(['tenant_id' => $this->tenant->id, 'name' => 'Employee', 'salary' => 100, 'hire_date' => '2026-01-01']);
        $run = PayrollRun::create([
            'tenant_id' => $this->tenant->id, 'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'pay_date' => '2026-11-30',
            'status' => 'draft', 'expense_account_id' => $this->other->id, 'payable_account_id' => $this->asset->id,
        ]);
        $run->payslips()->create(['employee_id' => $employee->id, 'gross_pay' => 100, 'deductions' => 0, 'net_pay' => 100]);
        [$first, $second] = $this->twoCopies($run);
        app(PayrollRunService::class)->approve($first);
        $this->assertRefused(fn () => app(PayrollRunService::class)->approve($second));

        [$first, $second] = $this->twoCopies($run);
        app(PayrollRunService::class)->markPaid($first, $this->asset->id);
        $this->assertRefused(fn () => app(PayrollRunService::class)->markPaid($second, $this->asset->id));
    }

    public function test_a_purchase_order_becomes_one_bill(): void
    {
        $vendor = Vendor::create(['tenant_id' => $this->tenant->id, 'name' => 'Vendor']);
        $order = PurchaseOrder::create([
            'tenant_id' => $this->tenant->id, 'vendor_id' => $vendor->id, 'po_number' => 'PO-1',
            'order_date' => '2026-11-01', 'status' => 'sent',
        ]);
        $order->lines()->create(['description' => 'Line', 'quantity' => 1, 'unit_price' => 100, 'account_id' => $this->other->id]);
        [$first, $second] = $this->twoCopies($order);
        $service = app(PurchaseOrderService::class);
        $service->convertToBill($first, 'B-1', '2026-11-01', '2026-12-01', $this->asset->id);

        $this->assertRefused(fn () => $service->convertToBill($second, 'B-2', '2026-11-01', '2026-12-01', $this->asset->id));
        $this->assertRefused(fn () => $service->cancel($second->setAttribute('status', 'sent')));
        $this->assertDatabaseCount('bills', 1);
    }

    public function test_a_bank_transaction_is_turned_into_one_entry(): void
    {
        $bank = BankAccount::create(['tenant_id' => $this->tenant->id, 'name' => 'Bank', 'account_id' => $this->asset->id, 'currency' => 'EGP']);
        $transaction = BankTransaction::create([
            'tenant_id' => $this->tenant->id, 'bank_account_id' => $bank->id, 'date' => '2026-11-01', 'description' => 'Fee', 'amount' => -10,
        ]);
        [$first, $second] = $this->twoCopies($transaction);
        app(BankReconciliationService::class)->createAndMatch($first, $this->other->id, 'Fee');

        $this->assertRefused(fn () => app(BankReconciliationService::class)->createAndMatch($second, $this->other->id, 'Fee'));
    }

    public function test_depreciation_posted_while_posting_is_refused(): void
    {
        $asset = FixedAsset::create([
            'tenant_id' => $this->tenant->id, 'name' => 'Van', 'purchase_date' => '2026-01-01', 'cost' => 1200, 'salvage_value' => 0,
            'useful_life_years' => 1, 'depreciation_method' => 'straight_line', 'asset_account_id' => $this->asset->id,
            'depreciation_account_id' => $this->other->id, 'accumulated_depreciation_account_id' => $this->asset->id,
        ]);
        [$first, $second] = $this->twoCopies($asset);
        $this->whenTheWriteStarts(fn () => app(FixedAssetService::class)->postDepreciation($second, '2026-11'));

        $this->expectException(RuntimeException::class);

        app(FixedAssetService::class)->postDepreciation($first, '2026-11');
    }

    public function test_revaluation_run_while_revaluing_posts_once(): void
    {
        DB::table('exchange_rates')->insert(['base_currency' => 'EGP', 'currency_code' => 'USD', 'rate' => 50, 'rate_date' => '2026-11-30', 'source' => 'manual', 'fetched_at' => now()]);
        $this->invoice('sent', 'USD', 40);
        $revaluations = app(CurrencyRevaluationService::class);
        $this->whenTheWriteStarts(fn () => $revaluations->revalueAll('2026-11-30', $this->other->id));

        $revaluations->revalueAll('2026-11-30', $this->other->id);

        $this->assertDatabaseCount('journal_entries', 1);
    }

    public function test_an_overdue_invoice_is_still_revalued(): void
    {
        DB::table('exchange_rates')->insert(['base_currency' => 'EGP', 'currency_code' => 'USD', 'rate' => 50, 'rate_date' => '2026-11-30', 'source' => 'manual', 'fetched_at' => now()]);
        $this->invoice('overdue', 'USD', 40);

        $result = app(CurrencyRevaluationService::class)->revalueAll('2026-11-30', $this->other->id);

        $this->assertSame(1, $result['posted']);
    }

    private function account(string $code, AccountType $type): Account
    {
        return Account::create([
            'tenant_id' => $this->tenant->id, 'code' => $code, 'name' => "Account {$code}", 'type' => $type,
            'normal_balance' => 'debit',
        ]);
    }

    /**
     * @return array{0: Model, 1: Model}
     */
    private function twoCopies(Model $model): array
    {
        return [$model::query()->findOrFail($model->getKey()), $model::query()->findOrFail($model->getKey())];
    }

    private function whenTheWriteStarts(callable $competitor): void
    {
        $ran = false;
        Event::listen(TransactionBeginning::class, function () use (&$ran, $competitor) {
            if (! $ran) {
                $ran = true;
                $competitor();
            }
        });
    }

    private function assertRefused(callable $action): void
    {
        $entries = DB::table('journal_entries')->count();

        $refused = false;

        try {
            $action();
        } catch (RuntimeException) {
            $refused = true;
        }

        $this->assertTrue($refused, 'The repeated action was accepted.');
        $this->assertSame($entries, DB::table('journal_entries')->count());
    }

    private function item(): BookableItem
    {
        return BookableItem::create([
            'tenant_id' => $this->tenant->id, 'name' => 'Room', 'is_exclusive' => true,
            'rate_type' => 'flat', 'price' => 100, 'account_id' => $this->other->id,
        ]);
    }

    private function book(?BookableItem $item = null): Booking
    {
        return app(BookingService::class)->create(CreateBookingData::fromArray([
            'bookable_item_id' => ($item ??= $this->item())->id,
            'starts_at' => '2027-01-10 10:00:00',
            'ends_at' => '2027-01-10 12:00:00',
            'payment_method' => 'cash',
        ]), $item, auth()->id());
    }

    private function donation(): Donation
    {
        $center = CostCenter::create(['tenant_id' => $this->tenant->id, 'name' => 'Charity '.uniqid(), 'type' => 'profit']);
        GlMapping::create(['tenant_id' => $this->tenant->id, 'role' => GlMappingRole::DonationCashPayment, 'account_id' => $this->asset->id]);
        GlMapping::create(['tenant_id' => $this->tenant->id, 'role' => GlMappingRole::DonationRevenue, 'account_id' => $this->other->id]);

        return app(DonationService::class)->create(CreateDonationData::fromArray([
            'cost_center_id' => $center->id, 'amount' => 100, 'donated_at' => '2026-11-01', 'payment_method' => 'cash',
        ]), auth()->id());
    }

    private function invoice(string $status = 'draft', string $currency = 'EGP', float $rate = 1): Invoice
    {
        $client = Client::create(['tenant_id' => $this->tenant->id, 'name' => 'Client']);
        $invoice = Invoice::create([
            'tenant_id' => $this->tenant->id, 'client_id' => $client->id, 'invoice_number' => 'I-1', 'issue_date' => '2026-11-01',
            'due_date' => '2026-12-01', 'status' => $status, 'currency' => $currency, 'exchange_rate' => $rate,
            'receivable_account_id' => $this->asset->id,
        ]);
        $invoice->lines()->create(['description' => 'Line', 'quantity' => 1, 'unit_price' => 100, 'account_id' => $this->other->id]);

        return $invoice;
    }
}
