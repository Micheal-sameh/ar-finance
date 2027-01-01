<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Models\Account;
use App\Models\Attachment;
use App\Models\Bill;
use App\Models\Expense;
use App\Models\JournalEntry;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vendor;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AttachmentTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Tenant $otherTenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        Storage::fake('local');

        $this->tenant = Tenant::create(['name' => 'Test Co', 'slug' => 'test-co', 'base_currency' => 'EGP']);
        $this->otherTenant = Tenant::create(['name' => 'Other Co', 'slug' => 'other-co', 'base_currency' => 'EGP']);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function parents(): array
    {
        return [
            'journal entry' => ['journals', 'entry'],
            'bill' => ['bills', 'bill'],
            'expense' => ['expenses', 'expense'],
        ];
    }

    private function userWithRole(string $role, ?Tenant $tenant = null): User
    {
        $user = User::factory()->create(['tenant_id' => ($tenant ?? $this->tenant)->id]);
        $user->assignRole($role);

        return $user;
    }

    private function platformAdmin(): User
    {
        $user = User::factory()->create(['tenant_id' => null]);
        $user->assignRole('Platform Admin');

        return $user;
    }

    private function record(string $area, ?Tenant $tenant = null): Model
    {
        $tenantId = ($tenant ?? $this->tenant)->id;

        if ($area === 'journals') {
            return JournalEntry::create([
                'tenant_id' => $tenantId,
                'date' => '2027-01-01',
                'description' => 'Cashier report',
                'source_type' => 'manual',
                'posted_at' => now(),
                'created_by' => User::factory()->create(['tenant_id' => $tenantId])->id,
            ]);
        }

        $account = Account::create([
            'tenant_id' => $tenantId,
            'code' => '2000',
            'name' => 'Accounts Payable',
            'type' => AccountType::Liability,
            'normal_balance' => 'credit',
        ]);

        if ($area === 'expenses') {
            return Expense::create([
                'tenant_id' => $tenantId,
                'description' => 'Printer paper',
                'account_id' => $account->id,
                'payable_account_id' => $account->id,
                'amount' => 50,
                'date' => '2027-01-01',
                'status' => 'pending',
            ]);
        }

        return Bill::create([
            'tenant_id' => $tenantId,
            'vendor_id' => Vendor::create(['tenant_id' => $tenantId, 'name' => 'Supplier'])->id,
            'bill_number' => 'BILL-1',
            'bill_date' => '2027-01-01',
            'due_date' => '2027-01-31',
            'status' => 'draft',
            'payable_account_id' => $account->id,
        ]);
    }

    private function attachmentOn(Model $record, string $name = 'receipt.jpg', string $mime = 'image/jpeg'): Attachment
    {
        $path = "attachments/{$record->tenant_id}/".fake()->uuid().'.jpg';
        Storage::disk('local')->put($path, 'file-bytes');

        return Attachment::create([
            'tenant_id' => $record->tenant_id,
            'attachable_type' => $record::class,
            'attachable_id' => $record->getKey(),
            'path' => $path,
            'original_name' => $name,
            'mime_type' => $mime,
            'size' => 10,
        ]);
    }

    /**
     * An upload whose type is sniffed from its bytes, unlike UploadedFile::fake()
     * which trusts the file name.
     */
    private function realUpload(string $name, string $contents): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'att');
        file_put_contents($path, $contents);

        return new UploadedFile($path, $name, null, null, true);
    }

    #[DataProvider('parents')]
    public function test_a_photo_can_be_attached_and_is_listed_on_the_detail_page(string $area, string $prop): void
    {
        $user = $this->userWithRole('Accountant');
        $record = $this->record($area);

        $this->actingAs($user)
            ->post(route("{$area}.attachments.store", $record), ['file' => UploadedFile::fake()->create('receipt.jpg', 200, 'image/jpeg')])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $attachment = Attachment::firstOrFail();

        $this->assertSame($this->tenant->id, $attachment->tenant_id);
        $this->assertSame($record::class, $attachment->attachable_type);
        $this->assertSame($record->getKey(), $attachment->attachable_id);
        $this->assertSame($user->id, $attachment->uploaded_by);
        $this->assertSame('receipt.jpg', $attachment->original_name);
        $this->assertStringStartsWith("attachments/{$this->tenant->id}/", $attachment->path);
        Storage::disk('local')->assertExists($attachment->path);

        $this->get(route("{$area}.show", $record))->assertInertia(fn (AssertableInertia $page) => $page
            ->has($prop)
            ->where('attachments.canManage', true)
            ->has('attachments.files', 1)
            ->where('attachments.files.0.name', 'receipt.jpg')
            ->where('attachments.files.0.uploaded_by', $user->name)
            ->missing('attachments.files.0.path'));
    }

    public function test_a_pdf_and_a_real_iphone_heic_photo_are_accepted(): void
    {
        $this->actingAs($this->userWithRole('Accountant'));
        $record = $this->record('journals');
        $heic = "\x00\x00\x00\x18ftypheic\x00\x00\x00\x00mif1heic".str_repeat("\x00", 64);

        foreach ([$this->realUpload('report.pdf', "%PDF-1.4\n%test"), $this->realUpload('IMG_0001.HEIC', $heic)] as $file) {
            $this->post(route('journals.attachments.store', $record), ['file' => $file])->assertSessionHasNoErrors();
        }

        $this->assertDatabaseCount('attachments', 2);
    }

    public function test_other_file_types_are_rejected_even_when_renamed(): void
    {
        $this->actingAs($this->userWithRole('Accountant'));
        $record = $this->record('journals');

        $files = [
            UploadedFile::fake()->create('script.exe', 10, 'application/x-msdownload'),
            UploadedFile::fake()->create('page.svg', 10, 'image/svg+xml'),
            $this->realUpload('receipt.jpg', '<!DOCTYPE html><html><script>alert(1)</script></html>'),
            $this->realUpload('receipt.html', "%PDF-1.4\n%test"),
        ];

        foreach ($files as $file) {
            $this->post(route('journals.attachments.store', $record), ['file' => $file])->assertInvalid(['file']);
        }

        $this->post(route('journals.attachments.store', $record))->assertInvalid(['file']);
        $this->assertDatabaseCount('attachments', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_a_file_over_ten_megabytes_is_rejected(): void
    {
        $this->actingAs($this->userWithRole('Accountant'));
        $record = $this->record('journals');

        $this->post(route('journals.attachments.store', $record), ['file' => UploadedFile::fake()->create('big.pdf', 10241, 'application/pdf')])
            ->assertInvalid(['file']);
        $this->post(route('journals.attachments.store', $record), ['file' => UploadedFile::fake()->create('ok.pdf', 10240, 'application/pdf')])
            ->assertValid();

        $this->assertDatabaseCount('attachments', 1);
    }

    #[DataProvider('parents')]
    public function test_a_viewer_can_open_but_not_add_or_remove_files(string $area): void
    {
        $record = $this->record($area);
        $attachment = $this->attachmentOn($record);
        $this->actingAs($this->userWithRole('Viewer'));

        $this->get(route('attachments.show', $attachment))->assertOk();
        $this->get(route("{$area}.show", $record))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('attachments.canManage', false));
        $this->post(route("{$area}.attachments.store", $record), ['file' => UploadedFile::fake()->create('a.jpg', 1, 'image/jpeg')])
            ->assertForbidden();
        $this->delete(route('attachments.destroy', $attachment))->assertForbidden();

        $this->assertDatabaseCount('attachments', 1);
        Storage::disk('local')->assertExists($attachment->path);
    }

    public function test_the_private_disk_does_not_serve_the_file_without_a_signed_url(): void
    {
        $attachment = $this->attachmentOn($this->record('journals'));

        $this->actingAs($this->userWithRole('Super Admin'))->get('/storage/'.$attachment->path)->assertForbidden();
    }

    public function test_a_user_who_cannot_view_the_record_cannot_download_its_files(): void
    {
        $attachment = $this->attachmentOn($this->record('bills'));

        $this->actingAs($this->userWithRole('Booking Agent'))->get(route('attachments.show', $attachment))->assertForbidden();
    }

    public function test_a_guest_cannot_download(): void
    {
        $attachment = $this->attachmentOn($this->record('journals'));

        $this->get(route('attachments.show', $attachment))->assertRedirect(route('login'));
    }

    #[DataProvider('parents')]
    public function test_another_tenant_cannot_read_add_or_remove_files(string $area): void
    {
        $record = $this->record($area);
        $attachment = $this->attachmentOn($record);
        $this->actingAs($this->userWithRole('Super Admin', $this->otherTenant));

        $this->get(route('attachments.show', $attachment))->assertNotFound();
        $this->delete(route('attachments.destroy', $attachment))->assertNotFound();
        $this->post(route("{$area}.attachments.store", $record), ['file' => UploadedFile::fake()->create('a.jpg', 1, 'image/jpeg')])
            ->assertNotFound();

        $this->assertDatabaseCount('attachments', 1);
        Storage::disk('local')->assertExists($attachment->path);
    }

    public function test_an_attachment_pointing_at_another_tenants_record_is_not_served(): void
    {
        $attachment = $this->attachmentOn($this->record('journals'));
        $attachment->forceFill(['tenant_id' => $this->otherTenant->id])->save();

        $this->actingAs($this->userWithRole('Super Admin', $this->otherTenant))
            ->get(route('attachments.show', $attachment))
            ->assertNotFound();
    }

    public function test_a_platform_admin_works_in_the_records_tenant_without_switching(): void
    {
        $record = $this->record('bills');
        $this->actingAs($this->platformAdmin());

        $this->post(route('bills.attachments.store', $record), ['file' => UploadedFile::fake()->create('a.jpg', 1, 'image/jpeg')])
            ->assertSessionHasNoErrors();

        $attachment = Attachment::firstOrFail();
        $this->assertSame($this->tenant->id, $attachment->tenant_id);

        $this->get(route('attachments.show', $attachment))->assertOk();
        $this->delete(route('attachments.destroy', $attachment))->assertRedirect();
        $this->assertDatabaseCount('attachments', 0);
    }

    public function test_a_platform_admin_switched_into_another_tenant_is_kept_out(): void
    {
        $attachment = $this->attachmentOn($this->record('journals'));

        $this->actingAs($this->platformAdmin())
            ->withSession(['acting_tenant_id' => $this->otherTenant->id])
            ->get(route('attachments.show', $attachment))
            ->assertNotFound();
    }

    public function test_images_and_pdfs_open_in_the_browser_and_can_be_downloaded(): void
    {
        $this->actingAs($this->userWithRole('Accountant'));
        $record = $this->record('journals');
        $image = $this->attachmentOn($record, 'إيصال.jpg');

        $view = $this->get(route('attachments.show', $image))->assertOk();
        $this->assertStringStartsWith('inline', $view->headers->get('Content-Disposition'));
        $this->assertSame('image/jpeg', $view->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', $view->headers->get('Cache-Control'));
        $this->assertSame('file-bytes', $view->streamedContent());

        $download = $this->get(route('attachments.show', [$image, 'download' => 1]))->assertOk();
        $this->assertStringStartsWith('attachment', $download->headers->get('Content-Disposition'));

        $heic = $this->attachmentOn($record, 'photo.heic', 'image/heic');
        $this->assertStringStartsWith('attachment', $this->get(route('attachments.show', $heic))->headers->get('Content-Disposition'));
    }

    public function test_a_missing_file_is_a_404(): void
    {
        $attachment = $this->attachmentOn($this->record('journals'));
        Storage::disk('local')->delete($attachment->path);

        $this->actingAs($this->userWithRole('Accountant'))->get(route('attachments.show', $attachment))->assertNotFound();
    }

    public function test_removing_an_attachment_deletes_the_file_and_is_audited(): void
    {
        $attachment = $this->attachmentOn($this->record('expenses'));

        $this->actingAs($this->userWithRole('Accountant'))
            ->delete(route('attachments.destroy', $attachment))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseCount('attachments', 0);
        Storage::disk('local')->assertMissing($attachment->path);
        $this->assertDatabaseHas('audit_logs', ['auditable_type' => Attachment::class, 'auditable_id' => $attachment->id, 'action' => 'deleted']);
    }
}
