<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Enums\JournalImportStatus;
use App\Exceptions\JournalImportException;
use App\Jobs\ImportJournalEntriesJob;
use App\Models\Account;
use App\Models\CostCenter;
use App\Models\JournalEntry;
use App\Models\JournalImport;
use App\Models\Tenant;
use App\Models\User;
use App\Repositories\Eloquent\EloquentJournalImportRepository;
use App\Services\JournalImportService;
use App\Services\JournalService;
use App\Support\TenantContext;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use ReflectionMethod;
use Tests\TestCase;

class JournalImportTest extends TestCase
{
    use RefreshDatabase;

    private const HEADER = "entry,date,description,reference,account_code,debit,credit,cost_center,line_description\n";

    private User $user;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $this->tenant = Tenant::create(['name' => 'Test Co', 'slug' => 'test-co']);
        $this->user = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $this->user->assignRole('Super Admin');

        $this->account('1000', 'Cash', AccountType::Asset, 'debit');
        $this->account('4000', 'Sales', AccountType::Revenue, 'credit');
        $this->account('5000', 'Rent', AccountType::Expense, 'debit');
        CostCenter::create(['tenant_id' => $this->tenant->id, 'name' => 'Shop', 'type' => 'profit']);
        CostCenter::create(['tenant_id' => $this->tenant->id, 'name' => 'Admin', 'type' => 'cost']);
    }

    private function account(string $code, string $name, AccountType $type, string $normalBalance, ?Tenant $tenant = null): Account
    {
        return Account::create([
            'tenant_id' => ($tenant ?? $this->tenant)->id,
            'code' => $code,
            'name' => $name,
            'type' => $type,
            'normal_balance' => $normalBalance,
        ]);
    }

    private function csvFile(string $contents): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('journals.csv', self::HEADER.$contents);
    }

    private function import(string $rows, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->user)->post(route('journals.import'), ['file' => $this->csvFile($rows)]);
    }

    /**
     * Uploads the file, then presses Save on the preview (the queue is sync in tests, so the job runs inline).
     */
    private function importAndSave(string $rows): JournalImport
    {
        $this->import($rows)->assertSessionHasNoErrors();

        $import = JournalImport::latest('id')->firstOrFail();
        $this->actingAs($this->user)->post(route('journals.import.confirm', $import))->assertRedirect(route('journals.import.show', $import));

        return $import->refresh();
    }

    public function test_import_template_downloads_an_xlsx_workbook(): void
    {
        $response = $this->actingAs($this->user)->get(route('journals.import-template'));

        $response->assertOk();
        $response->assertHeader('content-disposition', 'attachment; filename=journal-entries-import-template.xlsx');
    }

    public function test_importing_posts_every_entry_with_all_its_lines(): void
    {
        $csv = <<<'CSV'
A1,2026-01-10,Cash sale,INV-1,1000,,"1,150.50",Shop,
A1,2026-01-10,Cash sale,INV-1,4000,1150.50,,Shop,Sale
B1,2026-01-11,Pay rent,,5000,,300,Admin,
B1,2026-01-11,Pay rent,,1000,300,,Shop,
CSV;

        $import = $this->importAndSave($csv);

        $this->assertSame(JournalImportStatus::Completed, $import->status);
        $this->assertSame(2, $import->entries_processed);

        $this->assertSame(2, JournalEntry::count());
        $sale = JournalEntry::where('description', 'Cash sale')->with('lines')->first();
        $this->assertSame('INV-1', $sale->reference);
        $this->assertCount(2, $sale->lines);
        $this->assertEqualsWithDelta(1150.50, (float) $sale->lines->sum('debit'), 0.001);
        $this->assertEqualsWithDelta(1150.50, (float) $sale->lines->sum('credit'), 0.001);
    }

    public function test_amounts_stay_on_the_side_they_were_entered(): void
    {
        // A cash sale: one debit on the asset, several revenue credits.
        $csv = <<<'CSV'
A1,2026-12-31,Cashier sales,INV-1,1000,20500,,Shop,
A1,2026-12-31,Cashier sales,INV-1,4000,,8000,Shop,
A1,2026-12-31,Cashier sales,INV-1,4000,,7500,Shop,
A1,2026-12-31,Cashier sales,INV-1,4000,,5000,Shop,
CSV;

        $this->importAndSave($csv);

        $lines = JournalEntry::first()->lines;
        $revenue = $lines->where('account_id', Account::where('code', '4000')->value('id'));
        $this->assertEqualsWithDelta(20500, (float) $revenue->sum('credit'), 0.001);
        $this->assertEqualsWithDelta(0, (float) $revenue->sum('debit'), 0.001);
        $this->assertEqualsWithDelta(20500, (float) $lines->sum('debit'), 0.001);
    }

    public function test_progress_can_be_recorded_for_every_entry_on_a_server_database(): void
    {
        // The other tests run on SQLite, which skips the second connection.
        // Opening a MySQL connection is lazy, so no server is needed here.
        $original = config('database.default');
        config(['database.default' => 'mysql']);

        try {
            $progressConnection = new ReflectionMethod(EloquentJournalImportRepository::class, 'progressConnection');
            $repository = new EloquentJournalImportRepository;

            $progressConnection->invoke($repository);
            $second = $progressConnection->invoke($repository);

            $this->assertNotSame(DB::connection(), $second);
        } finally {
            config(['database.default' => $original]);
            DB::purge('journal_import_progress');
        }
    }

    public function test_one_bad_entry_means_nothing_posts_and_every_problem_is_reported(): void
    {
        $csv = <<<'CSV'
A1,2026-01-10,Good,,1000,,100,Shop,
A1,2026-01-10,Good,,4000,100,,Shop,
B1,2026-01-10,Unbalanced,,1000,,100,Shop,
B1,2026-01-10,Unbalanced,,4000,90,,Shop,
C1,2026-01-10,Unknown,,9999,100,,Shop,
C1,2026-01-10,Unknown,,4000,,100,Shop,
CSV;

        $response = $this->import($csv);

        $response->assertSessionHasErrors('file');
        $message = session('errors')->first('file');
        $this->assertStringContainsString('do not balance', $message);
        $this->assertStringContainsString('account "9999" was not found', $message);
        $this->assertSame(0, JournalEntry::count());
    }

    public function test_parent_and_inactive_accounts_are_rejected(): void
    {
        $parent = Account::where('code', '1000')->first();
        Account::create([
            'tenant_id' => $this->tenant->id, 'code' => '1010', 'name' => 'Petty', 'type' => AccountType::Asset,
            'normal_balance' => 'debit', 'parent_id' => $parent->id,
        ]);
        $this->account('1500', 'Closed', AccountType::Asset, 'debit')->update(['is_active' => false]);

        $csv = <<<'CSV'
A1,2026-01-10,Parent,,1000,100,,Shop,
A1,2026-01-10,Parent,,4000,,100,Shop,
B1,2026-01-10,Inactive,,1500,100,,Shop,
B1,2026-01-10,Inactive,,4000,,100,Shop,
CSV;

        $this->import($csv)->assertSessionHasErrors('file');
        $message = session('errors')->first('file');
        $this->assertStringContainsString('parent account', $message);
        $this->assertStringContainsString('inactive', $message);
        $this->assertSame(0, JournalEntry::count());
    }

    public function test_cost_center_is_required_and_must_match_the_account_type(): void
    {
        $csv = <<<'CSV'
A1,2026-01-10,No center,,1000,100,,,
A1,2026-01-10,No center,,4000,,100,Admin,
B1,2026-01-10,Wrong type,,1000,100,,Shop,
B1,2026-01-10,Wrong type,,5000,,100,Shop,
CSV;

        $this->import($csv)->assertSessionHasErrors('file');
        $message = session('errors')->first('file');
        $this->assertStringContainsString('Row 2: a cost center is required.', $message);
        $this->assertStringContainsString('revenue accounts require a profit center', $message);
        $this->assertStringContainsString('cost accounts require a cost center', $message);
        $this->assertSame(0, JournalEntry::count());
    }

    public function test_rows_of_one_entry_must_agree_on_date_and_description(): void
    {
        $csv = <<<'CSV'
A1,2026-01-10,First,,1000,100,,Shop,
A1,2026-01-11,Second,,4000,,100,Shop,
CSV;

        $this->import($csv)->assertSessionHasErrors('file');
        $this->assertStringContainsString('date differs', session('errors')->first('file'));
        $this->assertSame(0, JournalEntry::count());
    }

    public function test_structural_problems_are_rejected(): void
    {
        $csv = <<<'CSV'
A1,not-a-date,Bad date,,1000,100,,Shop,
A1,2026-01-10,Both sides,,4000,100,100,Shop,
A1,2026-01-10,Neither,,4000,,,Shop,
A1,2026-01-10,Text,,4000,abc,,Shop,
CSV;

        $this->import($csv)->assertSessionHasErrors('file');
        $message = session('errors')->first('file');
        $this->assertStringContainsString('not a valid date', $message);
        $this->assertStringContainsString('not both or neither', $message);
        $this->assertStringContainsString('must be numbers', $message);
        $this->assertSame(0, JournalEntry::count());
    }

    public function test_another_tenants_account_code_is_not_found(): void
    {
        $other = Tenant::create(['name' => 'Other Co', 'slug' => 'other-co']);
        $this->account('7777', 'Secret', AccountType::Asset, 'debit', $other);

        $csv = <<<'CSV'
A1,2026-01-10,Cross,,7777,100,,Shop,
A1,2026-01-10,Cross,,4000,,100,Shop,
CSV;

        $this->import($csv)->assertSessionHasErrors('file');
        $this->assertStringContainsString('account "7777" was not found', session('errors')->first('file'));
        $this->assertSame(0, JournalEntry::withoutGlobalScopes()->count());
    }

    public function test_the_service_refuses_to_prepare_an_import_without_a_single_tenant(): void
    {
        $row = ['row' => 2, 'entry' => 'A1', 'date' => '2026-01-10', 'description' => 'x', 'reference' => null, 'account_code' => '1000', 'debit' => 100.0, 'credit' => 0.0, 'cost_center' => 'Shop', 'line_description' => null];

        try {
            app(TenantContext::class)->runAs(null, fn () => app(JournalService::class)->prepareImport([$row, $row], $this->user->id));
            $this->fail('Expected a JournalImportException.');
        } catch (JournalImportException $e) {
            $this->assertStringContainsString('single tenant', implode(' ', $e->rowErrors()));
        }
    }

    public function test_a_platform_admin_imports_into_the_service_chosen_in_the_combined_view(): void
    {
        $admin = User::factory()->create(['tenant_id' => null]);
        $admin->assignRole('Platform Admin');
        $csv = "A1,2026-01-10,Sale,,1000,,100,Shop,\nA1,2026-01-10,Sale,,4000,100,,Shop,\n";
        $file = fn () => $this->csvFile($csv);

        $this->actingAs($admin)->post(route('journals.import'), ['file' => $file()])->assertRedirect(route('platform.dashboard'));
        $this->assertSame(0, JournalImport::withoutGlobalScopes()->count());
        $this->actingAs($admin)->get(route('journals.import-template'))->assertOk();

        $this->actingAs($admin)->post(route('journals.import'), ['file' => $file(), 'for_tenant' => $this->tenant->id])->assertSessionHasNoErrors();
        $import = JournalImport::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->assertSame($this->tenant->id, $import->tenant_id);

        $this->actingAs($admin)->post(route('journals.import.confirm', $import))->assertRedirect();

        $this->assertSame(JournalImportStatus::Completed, $import->refresh()->status);
        $this->assertSame(1, JournalEntry::withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->count());
    }

    public function test_a_viewer_cannot_import_journals(): void
    {
        $viewer = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $viewer->assignRole('Viewer');

        $this->import("A1,2026-01-10,X,,1000,100,,Shop,\n", $viewer)->assertForbidden();
        $this->actingAs($viewer)->get(route('journals.import-template'))->assertForbidden();
    }

    public function test_imported_entries_appear_on_the_journal_list(): void
    {
        $this->importAndSave("A1,2026-01-10,Imported sale,,1000,,100,Shop,\nA1,2026-01-10,Imported sale,,4000,100,,Shop,\n");

        $this->actingAs($this->user)->get(route('journals.index'))
            ->assertOk()
            ->assertSee('Imported sale');
    }

    private const BALANCED = "A1,2026-01-10,Cash sale,INV-1,1000,,100,Shop,\nA1,2026-01-10,Cash sale,INV-1,4000,100,,Shop,\n";

    public function test_uploading_only_previews_and_posts_nothing_until_save(): void
    {
        $this->import(self::BALANCED)->assertSessionHasNoErrors();

        $import = JournalImport::firstOrFail();
        $this->assertSame(JournalImportStatus::Previewed, $import->status);
        $this->assertSame(1, $import->entries_total);
        $this->assertSame(0, JournalEntry::count());

        $this->actingAs($this->user)->get(route('journals.import.show', $import))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Accounting/Journals/ImportPreview')
                ->where('import.status', 'previewed')
                ->where('import.can_save', true)
                ->where('import.preview.0.description', 'Cash sale')
                ->has('import.preview.0.lines', 2));
    }

    public function test_save_queues_a_job_and_the_job_posts_with_progress(): void
    {
        Queue::fake();
        $this->import(self::BALANCED);
        $import = JournalImport::firstOrFail();

        $this->actingAs($this->user)->post(route('journals.import.confirm', $import))->assertRedirect();

        Queue::assertPushed(ImportJournalEntriesJob::class, fn ($job) => $job->journalImportId === $import->id && $job->tenantId === $this->tenant->id);
        $this->assertSame(JournalImportStatus::Processing, $import->refresh()->status);
        $this->assertSame(0, JournalEntry::count());

        // Run the job as a worker would: no logged-in user, tenant passed in.
        auth()->logout();
        (new ImportJournalEntriesJob($import->id, $this->tenant->id))->handle(app(JournalImportService::class), app(TenantContext::class));

        $import->refresh();
        $this->assertSame(JournalImportStatus::Completed, $import->status);
        $this->assertSame(1, $import->entries_processed);
        $this->assertSame(1, JournalEntry::withoutGlobalScopes()->count());
    }

    public function test_saving_twice_does_not_post_twice(): void
    {
        $import = $this->importAndSave(self::BALANCED);

        $this->actingAs($this->user)->post(route('journals.import.confirm', $import))
            ->assertSessionHas('error', 'This import has already been saved.');

        $this->assertSame(1, JournalEntry::count());
    }

    public function test_the_import_fails_cleanly_when_the_data_changed_after_the_preview(): void
    {
        $this->import(self::BALANCED);
        Account::where('code', '1000')->update(['is_active' => false]);
        $import = JournalImport::firstOrFail();

        $this->actingAs($this->user)->post(route('journals.import.confirm', $import));

        $import->refresh();
        $this->assertSame(JournalImportStatus::Failed, $import->status);
        $this->assertStringContainsString('inactive', implode("\n", $import->errors));
        $this->assertSame(0, JournalEntry::count());
    }

    public function test_viewers_and_other_tenants_cannot_see_or_save_an_import(): void
    {
        $this->import(self::BALANCED);
        $import = JournalImport::firstOrFail();

        $viewer = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $viewer->assignRole('Viewer');
        $this->actingAs($viewer)->get(route('journals.import.show', $import))->assertForbidden();
        $this->actingAs($viewer)->post(route('journals.import.confirm', $import))->assertForbidden();

        $other = Tenant::create(['name' => 'Other Co', 'slug' => 'other-co']);
        $outsider = User::factory()->create(['tenant_id' => $other->id]);
        $outsider->assignRole('Super Admin');
        $this->actingAs($outsider)->get(route('journals.import.show', $import))->assertNotFound();
        $this->actingAs($outsider)->post(route('journals.import.confirm', $import))->assertNotFound();

        $this->assertSame(0, JournalEntry::withoutGlobalScopes()->count());
    }
}
