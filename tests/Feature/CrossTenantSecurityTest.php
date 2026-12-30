<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Models\Account;
use App\Models\Client;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Excel\ExcelExport;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class CrossTenantSecurityTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Tenant $otherTenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $this->tenant = Tenant::create(['name' => 'Test Co', 'slug' => 'test-co', 'base_currency' => 'EGP']);
        $this->otherTenant = Tenant::create(['name' => 'Other Co', 'slug' => 'other-co', 'base_currency' => 'EGP']);
    }

    private function userWithRole(string $role, ?Tenant $tenant = null): User
    {
        $user = User::factory()->create(['tenant_id' => ($tenant ?? $this->tenant)->id]);
        $user->assignRole($role);

        return $user;
    }

    public function test_tenant_admin_cannot_update_a_user_in_another_tenant(): void
    {
        $this->actingAs($this->userWithRole('Super Admin'));
        $foreign = $this->userWithRole('Accountant', $this->otherTenant);

        $this->put(route('users.update', $foreign), ['status' => 'suspended', 'role' => 'Viewer'])
            ->assertForbidden();

        $this->assertSame('active', $foreign->fresh()->status->value);
        $this->assertTrue($foreign->fresh()->hasRole('Accountant'));
    }

    public function test_tenant_admin_cannot_update_a_platform_admin(): void
    {
        $this->actingAs($this->userWithRole('Super Admin'));
        $platformAdmin = $this->userWithRole('Platform Admin');

        $this->put(route('users.update', $platformAdmin), ['status' => 'suspended', 'role' => 'Viewer'])
            ->assertForbidden();

        $this->assertTrue($platformAdmin->fresh()->hasRole('Platform Admin'));
    }

    public function test_portal_manager_cannot_change_a_platform_admins_role(): void
    {
        $this->actingAs($this->userWithRole('Portal Manager'));
        $platformAdmin = $this->userWithRole('Platform Admin');

        $this->put(route('platform.users.assign-role', $platformAdmin), ['role' => 'Viewer'])
            ->assertForbidden();

        $this->assertTrue($platformAdmin->fresh()->hasRole('Platform Admin'));
    }

    public function test_tenant_admin_cannot_grant_the_portal_manager_role(): void
    {
        $this->actingAs($this->userWithRole('Super Admin'));
        $colleague = $this->userWithRole('Viewer');

        $this->put(route('users.update', $colleague), ['status' => 'active', 'role' => 'Portal Manager'])
            ->assertInvalid(['role']);

        $this->assertTrue($colleague->fresh()->hasRole('Viewer'));
        $this->assertFalse($colleague->fresh()->hasRole('Portal Manager'));
    }

    public function test_tenant_admin_is_not_offered_platform_roles(): void
    {
        $this->actingAs($this->userWithRole('Super Admin'));

        $this->get(route('users.index'))->assertInertia(fn ($page) => $page->where(
            'availableRoles',
            fn ($roles) => collect($roles)->intersect(['Platform Admin', 'Portal Manager'])->isEmpty(),
        ));
    }

    public function test_demoted_portal_manager_with_no_service_is_signed_out(): void
    {
        $user = User::factory()->create(['tenant_id' => null]);
        $user->assignRole('Viewer');

        $this->actingAs($user)->get(route('accounts.index'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', 'Your account is not assigned to any service. Contact your administrator.');

        $this->assertGuest();
    }

    public function test_user_removed_from_every_service_is_signed_out(): void
    {
        $user = $this->userWithRole('Accountant');
        $this->actingAs($this->userWithRole('Platform Admin'))
            ->put(route('platform.users.assign-tenant', $user), ['tenant_ids' => []])
            ->assertRedirect(route('users.index'));

        $this->actingAs($user->fresh())->get(route('accounts.index'))->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_foreign_tenant_records_are_rejected_by_validation(): void
    {
        $this->actingAs($this->userWithRole('Super Admin'));

        $foreignClient = Client::withoutGlobalScopes()->create(['tenant_id' => $this->otherTenant->id, 'name' => 'Foreign']);
        $foreignAccount = Account::withoutGlobalScopes()->create([
            'tenant_id' => $this->otherTenant->id,
            'code' => '9999',
            'name' => 'Foreign AR',
            'type' => AccountType::Asset,
            'normal_balance' => 'debit',
        ]);

        $this->post(route('invoices.store'), [
            'client_id' => $foreignClient->id,
            'invoice_number' => 'INV-X',
            'issue_date' => '2026-01-01',
            'due_date' => '2026-01-31',
            'receivable_account_id' => $foreignAccount->id,
            'lines' => [['description' => 'x', 'quantity' => 1, 'unit_price' => 10, 'account_id' => $foreignAccount->id]],
        ])->assertSessionHasErrors(['client_id', 'receivable_account_id', 'lines.0.account_id']);
    }

    public function test_users_of_a_deactivated_tenant_are_logged_out(): void
    {
        $user = $this->userWithRole('Super Admin');
        $this->actingAs($user);
        $this->get(route('dashboard'))->assertOk();

        $this->tenant->update(['is_active' => false]);

        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_booking_calendar_rejects_a_foreign_tenants_item(): void
    {
        $this->actingAs($this->userWithRole('Super Admin'));

        $this->getJson(route('bookings.calendar', [
            'from' => '2026-01-01',
            'to' => '2026-01-31',
            'bookable_item_id' => 999999,
        ]))->assertJsonValidationErrors('bookable_item_id');
    }

    public function test_responses_carry_security_headers(): void
    {
        $this->get(route('login'))
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Content-Security-Policy-Report-Only');
    }

    public function test_export_writes_formula_like_strings_as_text(): void
    {
        $response = ExcelExport::download('t.xlsx', ['Name'], [['=HYPERLINK("http://evil")'], ['+1'], ['-1+1'], ['@SUM(A1)'], ['safe']]);

        ob_start();
        $response->sendContent();
        $content = ob_get_clean();

        $path = tempnam(sys_get_temp_dir(), 'xl');
        file_put_contents($path, $content);
        $sheet = IOFactory::load($path)->getActiveSheet();
        unlink($path);

        foreach (['A2', 'A3', 'A4', 'A5'] as $cell) {
            $this->assertSame('s', $sheet->getCell($cell)->getDataType());
        }
        $this->assertSame('=HYPERLINK("http://evil")', $sheet->getCell('A2')->getValue());
    }
}
