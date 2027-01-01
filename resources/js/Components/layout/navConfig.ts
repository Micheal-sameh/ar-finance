import { SHOW_VAT } from '@/utils/tax';
import { ArrowLeftRight, Vault, Gauge, HeartHandshake, Target, HandCoins, Boxes, BookOpen, BookText, Building2, Calendar, CircleDollarSign, ClipboardList, FileText, Globe, LandmarkIcon, ListTree, LayoutDashboard, Lock, PiggyBank, Receipt, ReceiptText, Percent, RefreshCw, Scale, ShieldCheck, Tags, TrendingUp, Truck, Undo2, Users, Users2, Waves, Workflow, Repeat, FileMinus, FileQuestion } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';

export interface NavConfigItem {
    label: string;
    routeName: string;
    icon: LucideIcon;
    /** Permission required to see this link, matching what its controller authorizes — omit only for links every authenticated user may see. */
    permission?: string;
}

export interface NavConfigGroup {
    label: string;
    items: NavConfigItem[];
    /** Only shown to a Platform Admin (see HandleInertiaRequests' `platform` share). */
    platformOnly?: boolean;
    /** Only shown while this optional module is switched on for the tenant (see TenantModule). */
    module?: string;
}

/**
 * Sidebar is entirely data-driven from this config — add a module's nav
 * entry here rather than hardcoding JSX in the Sidebar component. Groups
 * with no items yet (Tools, Settings) land as later phases build out
 * their routes.
 */
export const navConfig: NavConfigGroup[] = [
    {
        label: 'Overview',
        items: [{ label: 'Dashboard', routeName: 'dashboard', icon: LayoutDashboard, permission: 'accounts.view' }],
    },
    {
        label: 'Transactions',
        items: [
            { label: 'Quotations', routeName: 'quotations.index', icon: FileQuestion, permission: 'invoices.view' },
            { label: 'Invoices', routeName: 'invoices.index', icon: FileText, permission: 'invoices.view' },
            { label: 'Credit Notes', routeName: 'credit-notes.index', icon: FileMinus, permission: 'invoices.view' },
            { label: 'Received Payments', routeName: 'received-payments.index', icon: HandCoins, permission: 'invoices.view' },
            { label: 'Expenses', routeName: 'expenses.index', icon: Receipt, permission: 'expenses.view' },
            { label: 'Purchase Orders', routeName: 'purchase-orders.index', icon: ClipboardList, permission: 'purchase_orders.view' },
            { label: 'Bills', routeName: 'bills.index', icon: ReceiptText, permission: 'bills.view' },
            { label: 'Clients', routeName: 'clients.index', icon: Users, permission: 'clients.view' },
            { label: 'Vendors', routeName: 'vendors.index', icon: Truck, permission: 'vendors.view' },
        ],
    },
    {
        label: 'Booking',
        items: [
            { label: 'Calendar', routeName: 'bookings.index', icon: Calendar, permission: 'bookings.view' },
            { label: 'Bookable Items', routeName: 'bookable-items.index', icon: ClipboardList, permission: 'bookable_items.view' },
            { label: 'Booking Types', routeName: 'booking-types.index', icon: Tags, permission: 'bookable_items.view' },
        ],
    },
    {
        label: 'Donations',
        module: 'donations',
        items: [
            { label: 'Donations', routeName: 'donations.index', icon: HeartHandshake, permission: 'donations.view' },
            { label: 'Donors', routeName: 'donors.index', icon: Users, permission: 'donations.view' },
            { label: 'Cancel requests', routeName: 'donations.cancel-requests', icon: Undo2, permission: 'tenants.manage' },
        ],
    },
    {
        label: 'Treasury',
        module: 'treasury',
        items: [{ label: 'Treasury', routeName: 'treasury.index', icon: Vault, permission: 'treasury.view' }],
    },
    {
        label: 'Payroll',
        items: [
            { label: 'Employees', routeName: 'employees.index', icon: Users2, permission: 'employees.view' },
            { label: 'Payroll Runs', routeName: 'payroll-runs.index', icon: LandmarkIcon, permission: 'payroll.view' },
        ],
    },
    {
        label: 'Accounting',
        items: [
            { label: 'Chart of Accounts', routeName: 'accounts.index', icon: ListTree, permission: 'accounts.view' },
            { label: 'GL Mapping', routeName: 'gl-mapping.index', icon: Workflow, permission: 'accounts.view' },
            { label: 'Journal Entries', routeName: 'journals.index', icon: BookOpen, permission: 'journals.view' },
            { label: 'Recurring Entries', routeName: 'recurring-journals.index', icon: Repeat, permission: 'journals.view' },
            { label: 'P&C Centers', routeName: 'cost-centers.index', icon: PiggyBank, permission: 'cost_centers.view' },
            { label: 'Budgets', routeName: 'budgets.index', icon: Target, permission: 'accounts.view' },
            { label: 'Fixed Assets', routeName: 'fixed-assets.index', icon: Boxes, permission: 'fixed_assets.view' },
            { label: 'Currency Revaluation', routeName: 'revaluation.index', icon: RefreshCw, permission: 'invoices.view' },
            { label: 'Close Period', routeName: 'period-lock.show', icon: Lock, permission: 'periods.lock' },
        ],
    },
    {
        label: 'Reports',
        items: [
            { label: 'Profit & Loss', routeName: 'reports.profit-and-loss', icon: TrendingUp, permission: 'accounts.view' },
            { label: 'Budget vs Actual', routeName: 'reports.budget-vs-actual', icon: Gauge, permission: 'accounts.view' },
            { label: 'Balance Sheet', routeName: 'reports.balance-sheet', icon: LandmarkIcon, permission: 'accounts.view' },
            { label: 'Cash Flow', routeName: 'reports.cash-flow', icon: Waves, permission: 'accounts.view' },
            { label: 'Trial Balance', routeName: 'reports.trial-balance', icon: Scale, permission: 'accounts.view' },
            { label: 'General Ledger', routeName: 'reports.general-ledger', icon: BookText, permission: 'accounts.view' },
            ...(SHOW_VAT ? [{ label: 'VAT Return', routeName: 'reports.vat-return', icon: Percent, permission: 'accounts.view' }] : []),
            { label: 'AR/AP Aging', routeName: 'reports.aging', icon: CircleDollarSign, permission: 'accounts.view' },
        ],
    },
    {
        label: 'Tools',
        items: [
            { label: 'Bank Accounts', routeName: 'bank-accounts.index', icon: Building2, permission: 'bank_accounts.view' },
            { label: 'Exchange Rates', routeName: 'exchange-rates.index', icon: ArrowLeftRight, permission: 'exchange_rates.view' },
        ],
    },
    {
        label: 'Settings',
        items: [
            { label: 'Users', routeName: 'users.index', icon: ShieldCheck, permission: 'users.view' },
            { label: 'Receipt Books', routeName: 'receipt-books.index', icon: BookOpen, permission: 'users.view' },
        ],
    },
    {
        label: 'Platform',
        platformOnly: true,
        items: [
            { label: 'Dashboard', routeName: 'platform.dashboard', icon: Globe },
            { label: 'Services', routeName: 'platform.tenants.index', icon: Building2 },
            { label: 'Receipt Books', routeName: 'platform.receipt-books.index', icon: BookOpen },
            { label: 'Treasury', routeName: 'treasury.index', icon: Vault },
        ],
    },
    {
        // Every tenant's own data, combined — see
        // TenantContext::isViewingAllTenants(). Edit/delete act on the row's
        // own service; creating asks which service it is for.
        label: 'All Services',
        platformOnly: true,
        items: [
            { label: 'Chart of Accounts', routeName: 'accounts.index', icon: ListTree },
            { label: 'Journal Entries', routeName: 'journals.index', icon: BookOpen },
            { label: 'General Ledger', routeName: 'reports.general-ledger', icon: BookText },
            { label: 'P&C Centers', routeName: 'cost-centers.index', icon: PiggyBank },
            { label: 'Fixed Assets', routeName: 'fixed-assets.index', icon: Boxes },
            { label: 'Quotations', routeName: 'quotations.index', icon: FileQuestion },
            { label: 'Invoices', routeName: 'invoices.index', icon: FileText },
            { label: 'Credit Notes', routeName: 'credit-notes.index', icon: FileMinus },
            { label: 'Received Payments', routeName: 'received-payments.index', icon: HandCoins },
            { label: 'Expenses', routeName: 'expenses.index', icon: Receipt },
            { label: 'Bills', routeName: 'bills.index', icon: ReceiptText },
            { label: 'Purchase Orders', routeName: 'purchase-orders.index', icon: ClipboardList },
            { label: 'Clients', routeName: 'clients.index', icon: Users },
            { label: 'Vendors', routeName: 'vendors.index', icon: Truck },
            { label: 'Employees', routeName: 'employees.index', icon: Users2 },
            { label: 'Payroll Runs', routeName: 'payroll-runs.index', icon: LandmarkIcon },
            { label: 'Bank Accounts', routeName: 'bank-accounts.index', icon: Building2 },
            { label: 'Exchange Rates', routeName: 'exchange-rates.index', icon: ArrowLeftRight },
            { label: 'Users', routeName: 'users.index', icon: ShieldCheck },
            { label: 'Bookable Items', routeName: 'bookable-items.index', icon: ClipboardList },
            { label: 'Booking Types', routeName: 'booking-types.index', icon: Tags },
            { label: 'Calendar', routeName: 'bookings.index', icon: Calendar },
        ],
    },
    {
        label: 'Reports',
        platformOnly: true,
        items: [
            { label: 'Profit & Loss', routeName: 'platform.reports.profit-and-loss', icon: TrendingUp },
            { label: 'Balance Sheet', routeName: 'platform.reports.balance-sheet', icon: LandmarkIcon },
            { label: 'Cash Flow', routeName: 'platform.reports.cash-flow', icon: Waves },
            { label: 'Trial Balance', routeName: 'platform.reports.trial-balance', icon: Scale },
            ...(SHOW_VAT ? [{ label: 'VAT Return', routeName: 'platform.reports.vat-return', icon: Percent }] : []),
            { label: 'AR/AP Aging', routeName: 'platform.reports.aging', icon: CircleDollarSign },
        ],
    },
];

/**
 * The nav groups a user may see: platform groups only while a Platform
 * Admin views all tenants, and only items whose permission the user holds
 * (the server would 403 on the rest, so they're hidden rather than left to
 * click through into a dead end).
 */
export function visibleNavGroups(permissions: string[], isPlatformAdminViewingAllTenants: boolean, enabledModules: string[] = []): NavConfigGroup[] {
    const held = new Set(permissions);

    return navConfig
        .filter((group) => Boolean(group.platformOnly) === isPlatformAdminViewingAllTenants)
        .filter((group) => !group.module || enabledModules.includes(group.module))
        .map((group) => ({
            ...group,
            items: group.items.filter((item) => !item.permission || held.has(item.permission)),
        }))
        .filter((group) => group.items.length > 0);
}
