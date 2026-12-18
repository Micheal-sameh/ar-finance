<?php

namespace Tests\Feature;

use App\Enums\JournalSourceType;
use App\Models\JournalEntry;
use App\Models\ReceiptBook;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReceiptBookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    private function userWithRole(string $role, ?Tenant $tenant = null): User
    {
        $user = User::factory()->create(['tenant_id' => $tenant?->id]);
        $user->assignRole($role);

        return $user;
    }

    private function tenant(string $slug = 'church'): Tenant
    {
        return Tenant::create(['name' => ucfirst($slug), 'slug' => $slug, 'base_currency' => 'EGP']);
    }

    public function test_a_platform_admin_gives_a_service_a_receipt_book_and_edits_and_removes_it(): void
    {
        $tenant = $this->tenant();
        $admin = $this->userWithRole('Platform Admin');

        $this->actingAs($admin)->post(route('platform.tenants.receipt-books.store', $tenant), [
            'book_number' => 7, 'serial_from' => 701, 'serial_to' => 800,
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $book = $tenant->receiptBooks()->firstOrFail();
        $this->assertSame([7, 701, 800], [$book->book_number, $book->serial_from, $book->serial_to]);
        $this->assertSame(100, $book->serialCount());

        $this->actingAs($admin)->put(route('platform.tenants.receipt-books.update', [$tenant, $book]), [
            'book_number' => 7, 'serial_from' => 701, 'serial_to' => 900,
        ])->assertSessionHasNoErrors();
        $this->assertSame(900, $book->fresh()->serial_to);

        $this->actingAs($admin)->delete(route('platform.tenants.receipt-books.destroy', [$tenant, $book]))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('receipt_books', 0);
    }

    public function test_the_platform_receipt_books_page_lists_every_services_books_with_the_service_name(): void
    {
        $church = $this->tenant();
        $school = $this->tenant('school');
        ReceiptBook::factory()->create(['tenant_id' => $church->id, 'book_number' => 3, 'serial_from' => 1, 'serial_to' => 50]);
        ReceiptBook::factory()->create(['tenant_id' => $school->id, 'book_number' => 4, 'serial_from' => 51, 'serial_to' => 100]);

        $this->actingAs($this->userWithRole('Platform Admin'))->get(route('platform.receipt-books.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Platform/ReceiptBooks/Index')->has('books', 2)->where('books.0.tenant.name', 'Church')->has('services', 2));

        $this->actingAs($this->userWithRole('Super Admin', $church))->get(route('platform.receipt-books.index'))->assertForbidden();
    }

    public function test_the_last_serial_cannot_be_below_the_first(): void
    {
        $tenant = $this->tenant();

        $this->actingAs($this->userWithRole('Platform Admin'))->post(route('platform.tenants.receipt-books.store', $tenant), [
            'book_number' => 1, 'serial_from' => 100, 'serial_to' => 99,
        ])->assertSessionHasErrors('serial_to');

        $this->assertDatabaseCount('receipt_books', 0);
    }

    public function test_a_range_overlapping_another_book_is_rejected_even_on_another_service(): void
    {
        $church = $this->tenant();
        $school = $this->tenant('school');
        ReceiptBook::factory()->create(['tenant_id' => $church->id, 'book_number' => 1, 'serial_from' => 1, 'serial_to' => 100]);
        $admin = $this->userWithRole('Platform Admin');

        foreach ([[$church, 50, 150], [$school, 100, 200], [$school, 1, 1]] as $i => [$tenant, $from, $to]) {
            $this->actingAs($admin)->post(route('platform.tenants.receipt-books.store', $tenant), [
                'book_number' => 10 + $i, 'serial_from' => $from, 'serial_to' => $to,
            ])->assertSessionHas('error');
        }

        $this->assertDatabaseCount('receipt_books', 1);

        $this->actingAs($admin)->post(route('platform.tenants.receipt-books.store', $school), [
            'book_number' => 2, 'serial_from' => 101, 'serial_to' => 200,
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertDatabaseCount('receipt_books', 2);
    }

    public function test_a_book_can_be_resized_without_clashing_with_itself_but_not_into_a_neighbour(): void
    {
        $tenant = $this->tenant();
        $first = ReceiptBook::factory()->create(['tenant_id' => $tenant->id, 'book_number' => 1, 'serial_from' => 1, 'serial_to' => 100]);
        ReceiptBook::factory()->create(['tenant_id' => $tenant->id, 'book_number' => 2, 'serial_from' => 101, 'serial_to' => 200]);
        $admin = $this->userWithRole('Platform Admin');

        $this->actingAs($admin)->put(route('platform.tenants.receipt-books.update', [$tenant, $first]), [
            'book_number' => 1, 'serial_from' => 1, 'serial_to' => 100,
        ])->assertSessionMissing('error');

        $this->actingAs($admin)->put(route('platform.tenants.receipt-books.update', [$tenant, $first]), [
            'book_number' => 1, 'serial_from' => 1, 'serial_to' => 101,
        ])->assertSessionHas('error');
        $this->assertSame(100, $first->fresh()->serial_to);
    }

    public function test_a_book_number_cannot_be_used_twice(): void
    {
        $church = $this->tenant();
        $school = $this->tenant('school');
        ReceiptBook::factory()->create(['tenant_id' => $church->id, 'book_number' => 5, 'serial_from' => 1, 'serial_to' => 50]);

        $this->actingAs($this->userWithRole('Platform Admin'))->post(route('platform.tenants.receipt-books.store', $school), [
            'book_number' => 5, 'serial_from' => 51, 'serial_to' => 100,
        ])->assertSessionHas('error');

        $this->assertDatabaseCount('receipt_books', 1);
    }

    public function test_a_tenant_admin_cannot_manage_receipt_books(): void
    {
        $tenant = $this->tenant();
        $book = ReceiptBook::factory()->create(['tenant_id' => $tenant->id]);
        $user = $this->userWithRole('Super Admin', $tenant);

        $this->actingAs($user)->post(route('platform.tenants.receipt-books.store', $tenant), [
            'book_number' => 1, 'serial_from' => 1, 'serial_to' => 5,
        ])->assertForbidden();
        $this->actingAs($user)->delete(route('platform.tenants.receipt-books.destroy', [$tenant, $book]))->assertForbidden();
        $this->assertDatabaseCount('receipt_books', 1);
    }

    public function test_a_book_cannot_be_reached_through_another_services_url(): void
    {
        $church = $this->tenant();
        $school = $this->tenant('school');
        $book = ReceiptBook::factory()->create(['tenant_id' => $church->id]);
        $admin = $this->userWithRole('Platform Admin');

        $this->actingAs($admin)->put(route('platform.tenants.receipt-books.update', [$school, $book]), [
            'book_number' => 99, 'serial_from' => 1, 'serial_to' => 5,
        ])->assertNotFound();
        $this->actingAs($admin)->delete(route('platform.tenants.receipt-books.destroy', [$school, $book]))->assertNotFound();
    }

    public function test_a_service_admin_sees_only_their_own_services_books(): void
    {
        $church = $this->tenant();
        $school = $this->tenant('school');
        ReceiptBook::factory()->create(['tenant_id' => $church->id, 'book_number' => 1, 'serial_from' => 1, 'serial_to' => 50]);
        ReceiptBook::factory()->create(['tenant_id' => $school->id, 'book_number' => 2, 'serial_from' => 51, 'serial_to' => 100]);

        $this->actingAs($this->userWithRole('Super Admin', $church))->get(route('receipt-books.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Settings/ReceiptBooks/Index')->has('books', 1)->where('books.0.book_number', 1));
    }

    public function test_a_viewer_cannot_open_the_receipt_books_page_and_it_is_read_only(): void
    {
        $tenant = $this->tenant();
        $book = ReceiptBook::factory()->create(['tenant_id' => $tenant->id]);
        $admin = $this->userWithRole('Super Admin', $tenant);

        $this->actingAs($this->userWithRole('Viewer', $tenant))->get(route('receipt-books.index'))->assertForbidden();

        $this->actingAs($admin)->post('/platform/tenants/'.$tenant->id.'/receipt-books', ['book_number' => 9, 'serial_from' => 1000, 'serial_to' => 1100])->assertForbidden();
        $this->actingAs($admin)->put('/platform/tenants/'.$tenant->id.'/receipt-books/'.$book->id, ['book_number' => 9, 'serial_from' => 1000, 'serial_to' => 1100])->assertForbidden();
    }

    private function entryWithReceipt(Tenant $tenant, ?string $receiptNumber, string $reference): void
    {
        JournalEntry::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->id,
            'date' => '2026-12-01',
            'description' => "Entry {$reference}",
            'reference' => $reference,
            'receipt_number' => $receiptNumber,
            'source_type' => JournalSourceType::Manual,
            'created_by' => User::factory()->create()->id,
            'posted_at' => now(),
        ]);
    }

    public function test_the_book_page_marks_each_serial_used_or_unused_with_its_journal_reference(): void
    {
        $church = $this->tenant();
        $school = $this->tenant('school');
        $book = ReceiptBook::factory()->create(['tenant_id' => $church->id, 'book_number' => 1, 'serial_from' => 1, 'serial_to' => 5]);
        $this->entryWithReceipt($church, '2', 'INV-A');
        $this->entryWithReceipt($church, ' 4 ', 'INV-B');
        $this->entryWithReceipt($church, '9', 'OUT-OF-RANGE');
        $this->entryWithReceipt($church, 'B7-3', 'NOT-NUMERIC');
        $this->entryWithReceipt($school, '3', 'OTHER-SERVICE');
        $admin = $this->userWithRole('Platform Admin');

        $this->actingAs($admin)->get(route('platform.receipt-books.show', $book))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Platform/ReceiptBooks/Show')
                ->where('summary.used', 2)->where('summary.unused', 3)->where('summary.next_unused', 1)->where('summary.percent_used', 40)->where('summary.last_used_date', '2026-12-01')->has('rows', 5)
                ->where('rows.1.used', true)->where('rows.1.entries.0.reference', 'INV-A')
                ->where('rows.2.used', false)->where('rows.3.entries.0.reference', 'INV-B'));

        $this->actingAs($admin)->get(route('platform.receipt-books.show', [$book, 'status' => 'unused']))
            ->assertInertia(fn ($page) => $page->has('rows', 3)->where('rows.0.serial', 1));
        $this->actingAs($admin)->get(route('platform.receipt-books.show', [$book, 'status' => 'bogus']))->assertSessionHasErrors('status');
    }

    public function test_a_service_admin_sees_their_own_book_details_but_not_another_services_book(): void
    {
        $church = $this->tenant();
        $school = $this->tenant('school');
        $mine = ReceiptBook::factory()->create(['tenant_id' => $church->id, 'serial_from' => 1, 'serial_to' => 3]);
        $theirs = ReceiptBook::factory()->create(['tenant_id' => $school->id, 'serial_from' => 10, 'serial_to' => 12]);
        $this->entryWithReceipt($church, '1', 'MINE');
        $user = $this->userWithRole('Super Admin', $church);

        $this->actingAs($user)->get(route('receipt-books.show', $mine))
            ->assertOk()->assertInertia(fn ($page) => $page->component('Settings/ReceiptBooks/Show')->where('summary.used', 1)->where('summary.unused', 2));
        $this->actingAs($user)->get(route('receipt-books.show', $theirs))->assertNotFound();
        $this->actingAs($this->userWithRole('Viewer', $church))->get(route('receipt-books.show', $mine))->assertForbidden();
        $this->actingAs($user)->get(route('platform.receipt-books.show', $mine))->assertForbidden();
    }

    public function test_a_platform_admin_can_open_a_journal_entry_listed_on_a_book_page(): void
    {
        $tenant = $this->tenant();
        ReceiptBook::factory()->create(['tenant_id' => $tenant->id, 'serial_from' => 1, 'serial_to' => 3]);
        $this->entryWithReceipt($tenant, '2', 'OPEN-ME');
        $entry = JournalEntry::withoutGlobalScopes()->where('reference', 'OPEN-ME')->firstOrFail();

        $this->actingAs($this->userWithRole('Platform Admin'))->get(route('journals.show', $entry))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Accounting/Journals/Show')->where('entry.reference', 'OPEN-ME'));
    }

    public function test_the_book_lists_show_used_and_unused_counts_and_can_be_filtered(): void
    {
        $church = $this->tenant();
        $school = $this->tenant('school');
        ReceiptBook::factory()->create(['tenant_id' => $church->id, 'book_number' => 1, 'serial_from' => 1, 'serial_to' => 4]);
        ReceiptBook::factory()->create(['tenant_id' => $church->id, 'book_number' => 2, 'serial_from' => 5, 'serial_to' => 6]);
        ReceiptBook::factory()->create(['tenant_id' => $school->id, 'book_number' => 3, 'serial_from' => 7, 'serial_to' => 9]);
        foreach (['1', '2', ' 2 '] as $number) {
            $this->entryWithReceipt($church, $number, "C{$number}");
        }
        $this->entryWithReceipt($church, '5', 'C5');
        $this->entryWithReceipt($church, '6', 'C6');
        $admin = $this->userWithRole('Platform Admin');
        $list = fn (array $filters = []) => $this->actingAs($admin)->get(route('platform.receipt-books.index', $filters));

        $list()->assertInertia(fn ($page) => $page->has('books', 3)
            ->where('books.0.used', 2)->where('books.0.unused', 2)->where('books.0.total', 4)
            ->where('books.1.used', 2)->where('books.1.unused', 0)
            ->where('books.2.used', 0)->where('books.2.unused', 3));

        $list(['status' => 'has_unused'])->assertInertia(fn ($page) => $page->has('books', 2)->where('books.0.book_number', 1)->where('books.1.book_number', 3));
        $list(['status' => 'fully_used'])->assertInertia(fn ($page) => $page->has('books', 1)->where('books.0.book_number', 2));
        $list(['status' => 'none_used'])->assertInertia(fn ($page) => $page->has('books', 1)->where('books.0.book_number', 3));
        $list(['service' => $school->id])->assertInertia(fn ($page) => $page->has('books', 1)->where('books.0.book_number', 3));
        $list(['search' => '6'])->assertInertia(fn ($page) => $page->has('books', 1)->where('books.0.book_number', 2));
        $list(['search' => 'school'])->assertInertia(fn ($page) => $page->has('books', 1)->where('books.0.book_number', 3));
        $list(['status' => 'bogus'])->assertSessionHasErrors('status');

        $this->actingAs($this->userWithRole('Super Admin', $church))->get(route('receipt-books.index', ['status' => 'has_unused']))
            ->assertInertia(fn ($page) => $page->has('books', 1)->where('books.0.book_number', 1)->where('books.0.unused', 2)->where('filters.status', 'has_unused'));
    }

    public function test_the_book_page_filters_by_text_and_date_and_reports_reuse(): void
    {
        $tenant = $this->tenant();
        $book = ReceiptBook::factory()->create(['tenant_id' => $tenant->id, 'serial_from' => 1, 'serial_to' => 6]);
        $this->entryWithReceipt($tenant, '2', 'ALPHA');
        $this->entryWithReceipt($tenant, '2', 'ALPHA-AGAIN');
        $this->entryWithReceipt($tenant, '4', 'BETA');
        JournalEntry::withoutGlobalScopes()->where('reference', 'BETA')->update(['date' => '2026-11-01']);
        $admin = $this->userWithRole('Platform Admin');
        $show = fn (array $filters) => $this->actingAs($admin)->get(route('platform.receipt-books.show', [$book, ...$filters]));

        $show([])->assertInertia(fn ($page) => $page->where('summary.reused', 1)->where('summary.next_unused', 1)->where('summary.last_used_date', '2026-12-01')->where('matching', 6)
            ->where('rows.1.entries.0.posted_by', fn ($name) => $name !== null)->has('rows.1.entries.0.amount'));
        $show(['search' => 'beta'])->assertInertia(fn ($page) => $page->where('matching', 1)->where('rows.0.serial', 4));
        $show(['search' => '5'])->assertInertia(fn ($page) => $page->where('matching', 1)->where('rows.0.serial', 5));
        $show(['from' => '2026-12-01'])->assertInertia(fn ($page) => $page->where('matching', 1)->where('rows.0.serial', 2));
        $show(['to' => '2026-11-30'])->assertInertia(fn ($page) => $page->where('matching', 1)->where('rows.0.serial', 4));
        $show(['from' => '2026-12-05', 'to' => '2026-12-01'])->assertSessionHasErrors('to');
    }
}
