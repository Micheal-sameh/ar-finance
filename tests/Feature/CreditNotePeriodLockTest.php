<?php

namespace Tests\Feature;

use App\Models\CreditNote;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SetsUpSales;
use Tests\TestCase;

class CreditNotePeriodLockTest extends TestCase
{
    use RefreshDatabase;
    use SetsUpSales;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpSales();
    }

    public function test_a_credit_note_dated_in_a_closed_period_changes_nothing(): void
    {
        $invoice = $this->invoice();
        Tenant::query()->whereKey($invoice->tenant_id)->update(['lock_date' => now()->toDateString()]);
        $receivable = $this->net($this->ar);

        $this->actingAs($this->user)->post(route('invoices.credit-notes.store', $invoice->id), [
            'credit_note_number' => 'CN-1',
            'issue_date' => now()->toDateString(),
            'lines' => [['invoice_line_id' => $invoice->lines[0]->id, 'amount' => 200]],
        ])->assertSessionHas('error');

        $this->assertStringContainsString('closed', strtolower(session('error')));
        $this->assertSame(0, CreditNote::withoutGlobalScopes()->count());
        $this->assertSame('sent', $invoice->refresh()->status->value);
        $this->assertSame($receivable, $this->net($this->ar));
    }
}
