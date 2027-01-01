<?php

namespace Tests\Feature\Concerns;

use App\Enums\AccountType;
use App\Models\Account;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;

trait SetsUpSales
{
    private User $user;

    private Tenant $tenant;

    private Account $ar;

    private Account $revenue;

    private Account $vat;

    private Account $bank;

    private Account $fx;

    private Client $client;

    protected function setUpSales(): void
    {
        // New pages are not in the prebuilt Vite manifest.
        $this->withoutVite();
        $this->seed(RolePermissionSeeder::class);

        $this->tenant = Tenant::create(['name' => 'Test Co', 'slug' => 'test-co']);
        $this->user = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $this->user->assignRole('Super Admin');

        $this->ar = $this->account('1100', 'Accounts Receivable', AccountType::Asset, 'debit');
        $this->bank = $this->account('1000', 'Bank', AccountType::Asset, 'debit');
        $this->vat = $this->account('2100', 'VAT Payable', AccountType::Liability, 'credit');
        $this->revenue = $this->account('4000', 'Sales Revenue', AccountType::Revenue, 'credit');
        $this->fx = $this->account('4900', 'FX Gain/Loss', AccountType::Revenue, 'credit');

        $this->client = Client::create(['tenant_id' => $this->tenant->id, 'name' => 'Acme Co', 'currency' => 'EGP']);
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

    /**
     * @param  array<string, mixed>  $overrides
     * @param  array<int, array{0: float|int, 1: float|int, 2: float|int}>  $lines  [quantity, unit price, tax rate]
     */
    private function invoice(array $lines = [[2, 100, 14]], array $overrides = [], bool $send = true): Invoice
    {
        $number = $overrides['invoice_number'] ?? 'INV-0001';

        $this->actingAs($this->user)->post(route('invoices.store'), array_merge([
            'client_id' => $this->client->id,
            'invoice_number' => $number,
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'currency' => 'EGP',
            'receivable_account_id' => $this->ar->id,
            'tax_payable_account_id' => $this->vat->id,
            'lines' => array_map(fn (array $line) => [
                'description' => 'Consulting',
                'quantity' => $line[0],
                'unit_price' => $line[1],
                'tax_rate' => $line[2],
                'account_id' => $this->revenue->id,
            ], $lines),
        ], $overrides))->assertSessionHasNoErrors();

        $invoice = Invoice::where('invoice_number', $number)->firstOrFail();

        if ($send) {
            $this->actingAs($this->user)->post(route('invoices.send', $invoice->id))->assertSessionHas('success');
        }

        return $invoice->refresh()->load('lines');
    }

    /** Debits less credits posted to an account, in base currency. */
    private function net(Account $account): float
    {
        return round((float) DB::table('journal_lines')->where('account_id', $account->id)->sum(DB::raw('debit - credit')), 2);
    }

    private function viewer(): User
    {
        $viewer = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $viewer->assignRole('Viewer');

        return $viewer;
    }

    private function outsider(): User
    {
        $tenant = Tenant::create(['name' => 'Other Co', 'slug' => 'other-co']);
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole('Super Admin');

        return $user;
    }
}
