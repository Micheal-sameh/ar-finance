<?php

namespace Tests\Feature;

use App\Models\CreditNote;
use App\Models\Invoice;
use App\Services\ReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\SetsUpSales;
use Tests\TestCase;

class CreditNoteTest extends TestCase
{
    use RefreshDatabase;
    use SetsUpSales;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpSales();
    }

    /**
     * @param  array<int, float|int>  $amounts  pre-tax amount keyed by invoice line position
     * @param  array<string, mixed>  $overrides
     */
    private function credit(Invoice $invoice, array $amounts, array $overrides = []): TestResponse
    {
        $lines = [];

        foreach ($amounts as $position => $amount) {
            $lines[] = ['invoice_line_id' => $invoice->lines[$position]->id, 'amount' => $amount];
        }

        return $this->actingAs($this->user)->post(route('invoices.credit-notes.store', $invoice->id), array_merge([
            'credit_note_number' => 'CN-'.(CreditNote::withoutGlobalScopes()->count() + 1),
            'issue_date' => now()->toDateString(),
            'lines' => $lines,
        ], $overrides));
    }

    private function arAgingTotal(): float
    {
        $this->actingAs($this->user);

        return app(ReportService::class)->arAging(now()->toDateString())['totals']['total'];
    }

    private function vatReturn(): array
    {
        $this->actingAs($this->user);

        return app(ReportService::class)->vatReturn(now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString());
    }

    public function test_a_full_credit_note_reverses_the_invoice_including_vat(): void
    {
        $invoice = $this->invoice();

        $this->credit($invoice, [200])->assertSessionHas('success');

        $this->assertSame(0.0, $this->net($this->ar));
        $this->assertSame(0.0, $this->net($this->revenue));
        $this->assertSame(0.0, $this->net($this->vat));
        $this->assertSame('credited', $invoice->refresh()->status->value);
        $this->assertDatabaseHas('journal_entries', ['source_type' => 'credit_note', 'source_id' => CreditNote::first()->id]);
        $this->assertSame(0.0, $this->arAgingTotal());
        $this->assertEquals(0.0, $this->vatReturn()['output_vat']);
        $this->assertEquals(0.0, $this->vatReturn()['sales_subtotal']);
    }

    public function test_a_partial_credit_note_reduces_the_balance_and_payment_settles_the_rest(): void
    {
        $invoice = $this->invoice();

        $this->credit($invoice, [50])->assertSessionHas('success');

        $this->assertSame('sent', $invoice->refresh()->status->value);
        $this->assertSame(171.0, $this->net($this->ar));
        $this->assertSame(171.0, $this->arAgingTotal());
        $this->assertEquals(21.0, $this->vatReturn()['output_vat']);
        $this->assertEquals(150.0, $this->vatReturn()['sales_subtotal']);

        $this->actingAs($this->user)->post(route('invoices.record-payment', $invoice->id), [
            'payment_account_id' => $this->bank->id,
        ])->assertSessionHas('success');

        $this->assertSame(171.0, $this->net($this->bank));
        $this->assertSame(0.0, $this->net($this->ar));
        $this->assertSame(-150.0, $this->net($this->revenue));
        $this->assertSame(-21.0, $this->net($this->vat));
    }

    public function test_several_partial_credit_notes_add_up_to_exactly_the_invoice(): void
    {
        // 14% of 0.25 is 0.035, so crediting in pieces invites cent drift.
        $invoice = $this->invoice([[1, 0.50, 14], [1, 10.25, 14]], ['currency' => 'USD', 'exchange_rate' => 47.333333]);

        $this->credit($invoice, [0.25, 3.33])->assertSessionHas('success');
        $this->credit($invoice, [0.25, 3.33])->assertSessionHas('success');
        $this->credit($invoice, [1 => 3.59])->assertSessionHas('success');

        $this->assertSame('credited', $invoice->refresh()->status->value);
        $this->assertSame(0.0, $this->net($this->ar));
        $this->assertSame(0.0, $this->net($this->revenue));
        $this->assertSame(0.0, $this->net($this->vat));
    }

    public function test_cannot_credit_more_than_what_remains_on_a_line(): void
    {
        $invoice = $this->invoice();
        $this->credit($invoice, [150])->assertSessionHas('success');

        $this->credit($invoice, [50.01])->assertSessionHas('error');

        $this->assertDatabaseCount('credit_notes', 1);
        $this->assertDatabaseCount('journal_entries', 2);
    }

    public function test_a_paid_invoice_cannot_be_credited_because_it_would_need_a_refund(): void
    {
        $invoice = $this->invoice();
        $this->actingAs($this->user)->post(route('invoices.record-payment', $invoice->id), ['payment_account_id' => $this->bank->id]);

        $response = $this->credit($invoice, [10]);

        $response->assertSessionHas('error', fn (string $message) => str_contains($message, 'refund'));
        $this->assertDatabaseCount('credit_notes', 0);
    }

    public function test_a_draft_invoice_cannot_be_credited(): void
    {
        $invoice = $this->invoice(send: false);

        $this->credit($invoice, [10])->assertSessionHas('error');

        $this->assertDatabaseCount('credit_notes', 0);
        $this->assertDatabaseCount('journal_entries', 0);
    }

    public function test_credit_note_input_is_validated(): void
    {
        $invoice = $this->invoice();
        $other = $this->invoice(overrides: ['invoice_number' => 'INV-0002']);

        $this->credit($invoice, [10], ['issue_date' => now()->subDay()->toDateString()])->assertSessionHas('error');
        $this->credit($invoice, [10], ['lines' => [['invoice_line_id' => $other->lines[0]->id, 'amount' => 10]]])->assertSessionHas('error');
        $this->credit($invoice, [0])->assertSessionHasErrors('lines.0.amount');
        $this->credit($invoice, [], ['lines' => []])->assertSessionHasErrors('lines');
        $this->assertDatabaseCount('credit_notes', 0);

        $this->credit($invoice, [10], ['credit_note_number' => 'CN-X'])->assertSessionHas('success');
        // The same content within a minute is answered by the idempotency guard instead.
        $this->travel(61)->seconds();
        $this->credit($invoice, [10], ['credit_note_number' => 'CN-X'])->assertSessionHasErrors('credit_note_number');
    }

    public function test_a_foreign_currency_credit_posts_at_the_invoice_rate(): void
    {
        $invoice = $this->invoice(overrides: ['currency' => 'USD', 'exchange_rate' => 50]);

        $this->credit($invoice, [100])->assertSessionHas('success');

        $this->assertSame(5700.0, $this->net($this->ar));
        $this->assertSame(-5000.0, $this->net($this->revenue));
        $this->assertSame(-700.0, $this->net($this->vat));
        $this->assertSame(5700.0, $this->arAgingTotal());
        $this->assertEquals(700.0, $this->vatReturn()['output_vat']);
    }

    public function test_crediting_a_revalued_invoice_clears_the_receivable_through_the_fx_account(): void
    {
        $invoice = $this->invoice(overrides: ['currency' => 'USD', 'exchange_rate' => 50]);
        // As a revaluation to 52 would leave it: 228 USD carried at 11,856.
        $this->revalue($invoice, 52);

        $this->credit($invoice, [200])->assertSessionHas('error');
        $this->assertDatabaseCount('credit_notes', 0);

        $this->credit($invoice, [200], ['fx_gain_loss_account_id' => $this->fx->id])->assertSessionHas('success');

        $this->assertSame(0.0, $this->net($this->ar));
        $this->assertSame(0.0, $this->net($this->revenue));
        $this->assertSame(0.0, $this->net($this->vat));
        $this->assertSame(0.0, $this->net($this->fx));
    }

    public function test_pieces_of_a_revalued_invoice_leave_nothing_in_the_receivable(): void
    {
        $invoice = $this->invoice(overrides: ['currency' => 'USD', 'exchange_rate' => 50]);
        // 228 USD is carried at 11,884.15; each half alone rounds to 5,942.07.
        $this->revalue($invoice, 52.123457);

        $this->credit($invoice, [100], ['fx_gain_loss_account_id' => $this->fx->id])->assertSessionHas('success');
        $this->credit($invoice, [100], ['fx_gain_loss_account_id' => $this->fx->id])->assertSessionHas('success');

        $this->assertSame(0.0, $this->net($this->ar));
        $this->assertSame(0.0, $this->net($this->fx));
    }

    public function test_finishing_a_credit_after_a_revaluation_clears_the_receivable(): void
    {
        $invoice = $this->invoice([[3, 33.33, 14]], ['currency' => 'USD', 'exchange_rate' => 47.333333]);
        $this->credit($invoice, [33.35])->assertSessionHas('success');
        $this->revalue($invoice, 52.123457);

        $this->credit($invoice, [66.64], ['fx_gain_loss_account_id' => $this->fx->id])->assertSessionHas('success');

        $this->assertSame('credited', $invoice->refresh()->status->value);
        $this->assertSame(0.0, $this->net($this->ar));
        $this->assertSame(0.0, $this->net($this->revenue));
        $this->assertSame(0.0, $this->net($this->vat));
    }

    public function test_revaluation_only_remeasures_what_is_still_owed(): void
    {
        $invoice = $this->invoice(overrides: ['currency' => 'USD', 'exchange_rate' => 50]);
        $this->credit($invoice, [100])->assertSessionHas('success');

        $this->rate(52);
        $this->actingAs($this->user)->post(route('revaluation.revalue'), [
            'date' => now()->toDateString(), 'fx_gain_loss_account_id' => $this->fx->id,
        ]);

        // 114 USD left, moved from 50 to 52.
        $this->assertSame(5928.0, $this->net($this->ar));
    }

    public function test_client_history_and_invoice_pages_show_the_credit(): void
    {
        $invoice = $this->invoice();
        $this->credit($invoice, [50])->assertSessionHas('success');
        $note = CreditNote::first();

        $this->actingAs($this->user)->get(route('clients.show', $this->client->id))
            ->assertInertia(fn ($page) => $page
                ->where('summary.total_invoiced', 171)
                ->where('summary.total_credited', 57)
                ->where('summary.outstanding', 171)
                ->has('creditNotes', 1));

        $this->actingAs($this->user)->get(route('invoices.show', $invoice->id))
            ->assertInertia(fn ($page) => $page->has('invoice.credit_notes', 1));
        $this->actingAs($this->user)->get(route('invoices.credit-notes.create', $invoice->id))
            ->assertInertia(fn ($page) => $page
                ->component('Sales/CreditNotes/Create')
                ->where('lines.0.remaining', 150)
                ->where('lines.0.remaining_tax', 21));
        $this->actingAs($this->user)->get(route('credit-notes.index'))
            ->assertInertia(fn ($page) => $page->component('Sales/CreditNotes/Index')->has('creditNotes.data', 1));
        $this->actingAs($this->user)->get(route('credit-notes.show', $note->id))
            ->assertInertia(fn ($page) => $page->component('Sales/CreditNotes/Show')->where('creditNote.id', $note->id));
        $this->actingAs($this->user)->get(route('credit-notes.pdf', $note->id))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_a_viewer_can_read_credit_notes_but_not_issue_them(): void
    {
        $invoice = $this->invoice();
        $viewer = $this->viewer();

        $this->actingAs($viewer)->get(route('credit-notes.index'))->assertOk();
        $this->actingAs($viewer)->get(route('invoices.credit-notes.create', $invoice->id))->assertForbidden();
        $this->actingAs($viewer)->post(route('invoices.credit-notes.store', $invoice->id), [
            'credit_note_number' => 'CN-1',
            'issue_date' => now()->toDateString(),
            'lines' => [['invoice_line_id' => $invoice->lines[0]->id, 'amount' => 10]],
        ])->assertForbidden();
        $this->assertDatabaseCount('credit_notes', 0);
    }

    public function test_another_service_cannot_reach_a_credit_note_or_its_invoice(): void
    {
        $invoice = $this->invoice();
        $this->credit($invoice, [10])->assertSessionHas('success');
        $note = CreditNote::first();
        $outsider = $this->outsider();

        $this->actingAs($outsider)->get(route('credit-notes.show', $note->id))->assertNotFound();
        $this->actingAs($outsider)->get(route('credit-notes.pdf', $note->id))->assertNotFound();
        $this->actingAs($outsider)->get(route('invoices.credit-notes.create', $invoice->id))->assertNotFound();
        $this->actingAs($outsider)->post(route('invoices.credit-notes.store', $invoice->id), [
            'credit_note_number' => 'CN-9',
            'issue_date' => now()->toDateString(),
            'lines' => [['invoice_line_id' => $invoice->lines[0]->id, 'amount' => 10]],
        ])->assertNotFound();
        $this->actingAs($outsider)->get(route('credit-notes.index'))
            ->assertInertia(fn ($page) => $page->has('creditNotes.data', 0));
    }

    /** Makes the rate provider quote 1 USD = $rate EGP today. */
    private function rate(float $rate): void
    {
        Http::fake(['*' => Http::response([
            'date' => now()->toDateString(),
            'egp' => ['usd' => round(1 / $rate, 8)],
        ], 200)]);
    }

    private function revalue(Invoice $invoice, float $rate): void
    {
        $this->rate($rate);
        $this->actingAs($this->user)->post(route('revaluation.revalue'), [
            'date' => now()->toDateString(), 'fx_gain_loss_account_id' => $this->fx->id,
        ]);

        $this->assertEqualsWithDelta($rate, (float) $invoice->refresh()->revalued_exchange_rate, 0.001);
    }
}
