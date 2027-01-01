export type AccountType = 'asset' | 'liability' | 'equity' | 'revenue' | 'expense';
export type NormalBalance = 'debit' | 'credit';
export type JournalSourceType = 'invoice' | 'expense' | 'payroll' | 'manual' | 'depreciation' | 'revaluation' | 'received_payment' | 'booking' | 'donation' | 'reversal' | 'recurring' | 'credit_note';

export interface ReceiptBookFilters {
    search?: string | null;
    status?: string | null;
    service?: number | string | null;
}

export interface ReceiptBook {
    id: number;
    tenant_id: number;
    book_number: number;
    serial_from: number;
    serial_to: number;
    tenant?: { id: number; name: string };
    /** Total serials in the book, and how many are used / unused. */
    total?: number;
    used?: number;
    unused?: number;
}

export interface Tenant {
    id: number;
    name: string;
    slug: string;
    base_currency: string;
    is_active: boolean;
    is_treasury?: boolean;
    modules?: string[] | null;
}

export interface Account {
    id: number;
    code: string;
    name: string;
    type: AccountType;
    normal_balance: NormalBalance;
    currency: string;
    parent_id: number | null;
    is_active: boolean;
    is_deletable: boolean;
    parent?: Account | null;
    /** Cumulative balance in the account's own normal-balance direction — only present on the Chart of Accounts list. */
    balance?: number;
    /** Owning tenant's name — only present when a Platform Admin is viewing the combined "All tenants" list. */
    tenant_name?: string | null;
}

export type GlMappingRole =
    | 'receivable'
    | 'revenue'
    | 'tax_payable'
    | 'payable'
    | 'purchase_expense'
    | 'tax_receivable'
    | 'payroll_expense'
    | 'payroll_payable'
    | 'payroll_deductions'
    | 'fixed_asset'
    | 'depreciation'
    | 'accumulated_depreciation'
    | 'fx_gain_loss'
    | 'booking_revenue'
    | 'booking_cash_payment'
    | 'booking_bank_payment'
    | 'booking_pos_payment';

/** Account ids from the tenant's GL mapping, by role; null where none is set. */
export type GlDefaults = Record<GlMappingRole, number | null>;

export interface GlMappingRow {
    role: GlMappingRole;
    label: string;
    description: string;
    group: string;
    account_id: number | null;
    allowed_types: AccountType[];
}

/** Lightweight shape returned by /accounts/options for pickers. */
export interface AccountOption {
    id: number;
    code: string;
    name: string;
    type: AccountType;
    normal_balance: NormalBalance;
    parent_id: number | null;
    currency: string;
}

export interface JournalLine {
    id: number;
    journal_entry_id: number;
    account_id: number;
    account?: Account;
    debit: string;
    credit: string;
    /** Set only for a line on a foreign-currency account; debit and credit are then the converted values. */
    currency: string | null;
    exchange_rate: string | null;
    foreign_amount: string | null;
    cost_center_id: number | null;
    description: string | null;
}

export interface JournalEntry {
    id: number;
    date: string;
    description: string;
    reference: string | null;
    receipt_number: string | null;
    source_type: JournalSourceType;
    source_id: number | null;
    created_by: number;
    posted_at: string | null;
    lines: JournalLine[];
    /** Owning tenant's name — only present when a Platform Admin is viewing the combined "All tenants" list. */
    tenant_name?: string | null;
}

export interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    links: { url: string | null; label: string; active: boolean }[];
}

export interface TrialBalanceRow {
    account_id: number;
    code: string;
    name: string;
    type: AccountType;
    opening_debit: number;
    opening_credit: number;
    debit: number;
    credit: number;
    closing_debit: number;
    closing_credit: number;
}

export interface TrialBalanceReport {
    rows: TrialBalanceRow[];
    total_opening_debit: number;
    total_opening_credit: number;
    total_debit: number;
    total_credit: number;
    total_closing_debit: number;
    total_closing_credit: number;
    is_balanced: boolean;
}

export interface GeneralLedgerLine {
    date: string;
    description: string;
    reference: string | null;
    cost_center: string | null;
    debit: number;
    credit: number;
    balance: number;
}

export interface GeneralLedgerReport {
    lines: GeneralLedgerLine[];
    ending_balance: number;
}

export type InvoiceStatus = 'draft' | 'sent' | 'paid' | 'overdue' | 'void' | 'credited';
export type ExpenseStatus = 'pending' | 'approved' | 'paid';

export interface Client {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    tax_number: string | null;
    address: string | null;
    currency: string;
    tenant_name?: string | null;
}

export interface Vendor {
    id: number;
    name: string;
    email: string | null;
    tax_number: string | null;
    payment_terms: string | null;
    tenant_name?: string | null;
}

export interface InvoiceLine {
    id: number;
    description: string;
    quantity: string;
    unit_price: string;
    tax_rate: string;
    account_id: number;
    account?: Account;
}

export interface Invoice {
    id: number;
    client_id: number;
    client?: Client;
    invoice_number: string;
    issue_date: string;
    due_date: string;
    status: InvoiceStatus;
    currency: string;
    exchange_rate: string;
    receivable_account_id: number;
    receivable_account?: Account;
    tax_payable_account_id: number | null;
    tax_payable_account?: Account | null;
    paid_at: string | null;
    lines: InvoiceLine[];
    credit_notes?: CreditNote[];
    tenant_id?: number;
    tenant_name?: string | null;
}

export interface Expense {
    id: number;
    description: string;
    account_id: number;
    account?: Account;
    amount: string;
    date: string;
    vendor_id: number | null;
    vendor?: Vendor | null;
    cost_center_id: number | null;
    payable_account_id: number;
    payable_account?: Account;
    receipt_path: string | null;
    status: ExpenseStatus;
    paid_at: string | null;
    tenant_name?: string | null;
}

export interface ProfitLossRow {
    account_id: number;
    code: string;
    name: string;
    current: number;
    prior: number;
    /** Only when the report is run with the budget comparison on. */
    budget?: number;
    variance?: number;
}

export interface ProfitAndLossReport {
    from: string;
    to: string;
    compare_from: string | null;
    compare_to: string | null;
    revenue: ProfitLossRow[];
    expenses: ProfitLossRow[];
    total_revenue: { current: number; prior: number; budget?: number; variance?: number };
    total_expenses: { current: number; prior: number; budget?: number; variance?: number };
    net_profit: { current: number; prior: number; budget?: number; variance?: number };
    has_budget?: boolean;
}

export type ProfitAndLossGroupBy = 'month' | 'quarter' | 'cost_center';

export interface ProfitLossGroupedColumn {
    key: string;
    label: string;
    from: string | null;
    to: string | null;
    cost_center_id: number | string | null;
}

export interface ProfitLossGroupedRow {
    account_id: number;
    code: string;
    name: string;
    amounts: Record<string, number>;
    total: number;
}

export interface ProfitLossGroupedTotals {
    amounts: Record<string, number>;
    total: number;
}

export interface ProfitAndLossGroupedReport {
    from: string;
    to: string;
    group_by: ProfitAndLossGroupBy;
    columns: ProfitLossGroupedColumn[];
    revenue: ProfitLossGroupedRow[];
    expenses: ProfitLossGroupedRow[];
    total_revenue: ProfitLossGroupedTotals;
    total_expenses: ProfitLossGroupedTotals;
    net_profit: ProfitLossGroupedTotals;
}

export interface BalanceSheetRow {
    account_id: number;
    code: string;
    name: string;
    balance: number;
}

export interface BalanceSheetReport {
    as_of: string;
    assets: BalanceSheetRow[];
    liabilities: BalanceSheetRow[];
    equity: BalanceSheetRow[];
    total_assets: number;
    total_liabilities: number;
    total_equity: number;
    is_balanced: boolean;
}

export type BalanceSheetGroupBy = 'month' | 'quarter';

export interface BalanceSheetGroupedReport {
    from: string;
    to: string;
    group_by: BalanceSheetGroupBy;
    columns: ProfitLossGroupedColumn[];
    assets: ProfitLossGroupedRow[];
    liabilities: ProfitLossGroupedRow[];
    equity: ProfitLossGroupedRow[];
    total_assets: ProfitLossGroupedTotals;
    total_liabilities: ProfitLossGroupedTotals;
    total_equity: ProfitLossGroupedTotals;
    liabilities_plus_equity: ProfitLossGroupedTotals;
    is_balanced: boolean;
}

export interface CashFlowRow {
    account_id: number;
    code: string;
    name: string;
    amount: number;
}

export interface CashFlowReport {
    from: string;
    to: string;
    operating: {
        net_income: number;
        adjustments: CashFlowRow[];
        working_capital: CashFlowRow[];
        total: number;
    };
    investing: { rows: CashFlowRow[]; total: number };
    financing: { rows: CashFlowRow[]; total: number };
    beginning_cash: number;
    ending_cash: number;
    net_change_in_cash: number;
    is_reconciled: boolean;
}

export type CostCenterType = 'cost' | 'profit';

export interface CostCenter {
    id: number;
    name: string;
    type: CostCenterType;
    budget: string | null;
    parent_id: number | null;
    is_active: boolean;
    parent?: CostCenter | null;
    /** Owning tenant's name — only present when a Platform Admin is viewing the combined "All tenants" list. */
    tenant_name?: string | null;
}

/** Lightweight shape returned by /cost-centers/options for pickers. */
export interface CostCenterOption {
    id: number;
    name: string;
    type: CostCenterType;
}

export interface CostCenterSummaryRow {
    cost_center_id: number;
    name: string;
    type: CostCenterType;
    budget: number | null;
    spent: number;
    revenue: number;
    net: number;
    utilization_percent: number | null;
}

export type PurchaseOrderStatus = 'draft' | 'sent' | 'closed' | 'cancelled';
export type BillStatus = 'draft' | 'approved' | 'partially_paid' | 'paid';

export interface PurchaseOrderLine {
    id: number;
    description: string;
    quantity: string;
    unit_price: string;
    account_id: number;
    account?: Account;
}

export interface PurchaseOrder {
    id: number;
    vendor_id: number;
    vendor?: Vendor;
    po_number: string;
    order_date: string;
    expected_date: string | null;
    status: PurchaseOrderStatus;
    lines: PurchaseOrderLine[];
    tenant_name?: string | null;
}

export interface BillLine {
    id: number;
    description: string;
    quantity: string;
    unit_price: string;
    tax_rate: string;
    account_id: number;
    account?: Account;
}

export interface BillPayment {
    id: number;
    bill_id: number;
    payment_account_id: number;
    payment_account?: Account;
    amount: string;
    paid_on: string;
    reference: string | null;
}

export interface Bill {
    id: number;
    vendor_id: number;
    vendor?: Vendor;
    purchase_order_id: number | null;
    purchase_order?: PurchaseOrder | null;
    bill_number: string;
    bill_date: string;
    due_date: string;
    status: BillStatus;
    payable_account_id: number;
    payable_account?: Account;
    tax_receivable_account_id: number | null;
    tax_receivable_account?: Account | null;
    cost_center_id: number | null;
    paid_at: string | null;
    lines: BillLine[];
    payments?: BillPayment[];
    tenant_id?: number;
    tenant_name?: string | null;
}

export type DepreciationMethod = 'straight_line';

export interface FixedAsset {
    id: number;
    name: string;
    purchase_date: string;
    cost: string;
    salvage_value: string;
    useful_life_years: number;
    depreciation_method: DepreciationMethod;
    asset_account_id: number;
    asset_account?: Account;
    depreciation_account_id: number;
    depreciation_account?: Account;
    accumulated_depreciation_account_id: number;
    accumulated_depreciation_account?: Account;
    accumulated_depreciation: string;
    tenant_name?: string | null;
}

export interface DepreciationScheduleRow {
    month: string;
    amount: number;
    cumulative: number;
    book_value: number;
    posted: boolean;
}

export interface Employee {
    id: number;
    name: string;
    email: string | null;
    job_title: string | null;
    salary: string;
    hire_date: string;
    is_active: boolean;
    tenant_name?: string | null;
}

export type UserStatus = 'active' | 'suspended';

export interface AppUser {
    id: number;
    name: string;
    email: string | null;
    phone?: string | null;
    membership_code: string | null;
    status: UserStatus;
    roles: string[];
    tenant_name?: string | null;
    tenant_ids?: number[] | null;
}

export type PayrollRunStatus = 'draft' | 'approved' | 'paid';

export interface Payslip {
    id: number;
    employee_id: number;
    employee?: Employee;
    gross_pay: string;
    deductions: string;
    net_pay: string;
}

export interface PayrollRun {
    id: number;
    tenant_name?: string | null;
    period_start: string;
    period_end: string;
    pay_date: string;
    status: PayrollRunStatus;
    expense_account_id: number;
    expense_account?: Account;
    payable_account_id: number;
    payable_account?: Account;
    deductions_payable_account_id: number | null;
    deductions_payable_account?: Account | null;
    paid_at: string | null;
    payslips: Payslip[];
}

export interface BankAccount {
    id: number;
    name: string;
    account_id: number;
    account?: Account;
    bank_name: string | null;
    account_number: string | null;
    currency: string;
    tenant_name?: string | null;
}

export interface BankTransactionMatchedLine {
    id: number;
    debit: string;
    credit: string;
    description: string | null;
    journal_entry?: { id: number; date: string; description: string };
}

export interface BankTransaction {
    id: number;
    bank_account_id: number;
    date: string;
    description: string;
    amount: string;
    matched_journal_line_id: number | null;
    bank_reconciliation_id: number | null;
    matched_journal_line?: BankTransactionMatchedLine | null;
}

export interface UnmatchedJournalLine {
    id: number;
    debit: string;
    credit: string;
    description: string | null;
    journal_entry?: { id: number; date: string; description: string };
}

export interface BankReconciliation {
    id: number;
    bank_account_id: number;
    statement_date: string;
    opening_balance: string;
    statement_ending_balance: string;
    completed_by: { id: number; name: string } | null;
    created_at: string;
}

export interface BankReconciliationReportItem {
    id: number;
    date: string;
    description: string;
    reference: string | null;
    amount: number;
}

export interface BankReconciliationReport {
    statement_date: string;
    statement_ending_balance: number;
    outstanding_deposits: BankReconciliationReportItem[];
    outstanding_withdrawals: BankReconciliationReportItem[];
    outstanding_net: number;
    adjusted_bank_balance: number;
    ledger_balance: number;
    difference: number;
}

export interface BankMatchSuggestion {
    bank_transaction_id: number;
    journal_line_id: number;
    score: number;
    confident: boolean;
}

export interface ReceivedPayment {
    id: number;
    client_id: number | null;
    client?: Pick<Client, 'id' | 'name'> | null;
    description: string;
    amount: string;
    received_on: string;
    deposit_account_id: number;
    deposit_account?: Pick<Account, 'id' | 'name'>;
    credit_account_id: number;
    credit_account?: Pick<Account, 'id' | 'name'>;
    reference: string | null;
    tenant_name?: string | null;
}

export type BudgetHealth = 'good' | 'warn' | 'bad' | 'none';

export interface BudgetComparisonRow {
    account_id: number;
    code: string;
    name: string;
    budget: number;
    actual: number;
    variance: number;
    percent_used: number | null;
    health: BudgetHealth;
}

export interface BudgetComparisonTotals {
    budget: number;
    actual: number;
    variance: number;
    percent_used: number | null;
    health: BudgetHealth;
}

export interface BudgetVsActualReport {
    from: string;
    to: string;
    has_budget: boolean;
    revenue: BudgetComparisonRow[];
    expenses: BudgetComparisonRow[];
    total_revenue: BudgetComparisonTotals;
    total_expenses: BudgetComparisonTotals;
    net_profit: BudgetComparisonTotals;
}

export interface BudgetOverviewRow {
    year: number;
    lines: number;
    revenue: number;
    expenses: number;
    net_profit: number;
    updated_at: string;
}

export interface BudgetEditorLine {
    account_id: number;
    cost_center_id: number | null;
    /** Month number (1-12) => amount. */
    months: Record<number, number>;
}

export interface BudgetEditorData {
    year: number;
    exists: boolean;
    lines: BudgetEditorLine[];
    previous_budget: BudgetEditorLine[];
    /** Account id => month number => actual amount last year. */
    previous_actuals: Record<number, Record<number, number>>;
}

export interface CostCenterOption {
    id: number;
    name: string;
}

export interface BudgetSummary {
    has_budget: boolean;
    revenue: { budget: number; actual: number };
    expenses: { budget: number; actual: number };
}

export interface ReceiptBookSerialRow {
    serial: number;
    used: boolean;
    entries: { id: number; date: string; description: string; reference: string | null; amount: number; posted_by: string | null }[];
}

export interface ReceiptBookDetails {
    book: { id: number; tenant_id: number; tenant_name: string; book_number: number; serial_from: number; serial_to: number };
    summary: {
        total: number;
        used: number;
        unused: number;
        percent_used: number;
        next_unused: number | null;
        last_used_date: string | null;
        /** Serials written on more than one journal entry. */
        reused: number;
    };
    rows: ReceiptBookSerialRow[];
    /** How many serials match the filters (all pages). */
    matching: number;
    page: number;
    last_page: number;
    filters: { status: 'used' | 'unused' | null; search: string | null; from: string | null; to: string | null };
}

export interface PeriodLockChange {
    id: number;
    changed_at: string;
    user: string | null;
    from: string | null;
    to: string | null;
}

export interface AttachmentFile {
    id: number;
    name: string;
    size: number;
    opens_in_browser: boolean;
    uploaded_by: string | null;
    created_at: string | null;
}

export interface AttachmentPanel {
    canManage: boolean;
    files: AttachmentFile[];
}

export interface CreditNoteLine {
    id: number;
    description: string;
    amount: string;
    tax_rate: string;
    tax_amount: string;
    account?: Account;
}

export interface CreditNote {
    id: number;
    invoice_id: number;
    invoice?: { id: number; invoice_number: string };
    client?: Client;
    credit_note_number: string;
    issue_date: string;
    reason: string | null;
    currency: string;
    total: string;
    lines?: CreditNoteLine[];
    tenant_id?: number;
    tenant_name?: string | null;
}

export type QuotationStatus = 'draft' | 'sent' | 'accepted' | 'declined' | 'converted';

export interface Quotation {
    id: number;
    client_id: number;
    client?: Client;
    quotation_number: string;
    issue_date: string;
    valid_until: string | null;
    status: QuotationStatus;
    currency: string;
    notes: string | null;
    converted_invoice?: { id: number; invoice_number: string } | null;
    lines: InvoiceLine[];
    total?: number;
    tenant_id?: number;
    tenant_name?: string | null;
}
