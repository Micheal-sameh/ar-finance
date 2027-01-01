<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Quotation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\SetsUpSales;
use Tests\TestCase;

class QuotationTest extends TestCase
{
    use RefreshDatabase;
    use SetsUpSales;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpSales();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'client_id' => $this->client->id,
            'quotation_number' => 'QUO-0001',
            'issue_date' => now()->toDateString(),
            'valid_until' => now()->addDays(15)->toDateString(),
            'currency' => 'EGP',
            'notes' => 'Includes delivery.',
            'lines' => [
                ['description' => 'Design', 'quantity' => 2, 'unit_price' => 100, 'tax_rate' => 14, 'account_id' => $this->revenue->id],
            ],
        ], $overrides);
    }

    private function quotation(string $status = 'draft'): Quotation
    {
        $this->actingAs($this->user)->post(route('quotations.store'), $this->payload())->assertSessionHasNoErrors();
        $quotation = Quotation::firstOrFail();
        $quotation->forceFill(['status' => $status])->save();

        return $quotation;
    }

    private function convert(Quotation $quotation, string $number = 'INV-0100'): TestResponse
    {
        return $this->actingAs($this->user)->post(route('quotations.convert', $quotation->id), [
            'invoice_number' => $number,
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'receivable_account_id' => $this->ar->id,
            'tax_payable_account_id' => $this->vat->id,
        ]);
    }

    public function test_a_quotation_is_saved_as_a_draft_and_posts_nothing(): void
    {
        $quotation = $this->quotation();

        $this->assertSame('draft', $quotation->status->value);
        $this->assertSame(228.0, $quotation->total());
        $this->assertDatabaseCount('journal_entries', 0);
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_only_a_draft_quotation_can_be_edited(): void
    {
        $quotation = $this->quotation();
        $changed = $this->payload(['lines' => [
            ['description' => 'Build', 'quantity' => 1, 'unit_price' => 500, 'tax_rate' => 0, 'account_id' => $this->revenue->id],
        ]]);

        $this->actingAs($this->user)->put(route('quotations.update', $quotation->id), $changed)->assertSessionHasNoErrors();
        $this->assertSame(500.0, $quotation->refresh()->load('lines')->total());
        $this->assertDatabaseCount('quotation_lines', 1);

        $this->actingAs($this->user)->post(route('quotations.send', $quotation->id))->assertSessionHas('success');
        $this->actingAs($this->user)->put(route('quotations.update', $quotation->id), $this->payload())->assertSessionHas('error');
        $this->assertSame(500.0, $quotation->refresh()->load('lines')->total());
    }

    public function test_status_moves_from_draft_to_sent_to_accepted_or_declined(): void
    {
        $quotation = $this->quotation();

        $this->actingAs($this->user)->post(route('quotations.accept', $quotation->id))->assertSessionHas('error');
        $this->actingAs($this->user)->post(route('quotations.send', $quotation->id))->assertSessionHas('success');
        $this->actingAs($this->user)->post(route('quotations.accept', $quotation->id))->assertSessionHas('success');
        $this->assertSame('accepted', $quotation->refresh()->status->value);
        $this->actingAs($this->user)->post(route('quotations.decline', $quotation->id))->assertSessionHas('error');
        $this->actingAs($this->user)->post(route('quotations.send', $quotation->id))->assertSessionHas('error');
        $this->assertDatabaseCount('journal_entries', 0);
    }

    public function test_converting_creates_one_draft_invoice_only_once(): void
    {
        $quotation = $this->quotation('accepted');

        $this->convert($quotation)->assertSessionHas('success');

        $invoice = Invoice::with('lines')->firstOrFail();
        $this->assertSame('draft', $invoice->status->value);
        $this->assertSame(228.0, $invoice->total());
        $this->assertSame('converted', $quotation->refresh()->status->value);
        $this->assertSame($invoice->id, $quotation->converted_invoice_id);
        $this->assertDatabaseCount('journal_entries', 0);

        $this->convert($quotation, 'INV-0101')->assertSessionHas('error');
        $this->assertDatabaseCount('invoices', 1);
    }

    public function test_draft_and_declined_quotations_cannot_be_converted(): void
    {
        $quotation = $this->quotation();
        $this->convert($quotation)->assertSessionHas('error');

        $quotation->forceFill(['status' => 'declined'])->save();
        $this->convert($quotation)->assertSessionHas('error');

        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_pages_and_pdf_render(): void
    {
        $quotation = $this->quotation();

        $this->actingAs($this->user)->get(route('quotations.index'))
            ->assertInertia(fn ($page) => $page->component('Sales/Quotations/Index')->has('quotations.data', 1));
        $this->actingAs($this->user)->get(route('quotations.create'))->assertOk();
        $this->actingAs($this->user)->get(route('quotations.edit', $quotation->id))
            ->assertInertia(fn ($page) => $page
                ->where('quotation.issue_date', fn (string $date) => str_starts_with($date, now()->toDateString())));
        $this->actingAs($this->user)->get(route('quotations.show', $quotation->id))
            ->assertInertia(fn ($page) => $page->component('Sales/Quotations/Show')->where('quotation.id', $quotation->id));
        $this->actingAs($this->user)->get(route('quotations.pdf', $quotation->id))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_a_client_with_a_quotation_cannot_be_deleted(): void
    {
        $this->quotation();

        $this->actingAs($this->user)->delete(route('clients.destroy', $this->client->id))->assertSessionHas('error');

        $this->assertDatabaseHas('clients', ['id' => $this->client->id]);
    }

    public function test_a_viewer_can_read_quotations_but_not_change_them(): void
    {
        $quotation = $this->quotation('sent');
        $viewer = $this->viewer();

        $this->actingAs($viewer)->get(route('quotations.show', $quotation->id))->assertOk();
        $this->actingAs($viewer)->get(route('quotations.create'))->assertForbidden();
        $this->actingAs($viewer)->post(route('quotations.store'), $this->payload(['quotation_number' => 'Q2']))->assertForbidden();
        $this->actingAs($viewer)->put(route('quotations.update', $quotation->id), $this->payload())->assertForbidden();
        $this->actingAs($viewer)->post(route('quotations.accept', $quotation->id))->assertForbidden();
        $this->actingAs($viewer)->post(route('quotations.convert', $quotation->id))->assertForbidden();
    }

    public function test_another_service_cannot_reach_a_quotation(): void
    {
        $quotation = $this->quotation('sent');
        $outsider = $this->outsider();

        $this->actingAs($outsider)->get(route('quotations.show', $quotation->id))->assertNotFound();
        $this->actingAs($outsider)->get(route('quotations.pdf', $quotation->id))->assertNotFound();
        $this->actingAs($outsider)->post(route('quotations.accept', $quotation->id))->assertNotFound();
        $this->actingAs($outsider)->post(route('quotations.store'), $this->payload())->assertSessionHasErrors('client_id');
    }
}
