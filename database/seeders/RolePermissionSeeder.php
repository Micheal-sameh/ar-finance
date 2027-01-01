<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Seeds the module → permission → role matrix. As new modules land, add
 * their `<module>.*` permissions here and slot them into the right roles
 * rather than checking role names directly anywhere in the app.
 */
class RolePermissionSeeder extends Seeder
{
    /**
     * @var array<int, string>
     */
    public const PERMISSIONS = [
        'accounts.view',
        'accounts.create',
        'accounts.manage',
        'accounts.delete',
        'journals.view',
        'journals.create',
        'journals.post',
        'periods.lock',
        'clients.view',
        'clients.manage',
        'vendors.view',
        'vendors.manage',
        'invoices.view',
        'invoices.create',
        'invoices.manage',
        'expenses.view',
        'expenses.create',
        'expenses.manage',
        'cost_centers.view',
        'cost_centers.manage',
        'purchase_orders.view',
        'purchase_orders.create',
        'purchase_orders.manage',
        'bills.view',
        'bills.create',
        'bills.manage',
        'fixed_assets.view',
        'fixed_assets.manage',
        'employees.view',
        'employees.manage',
        'payroll.view',
        'payroll.create',
        'payroll.manage',
        'bank_accounts.view',
        'bank_accounts.manage',
        'exchange_rates.view',
        'exchange_rates.manage',
        'users.view',
        'users.manage',
        'platform.access',
        'tenants.manage',
        'bookable_items.view',
        'bookable_items.manage',
        'bookable_items.accounting',
        'bookings.view',
        'bookings.create',
        'bookings.manage',
        'donations.view',
        'donations.create',
        'donations.manage',
        'treasury.view',
        'treasury.request',
        'treasury.manage',
    ];

    /**
     * Transactions + accounting, no settings/user management — matches
     * the Accountant row of the module access matrix.
     *
     * @var array<int, string>
     */
    private const ACCOUNTANT_PERMISSIONS = [
        'accounts.view',
        'journals.view',
        'journals.create',
        'journals.post',
        'clients.view',
        'clients.manage',
        'vendors.view',
        'vendors.manage',
        'invoices.view',
        'invoices.create',
        'invoices.manage',
        'expenses.view',
        'expenses.create',
        'expenses.manage',
        'cost_centers.view',
        'cost_centers.manage',
        'purchase_orders.view',
        'purchase_orders.create',
        'purchase_orders.manage',
        'bills.view',
        'bills.create',
        'bills.manage',
        'fixed_assets.view',
        'fixed_assets.manage',
        'employees.view',
        'employees.manage',
        'payroll.view',
        'payroll.create',
        'payroll.manage',
        'bank_accounts.view',
        'bank_accounts.manage',
        'exchange_rates.view',
        'exchange_rates.manage',
        'bookable_items.view',
        'bookable_items.manage',
        'bookable_items.accounting',
    ];

    /**
     * Read-only Dashboard/P&L/Balance Sheet/Trial Balance — for now, the
     * read-only slice of what exists (Trial Balance, General Ledger, view
     * access to the transaction modules).
     *
     * @var array<int, string>
     */
    private const VIEWER_PERMISSIONS = [
        'accounts.view',
        'journals.view',
        'clients.view',
        'vendors.view',
        'invoices.view',
        'expenses.view',
        'cost_centers.view',
        'purchase_orders.view',
        'bills.view',
        'fixed_assets.view',
        'employees.view',
        'payroll.view',
        'bank_accounts.view',
        'exchange_rates.view',
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        // Platform Admin = cross-tenant access (see TenantContext) — every
        // module permission plus the platform-only ones. Distinct from the
        // tenant-scoped Super Admin below, which is still confined to its
        // own tenant.
        $platformAdmin = Role::firstOrCreate(['name' => 'Platform Admin', 'guard_name' => 'web']);
        $platformAdmin->syncPermissions(self::PERMISSIONS);

        // Portal Manager = same cross-tenant permissions as Platform Admin
        // (including platform.access/tenants.manage), but the one carve-out
        // doesn't fit the permission system: it must never be able to grant
        // the Platform Admin role itself. That's enforced in
        // UpdateUserRequest/UserController, not here.
        $portalManager = Role::firstOrCreate(['name' => 'Portal Manager', 'guard_name' => 'web']);
        $portalManager->syncPermissions(self::PERMISSIONS);

        $superAdmin = Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        // treasury.manage (accepting, funding, moving the treasurer's money) is
        // held only by the Treasurer and the platform roles, so a tenant's own
        // admins can ask the treasury for money but never decide it.
        $superAdmin->syncPermissions(array_diff(self::PERMISSIONS, ['platform.access', 'tenants.manage', 'treasury.manage']));

        // Admin = all modules except Users — user management (status,
        // role visibility) is reserved for Super Admin.
        $admin = Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        $admin->syncPermissions(array_diff(self::PERMISSIONS, ['users.view', 'users.manage', 'platform.access', 'tenants.manage', 'treasury.manage']));

        $accountant = Role::firstOrCreate(['name' => 'Accountant', 'guard_name' => 'web']);
        $accountant->syncPermissions(self::ACCOUNTANT_PERMISSIONS);

        $viewer = Role::firstOrCreate(['name' => 'Viewer', 'guard_name' => 'web']);
        $viewer->syncPermissions(self::VIEWER_PERMISSIONS);

        // Booking Agent = can browse the calendar and book bookable items,
        // and see what's bookable (read-only), but not define it or
        // oversee other users' bookings.
        $bookingAgent = Role::firstOrCreate(['name' => 'Booking Agent', 'guard_name' => 'web']);
        $bookingAgent->syncPermissions(['bookings.view', 'bookings.create', 'bookable_items.view']);

        // Booking Admin = a Booking Agent who also defines what can be booked:
        // creates, edits and deletes bookable items and booking types. Still no
        // oversight of other users' bookings (deposits, marking paid) — that is
        // bookings.manage — and no access to accounting.
        $bookingAdmin = Role::firstOrCreate(['name' => 'Booking Admin', 'guard_name' => 'web']);
        $bookingAdmin->syncPermissions(['bookings.view', 'bookings.create', 'bookable_items.view', 'bookable_items.manage']);

        // Donations Agent = can see donations and donors and record new
        // ones (and add a donor while doing so), but not cancel a donation
        // or edit a donor. The module itself only appears for tenants it
        // has been switched on for.
        $donationsAgent = Role::firstOrCreate(['name' => 'Donations Agent', 'guard_name' => 'web']);
        $donationsAgent->syncPermissions(['donations.view', 'donations.create']);

        // Donations Admin = a Donations Agent who can also cancel donations
        // and edit donors. No access to accounting or the GL mapping.
        $donationsAdmin = Role::firstOrCreate(['name' => 'Donations Admin', 'guard_name' => 'web']);
        $donationsAdmin->syncPermissions(['donations.view', 'donations.create', 'donations.manage']);

        // Treasurer (أمين الصندوق) = runs the treasury tenant: accepts deposits
        // and withdrawals, funds tenants, moves money between safe and banks.
        // Tenant-side requests come from the tenant's own admins
        // (treasury.request, part of every Admin-level role).
        $treasurer = Role::firstOrCreate(['name' => 'Treasurer', 'guard_name' => 'web']);
        $treasurer->syncPermissions(['treasury.view', 'treasury.manage', 'accounts.view', 'journals.view', 'bank_accounts.view']);
    }
}
