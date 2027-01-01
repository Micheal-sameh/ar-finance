<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Enums\JournalSourceType;
use App\Enums\RecurrenceFrequency;
use App\Models\Account;
use App\Models\CostCenter;
use App\Models\JournalEntry;
use App\Models\RecurringJournal;
use App\Models\Tenant;
use App\Models\User;
use App\Services\JournalService;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\TestCase;

class RecurringJournalTest extends TestCase
{
    use RefreshDatabase;

    /** @var array{tenant: Tenant, user: User, rent: Account, bank: Account, center: CostCenter} */
    private array $books;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->seed(RolePermissionSeeder::class);
        $this->travelTo('2026-03-31 10:00:00');
        $this->books = $this->makeBooks('one');
    }

    public function test_the_scheduler_posts_a_due_entry_without_a_logged_in_user(): void
    {
        $template = $this->makeTemplate($this->books, '2026-03-31');

        $this->runScheduler();

        $entry = JournalEntry::sole();
        $this->assertSame('2026-03-31', $entry->date->toDateString());
        $this->assertSame(JournalSourceType::Recurring, $entry->source_type);
        $this->assertSame($template->id, $entry->source_id);
        $this->assertSame($this->books['user']->id, $entry->created_by);
        $this->assertSame($this->books['tenant']->id, $entry->tenant_id);
        $this->assertSame(['500.00', '0.00'], $entry->lines->pluck('debit')->all());

        $template->refresh();
        $this->assertSame('2026-04-30', $template->next_due_date->toDateString());
        $this->assertNotNull($template->last_run_at);
        $this->assertNull($template->last_error);
    }

    public function test_missed_months_are_caught_up_without_the_day_drifting(): void
    {
        $template = $this->makeTemplate($this->books, '2026-01-31');

        $this->runScheduler();

        $this->assertSame(['2026-01-31', '2026-02-28', '2026-03-31'], $this->postedDates());
        $this->assertSame('2026-04-30', $template->refresh()->next_due_date->toDateString());
    }

    public function test_weekly_and_yearly_dates_follow_the_first_date(): void
    {
        $next = fn (RecurrenceFrequency $frequency, string $anchor, string $due) => $frequency
            ->dateAfter(CarbonImmutable::parse($anchor), CarbonImmutable::parse($due))
            ->toDateString();

        $this->assertSame('2026-03-04', $next(RecurrenceFrequency::Weekly, '2026-02-25', '2026-02-25'));
        $this->assertSame('2029-02-28', $next(RecurrenceFrequency::Yearly, '2028-02-29', '2028-02-29'));
        $this->assertSame('2032-02-29', $next(RecurrenceFrequency::Yearly, '2028-02-29', '2031-02-28'));
    }

    public function test_a_date_is_never_posted_twice(): void
    {
        $template = $this->makeTemplate($this->books, '2026-03-31');
        $this->runScheduler();
        $this->runScheduler();

        // As an overlapping run that read the template before it advanced would see it.
        $template->refresh()->forceFill(['next_due_date' => '2026-03-31'])->saveQuietly();
        $this->runScheduler();

        $this->assertSame(1, JournalEntry::count());
        $this->assertSame('2026-04-30', $template->refresh()->next_due_date->toDateString());

        $this->expectException(UniqueConstraintViolationException::class);
        $template->runs()->create(['due_date' => '2026-03-31']);
    }

    public function test_an_inactive_account_records_the_error_and_does_not_stop_other_services(): void
    {
        $failing = $this->makeTemplate($this->books, '2026-02-28');
        $other = $this->makeBooks('two');
        $working = $this->makeTemplate($other, '2026-03-31');
        $this->books['rent']->update(['is_active' => false]);

        $this->runScheduler();

        $failing->refresh();
        $this->assertSame('2026-02-28', $failing->next_due_date->toDateString());
        $this->assertStringContainsString('inactive', $failing->last_error);
        $this->assertNotNull($failing->last_run_at);
        $this->assertSame(0, $failing->runs()->count());
        $this->assertSame($working->id, JournalEntry::sole()->source_id);
        $this->assertSame($other['tenant']->id, JournalEntry::sole()->tenant_id);

        $this->books['rent']->update(['is_active' => true]);
        $this->runScheduler();

        $this->assertNull($failing->refresh()->last_error);
        $this->assertSame(3, JournalEntry::count());
    }

    public function test_an_inactive_cost_center_records_the_error(): void
    {
        $template = $this->makeTemplate($this->books, '2026-03-31');
        $this->books['center']->update(['is_active' => false]);

        $this->runScheduler();

        $this->assertStringContainsString('inactive', $template->refresh()->last_error);
        $this->assertSame(0, JournalEntry::count());
    }

    public function test_a_posting_refused_by_the_ledger_keeps_the_date(): void
    {
        $template = $this->makeTemplate($this->books, '2026-03-31');
        $this->mock(JournalService::class)
            ->shouldReceive('postJournalEntry')->andThrow(new RuntimeException('The period is locked.'));

        $this->runScheduler();

        $template->refresh();
        $this->assertSame('The period is locked.', $template->last_error);
        $this->assertSame('2026-03-31', $template->next_due_date->toDateString());
        $this->assertSame(0, $template->runs()->count());
    }

    public function test_nothing_is_posted_when_paused_or_after_the_end_date(): void
    {
        $this->makeTemplate($this->books, '2026-03-31', ['is_active' => false]);
        $ending = $this->makeTemplate($this->books, '2026-01-31', ['end_date' => '2026-02-28']);

        $this->runScheduler();

        $this->assertSame(['2026-01-31', '2026-02-28'], $this->postedDates());
        $this->assertSame($ending->id, JournalEntry::firstOrFail()->source_id);
    }

    public function test_a_dollar_template_posts_with_the_rate_saved_on_it(): void
    {
        $dollars = $this->makeAccount($this->books['tenant'], '1200', AccountType::Asset, 'USD');

        $this->asUser()->post(route('recurring-journals.store'), $this->payload([
            'lines' => [
                $this->line($this->books['rent'], 5000, 0),
                $this->line($dollars, 0, 100, ['exchange_rate' => 50]),
            ],
        ]))->assertSessionHasNoErrors();
        $this->runScheduler();

        $line = JournalEntry::sole()->lines->last();
        $this->assertSame('5000.00', $line->credit);
        $this->assertSame('100.00', $line->foreign_amount);
        $this->assertSame('USD', $line->currency);
        $this->assertEqualsWithDelta(50, (float) $line->exchange_rate, 0.000001);
    }

    public function test_a_dollar_line_needs_a_rate(): void
    {
        $dollars = $this->makeAccount($this->books['tenant'], '1200', AccountType::Asset, 'USD');

        $this->asUser()->post(route('recurring-journals.store'), $this->payload([
            'lines' => [$this->line($this->books['rent'], 100, 0), $this->line($dollars, 0, 100)],
        ]))->assertSessionHasErrors('lines.1.exchange_rate');

        $this->assertSame(0, RecurringJournal::count());
    }

    public function test_a_changed_account_currency_is_refused_instead_of_converted(): void
    {
        $template = $this->makeTemplate($this->books, '2026-03-31');
        $this->books['bank']->update(['currency' => 'USD']);

        $this->runScheduler();

        $this->assertStringContainsString('currency', $template->refresh()->last_error);
        $this->assertSame(0, JournalEntry::count());
    }

    public function test_a_template_is_saved_and_listed(): void
    {
        $this->asUser()->post(route('recurring-journals.store'), $this->payload())
            ->assertRedirect(route('recurring-journals.index'));

        $template = RecurringJournal::sole();
        $this->assertSame($this->books['tenant']->id, $template->tenant_id);
        $this->assertSame($this->books['user']->id, $template->created_by);
        $this->assertCount(2, $template->lines);
        $this->assertSame(0, JournalEntry::count());

        $this->get(route('recurring-journals.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Accounting/Recurring/Index')
            ->where('templates.data.0.description', 'Office rent')
            ->where('templates.data.0.amount', 500)
            ->where('templates.data.0.next_due_date', '2026-03-31')
            ->where('templates.data.0.status', 'active'));

        $this->get(route('recurring-journals.edit', $template))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Accounting/Recurring/Form')
            ->where('template.lines.0.debit', '500.00'));
        $this->get(route('recurring-journals.create'))->assertOk();
    }

    public function test_the_manual_entry_rules_apply_to_templates(): void
    {
        $income = $this->makeAccount($this->books['tenant'], '4000', AccountType::Revenue);
        $store = fn (array $lines) => $this->asUser()->post(route('recurring-journals.store'), $this->payload(['lines' => $lines]));

        $store([$this->line($this->books['rent'], 500, 0, ['cost_center_id' => null]), $this->line($this->books['bank'], 0, 500)])
            ->assertSessionHasErrors('lines.0.cost_center_id');
        $store([$this->line($this->books['bank'], 500, 0), $this->line($income, 0, 500)])
            ->assertSessionHasErrors('lines.1.cost_center_id');
        $store([$this->line($this->books['rent'], 500, 0), $this->line($this->books['bank'], 0, 400)])
            ->assertSessionHasErrors('lines');
        $store([$this->line($this->books['rent'], 0, 0), $this->line($this->books['bank'], 0, 0)])
            ->assertSessionHasErrors('lines');

        $this->asUser()->post(route('recurring-journals.store'), $this->payload(['end_date' => '2026-03-01']))
            ->assertSessionHasErrors('end_date');
        $this->asUser()->post(route('recurring-journals.store'), $this->payload(['next_due_date' => '2020-01-01']))
            ->assertSessionHasErrors('next_due_date');

        $this->assertSame(0, RecurringJournal::count());
    }

    public function test_editing_keeps_the_monthly_day_unless_the_schedule_is_changed(): void
    {
        $template = $this->makeTemplate($this->books, '2026-01-31');
        $this->travelTo('2026-02-01 10:00:00');
        $this->runScheduler();
        $this->travelTo('2026-03-31 10:00:00');
        $update = fn (array $changes) => $this->asUser()->put(
            route('recurring-journals.update', $template),
            $this->payload(['next_due_date' => '2026-02-28', ...$changes]),
        );

        $update(['description' => 'New rent'])->assertSessionHasNoErrors();
        $this->assertSame('2026-01-31', $template->refresh()->anchor_date->toDateString());
        $this->assertSame('New rent', $template->description);
        $this->assertCount(2, $template->lines);

        $update(['next_due_date' => '2026-01-31'])->assertSessionHasErrors('next_due_date');

        // Another frequency counts from the date shown, not from the old first date.
        $update(['frequency' => 'yearly'])->assertSessionHasNoErrors();
        $this->assertSame('2026-02-28', $template->refresh()->anchor_date->toDateString());

        $update(['next_due_date' => '2026-04-15'])->assertSessionHasNoErrors();
        $this->assertSame('2026-04-15', $template->refresh()->anchor_date->toDateString());
    }

    public function test_a_template_can_be_paused_resumed_and_deleted_keeping_its_entries(): void
    {
        $template = $this->makeTemplate($this->books, '2026-03-31');
        $this->runScheduler();

        $this->asUser()->post(route('recurring-journals.pause', $template))->assertSessionHas('success');
        $this->assertFalse($template->refresh()->is_active);

        $this->post(route('recurring-journals.resume', $template))->assertSessionHas('success');
        $this->assertTrue($template->refresh()->is_active);

        $this->delete(route('recurring-journals.destroy', $template))->assertSessionHas('success');
        $this->assertSame(0, RecurringJournal::count());
        $this->assertSame(1, JournalEntry::count());
    }

    public function test_a_viewer_can_look_but_not_change(): void
    {
        $template = $this->makeTemplate($this->books, '2026-03-31');
        $viewer = User::factory()->create(['tenant_id' => $this->books['tenant']->id]);
        $viewer->assignRole('Viewer');
        $this->actingAs($viewer);

        $this->get(route('recurring-journals.index'))->assertOk();
        $this->get(route('recurring-journals.create'))->assertForbidden();
        $this->post(route('recurring-journals.store'), $this->payload())->assertForbidden();
        $this->get(route('recurring-journals.edit', $template))->assertForbidden();
        $this->put(route('recurring-journals.update', $template), $this->payload())->assertForbidden();
        $this->post(route('recurring-journals.pause', $template))->assertForbidden();
        $this->post(route('recurring-journals.resume', $template))->assertForbidden();
        $this->delete(route('recurring-journals.destroy', $template))->assertForbidden();
    }

    public function test_another_services_template_is_not_found(): void
    {
        $other = $this->makeBooks('two');
        $theirs = $this->makeTemplate($other, '2026-03-31');
        $this->asUser();

        $this->get(route('recurring-journals.edit', $theirs))->assertNotFound();
        $this->put(route('recurring-journals.update', $theirs), $this->payload())->assertNotFound();
        $this->post(route('recurring-journals.pause', $theirs))->assertNotFound();
        $this->delete(route('recurring-journals.destroy', $theirs))->assertNotFound();
        $this->post(route('recurring-journals.store'), $this->payload([
            'lines' => [$this->line($other['rent'], 500, 0), $this->line($this->books['bank'], 0, 500)],
        ]))->assertSessionHasErrors('lines.0.account_id');
        $this->get(route('recurring-journals.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('templates.data', 0));
    }

    private function runScheduler(): void
    {
        auth()->logout();
        $this->assertFalse(auth()->check());

        $this->artisan('journals:post-recurring')->assertSuccessful();
    }

    private function asUser(): static
    {
        return $this->actingAs($this->books['user']);
    }

    /**
     * @return array<int, string>
     */
    private function postedDates(): array
    {
        return JournalEntry::query()->orderBy('date')->get()->map(fn (JournalEntry $entry) => $entry->date->toDateString())->all();
    }

    /**
     * @return array{tenant: Tenant, user: User, rent: Account, bank: Account, center: CostCenter}
     */
    private function makeBooks(string $slug): array
    {
        $tenant = Tenant::create(['name' => $slug, 'slug' => $slug, 'base_currency' => 'EGP']);
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole('Super Admin');

        return [
            'tenant' => $tenant,
            'user' => $user,
            'rent' => $this->makeAccount($tenant, '5000', AccountType::Expense),
            'bank' => $this->makeAccount($tenant, '1100', AccountType::Asset),
            'center' => CostCenter::create(['tenant_id' => $tenant->id, 'name' => 'Office', 'type' => 'cost']),
        ];
    }

    private function makeAccount(Tenant $tenant, string $code, AccountType $type, string $currency = 'EGP'): Account
    {
        return Account::create([
            'tenant_id' => $tenant->id, 'code' => $code, 'name' => "Account $code", 'type' => $type,
            'normal_balance' => 'debit', 'currency' => $currency,
        ]);
    }

    private function makeTemplate(array $books, string $due, array $attributes = []): RecurringJournal
    {
        $template = RecurringJournal::create([
            'tenant_id' => $books['tenant']->id,
            'created_by' => $books['user']->id,
            'description' => 'Office rent',
            'frequency' => RecurrenceFrequency::Monthly,
            'anchor_date' => $due,
            'next_due_date' => $due,
            'is_active' => true,
            ...$attributes,
        ]);
        $template->lines()->createMany([
            ['account_id' => $books['rent']->id, 'debit' => 500, 'credit' => 0, 'cost_center_id' => $books['center']->id],
            ['account_id' => $books['bank']->id, 'debit' => 0, 'credit' => 500, 'cost_center_id' => $books['center']->id],
        ]);

        return $template;
    }

    private function line(Account $account, float $debit, float $credit, array $extra = []): array
    {
        return [
            'account_id' => $account->id,
            'debit' => $debit,
            'credit' => $credit,
            'cost_center_id' => $this->books['center']->id,
            ...$extra,
        ];
    }

    private function payload(array $changes = []): array
    {
        return [
            'description' => 'Office rent',
            'reference' => null,
            'frequency' => 'monthly',
            'next_due_date' => '2026-03-31',
            'end_date' => null,
            'lines' => [$this->line($this->books['rent'], 500, 0), $this->line($this->books['bank'], 0, 500)],
            ...$changes,
        ];
    }
}
