<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\BankAccountController;
use App\Http\Controllers\BankReconciliationController;
use App\Http\Controllers\BankTransactionController;
use App\Http\Controllers\BillController;
use App\Http\Controllers\BudgetController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\CostCenterController;
use App\Http\Controllers\CreditNoteController;
use App\Http\Controllers\CurrencyRevaluationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DevComponentsController;
use App\Http\Controllers\DevSwitchUserController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\ExchangeRateController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\FixedAssetController;
use App\Http\Controllers\GlMappingController;
use App\Http\Controllers\HoneypotDecoyController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\JournalEntryController;
use App\Http\Controllers\JournalImportController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\LogoutController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PayrollRunController;
use App\Http\Controllers\PeriodLockController;
use App\Http\Controllers\Platform\DashboardController as PlatformDashboardController;
use App\Http\Controllers\Platform\ReceiptBookController;
use App\Http\Controllers\Platform\ReportController as PlatformReportController;
use App\Http\Controllers\Platform\SwitchTenantController;
use App\Http\Controllers\Platform\TenantController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\QuotationController;
use App\Http\Controllers\ReceiptBookController as TenantReceiptBookController;
use App\Http\Controllers\ReceivedPaymentController;
use App\Http\Controllers\RecurringJournalController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\TenantSwitchController;
use App\Http\Controllers\TwoFactorChallengeController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VendorController;
use App\Http\Middleware\RejectHoneypotBots;
use App\Services\HoneypotService;
use Illuminate\Support\Facades\Route;

// Email-or-phone + password sign-in. A correct password is never enough on
// its own: LoginController::store parks the user in the session and the
// two-factor routes below finish (or first enrol) the MFA step.
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware(['throttle:10,1', RejectHoneypotBots::class])->name('login.store');

    Route::get('/forgot-password', [PasswordResetController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'store'])->middleware(['throttle:5,1', RejectHoneypotBots::class])->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware(['throttle:5,1', RejectHoneypotBots::class])->name('password.update');

    Route::get('/two-factor', [TwoFactorChallengeController::class, 'show'])->name('two-factor.show');
    Route::post('/two-factor', [TwoFactorChallengeController::class, 'store'])->middleware('throttle:10,1')->name('two-factor.store');
});

// Honeypot: paths only scanners request. Hits are logged to the `security`
// channel and the IP is blocked from the guest forms for an hour.
foreach (app(HoneypotService::class)->decoyPaths() as $decoyPath) {
    Route::any($decoyPath, HoneypotDecoyController::class);
}

if (app()->environment('local')) {
    // Not behind auth: a static preview of the ui/ primitive library.
    // Local only so it never ships to production.
    Route::get('/dev/components', DevComponentsController::class)->name('dev.components');

    // Quick "log in as" user switcher in the navbar (see DevUserSwitcher.tsx
    // and HandleInertiaRequests' `devUsers` share). Gated to local by
    // DevSwitchUserRequest::authorize() too — route is only registered
    // here for defense in depth.
    Route::post('/dev-switch-user/{user}', DevSwitchUserController::class)
        ->middleware(['auth', 'throttle:10,1'])
        ->name('dev-switch-user');
}

// Not behind `tenant`: a Platform Admin with no active tenant must still be
// able to log out rather than being bounced to /platform.
Route::get('two-factor/recovery-codes', [TwoFactorChallengeController::class, 'recoveryCodes'])->middleware('auth')->name('two-factor.recovery-codes');
Route::post('logout', LogoutController::class)->middleware(['auth', 'throttle:240,1'])->name('logout');

// Platform Admin area: cross-tenant dashboard/reports and tenant
// management. Deliberately outside the `tenant` middleware below — a
// Platform Admin reaches these precisely when they have no active tenant.
Route::middleware(['auth', 'active', 'permission:platform.access', 'throttle:240,1', 'idempotent'])->prefix('platform')->name('platform.')->group(function () {
    Route::get('/', PlatformDashboardController::class)->name('dashboard');

    Route::post('tenants/{tenant}/switch', [SwitchTenantController::class, 'switch'])->name('switch-tenant');
    Route::post('stop-impersonating', [SwitchTenantController::class, 'stop'])->name('stop-impersonating');

    Route::put('tenants/{tenant}/modules', [TenantController::class, 'updateModules'])->name('tenants.modules');
    Route::resource('tenants', TenantController::class)->only(['index', 'store', 'update']);

    Route::get('receipt-books', [ReceiptBookController::class, 'index'])->name('receipt-books.index');
    Route::get('receipt-books/{receiptBook}', [ReceiptBookController::class, 'show'])->whereNumber('receiptBook')->name('receipt-books.show');
    Route::post('tenants/{tenant}/receipt-books', [ReceiptBookController::class, 'store'])->name('tenants.receipt-books.store');
    Route::put('tenants/{tenant}/receipt-books/{receiptBook}', [ReceiptBookController::class, 'update'])->scopeBindings()->name('tenants.receipt-books.update');
    Route::delete('tenants/{tenant}/receipt-books/{receiptBook}', [ReceiptBookController::class, 'destroy'])->scopeBindings()->name('tenants.receipt-books.destroy');

    Route::post('users', [UserController::class, 'store'])->name('users.store');
    Route::put('users/{user}/tenant', [UserController::class, 'assignTenant'])->name('users.assign-tenant');
    Route::put('users/{user}/role', [UserController::class, 'assignRole'])->name('users.assign-role');
    Route::put('users/{user}/details', [UserController::class, 'updateDetails'])->name('users.update-details');

    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('trial-balance', [PlatformReportController::class, 'trialBalance'])->name('trial-balance');
        Route::get('profit-and-loss', [PlatformReportController::class, 'profitAndLoss'])->name('profit-and-loss');
        Route::get('balance-sheet', [PlatformReportController::class, 'balanceSheet'])->name('balance-sheet');
        Route::get('balance-sheet/combined', [PlatformReportController::class, 'combinedBalanceSheet'])->name('balance-sheet.combined');
        Route::get('balance-sheet/{tenant}', [PlatformReportController::class, 'serviceBalanceSheet'])->name('balance-sheet.show');
        Route::get('cash-flow', [PlatformReportController::class, 'cashFlow'])->name('cash-flow');
        Route::get('vat-return', [PlatformReportController::class, 'vatReturn'])->name('vat-return');
        Route::get('aging', [PlatformReportController::class, 'aging'])->name('aging');
    });
});

// Read-only "All tenants" list views for a Platform Admin browsing without
// an active tenant (see TenantContext::isViewingAllTenants() — each of
// these controllers' index() adds a tenant_name column in that mode). Not
// gated by `tenant`: an ordinary user always has a tenant_id, so this
// group behaves identically to the gated one below for them. Every other
// action (create/update/destroy/...) stays behind `tenant`, since those
// require impersonating a specific tenant.
Route::middleware(['auth', 'active', 'idempotent'])->group(function () {
    Route::post('tenants/{tenant}/switch', TenantSwitchController::class)->name('tenant.switch');
    Route::get('accounts', [AccountController::class, 'index'])->name('accounts.index');
    Route::get('accounts/options', [AccountController::class, 'options'])->name('accounts.options');
    Route::get('journals', [JournalEntryController::class, 'index'])->name('journals.index');
    Route::get('journals/import-template', [JournalImportController::class, 'template'])->name('journals.import-template');
    Route::get('cost-centers', [CostCenterController::class, 'index'])->name('cost-centers.index');
    Route::get('clients', [ClientController::class, 'index'])->name('clients.index');
    Route::get('vendors', [VendorController::class, 'index'])->name('vendors.index');
    Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::get('received-payments', [ReceivedPaymentController::class, 'index'])->name('received-payments.index');
    Route::get('credit-notes', [CreditNoteController::class, 'index'])->name('credit-notes.index');
    Route::get('quotations', [QuotationController::class, 'index'])->name('quotations.index');
    Route::get('expenses', [ExpenseController::class, 'index'])->name('expenses.index');
    Route::get('purchase-orders', [PurchaseOrderController::class, 'index'])->name('purchase-orders.index');
    Route::get('bills', [BillController::class, 'index'])->name('bills.index');
    Route::get('fixed-assets', [FixedAssetController::class, 'index'])->name('fixed-assets.index');
    Route::get('employees', [EmployeeController::class, 'index'])->name('employees.index');
    Route::get('payroll-runs', [PayrollRunController::class, 'index'])->name('payroll-runs.index');
    Route::get('bank-accounts', [BankAccountController::class, 'index'])->name('bank-accounts.index');
    Route::get('users', [UserController::class, 'index'])->name('users.index');
    Route::get('exchange-rates', [ExchangeRateController::class, 'index'])->name('exchange-rates.index');
    Route::get('reports/general-ledger', [ReportController::class, 'generalLedger'])->name('reports.general-ledger');
    Route::get('reports/general-ledger/export', [ReportController::class, 'generalLedgerExport'])->name('reports.general-ledger.export');
});

Route::middleware(['auth', 'active', 'tenant', 'throttle:240,1', 'idempotent'])->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');

    Route::get('profile', [ProfileController::class, 'show'])->name('profile.show');

    Route::get('users/export', [UserController::class, 'export'])->name('users.export');
    Route::resource('users', UserController::class)->only(['update']);
    Route::put('users/{user}/details', [UserController::class, 'updateDetails'])->name('users.update-details');

    Route::post('accounts/import', [AccountController::class, 'import'])->name('accounts.import');
    Route::get('accounts/import-template', [AccountController::class, 'importTemplate'])->name('accounts.import-template');
    Route::get('accounts/export', [AccountController::class, 'export'])->name('accounts.export');
    Route::resource('accounts', AccountController::class)->except(['create', 'edit', 'index']);

    Route::get('journals/exchange-rate', [JournalEntryController::class, 'exchangeRate'])->name('journals.exchange-rate');
    Route::get('journals/export', [JournalEntryController::class, 'export'])->name('journals.export');
    Route::post('journals/import', [JournalImportController::class, 'store'])->name('journals.import');
    Route::get('journals/import/{journalImport}', [JournalImportController::class, 'show'])->whereNumber('journalImport')->name('journals.import.show');
    Route::post('journals/import/{journalImport}/confirm', [JournalImportController::class, 'confirm'])->whereNumber('journalImport')->name('journals.import.confirm');
    Route::post('journals/{journal}/reverse', [JournalEntryController::class, 'reverse'])->name('journals.reverse');
    Route::resource('journals', JournalEntryController::class)->only(['create', 'store', 'show']);

    Route::resource('recurring-journals', RecurringJournalController::class)->except(['show'])
        ->parameters(['recurring-journals' => 'recurringJournal']);
    Route::post('recurring-journals/{recurringJournal}/pause', [RecurringJournalController::class, 'pause'])->name('recurring-journals.pause');
    Route::post('recurring-journals/{recurringJournal}/resume', [RecurringJournalController::class, 'resume'])->name('recurring-journals.resume');

    Route::get('cost-centers/options', [CostCenterController::class, 'options'])->name('cost-centers.options');
    Route::get('cost-centers/export', [CostCenterController::class, 'export'])->name('cost-centers.export');
    Route::post('cost-centers/import', [CostCenterController::class, 'import'])->name('cost-centers.import');
    Route::get('cost-centers/import-template', [CostCenterController::class, 'importTemplate'])->name('cost-centers.import-template');
    Route::resource('cost-centers', CostCenterController::class)->only(['store', 'update', 'destroy']);

    Route::get('clients/export', [ClientController::class, 'export'])->name('clients.export');
    Route::resource('clients', ClientController::class)->only(['show', 'store', 'update', 'destroy']);
    Route::get('vendors/export', [VendorController::class, 'export'])->name('vendors.export');
    Route::resource('vendors', VendorController::class)->only(['show', 'store', 'update', 'destroy']);

    Route::get('invoices/export', [InvoiceController::class, 'export'])->name('invoices.export');
    Route::resource('invoices', InvoiceController::class)->only(['create', 'store', 'show']);
    Route::post('invoices/{invoice}/send', [InvoiceController::class, 'send'])->name('invoices.send');
    Route::post('invoices/{invoice}/payment', [InvoiceController::class, 'recordPayment'])->name('invoices.record-payment');
    Route::post('invoices/{invoice}/void', [InvoiceController::class, 'void'])->name('invoices.void');
    Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');

    Route::get('invoices/{invoice}/credit-notes/create', [CreditNoteController::class, 'create'])->name('invoices.credit-notes.create');
    Route::post('invoices/{invoice}/credit-notes', [CreditNoteController::class, 'store'])->name('invoices.credit-notes.store');
    Route::get('credit-notes/{creditNote}', [CreditNoteController::class, 'show'])->name('credit-notes.show');
    Route::get('credit-notes/{creditNote}/pdf', [CreditNoteController::class, 'pdf'])->name('credit-notes.pdf');

    Route::resource('quotations', QuotationController::class)->only(['create', 'store', 'show', 'edit', 'update']);
    Route::post('quotations/{quotation}/send', [QuotationController::class, 'send'])->name('quotations.send');
    Route::post('quotations/{quotation}/accept', [QuotationController::class, 'accept'])->name('quotations.accept');
    Route::post('quotations/{quotation}/decline', [QuotationController::class, 'decline'])->name('quotations.decline');
    Route::post('quotations/{quotation}/convert', [QuotationController::class, 'convert'])->name('quotations.convert');
    Route::get('quotations/{quotation}/pdf', [QuotationController::class, 'pdf'])->name('quotations.pdf');

    Route::resource('received-payments', ReceivedPaymentController::class)->only(['create', 'store']);

    Route::get('expenses/export', [ExpenseController::class, 'export'])->name('expenses.export');
    Route::resource('expenses', ExpenseController::class)->only(['create', 'store', 'show']);
    Route::post('expenses/{expense}/approve', [ExpenseController::class, 'approve'])->name('expenses.approve');
    Route::post('expenses/{expense}/pay', [ExpenseController::class, 'markPaid'])->name('expenses.mark-paid');

    Route::get('purchase-orders/export', [PurchaseOrderController::class, 'export'])->name('purchase-orders.export');
    Route::resource('purchase-orders', PurchaseOrderController::class)->only(['create', 'store', 'show']);
    Route::post('purchase-orders/{purchase_order}/send', [PurchaseOrderController::class, 'send'])->name('purchase-orders.send');
    Route::post('purchase-orders/{purchase_order}/cancel', [PurchaseOrderController::class, 'cancel'])->name('purchase-orders.cancel');
    Route::post('purchase-orders/{purchase_order}/convert-to-bill', [PurchaseOrderController::class, 'convertToBill'])->name('purchase-orders.convert-to-bill');

    Route::get('bills/export', [BillController::class, 'export'])->name('bills.export');
    Route::resource('bills', BillController::class)->only(['create', 'store', 'show']);
    Route::post('bills/{bill}/approve', [BillController::class, 'approve'])->name('bills.approve');
    Route::post('bills/pay-batch', [BillController::class, 'payMany'])->name('bills.pay-batch');
    Route::post('bills/{bill}/pay', [BillController::class, 'markPaid'])->name('bills.mark-paid');
    Route::get('bills/{bill}/pdf', [BillController::class, 'pdf'])->name('bills.pdf');

    Route::get('fixed-assets/export', [FixedAssetController::class, 'export'])->name('fixed-assets.export');
    Route::resource('fixed-assets', FixedAssetController::class)->only(['create', 'store', 'show']);
    Route::post('fixed-assets/{fixed_asset}/post-depreciation', [FixedAssetController::class, 'postDepreciation'])->name('fixed-assets.post-depreciation');
    Route::post('fixed-assets/run-depreciation', [FixedAssetController::class, 'runAll'])->name('fixed-assets.run-depreciation');

    Route::get('employees/export', [EmployeeController::class, 'export'])->name('employees.export');
    Route::resource('employees', EmployeeController::class)->only(['store', 'update', 'destroy']);

    Route::get('payroll-runs/export', [PayrollRunController::class, 'export'])->name('payroll-runs.export');
    Route::resource('payroll-runs', PayrollRunController::class)->only(['create', 'store', 'show']);
    Route::post('payroll-runs/{payroll_run}/approve', [PayrollRunController::class, 'approve'])->name('payroll-runs.approve');
    Route::post('payroll-runs/{payroll_run}/pay', [PayrollRunController::class, 'markPaid'])->name('payroll-runs.mark-paid');
    Route::get('payroll-runs/{payroll_run}/payslips/{payslip}/pdf', [PayrollRunController::class, 'payslipPdf'])->name('payroll-runs.payslips.pdf');

    Route::get('bank-accounts/export', [BankAccountController::class, 'export'])->name('bank-accounts.export');
    Route::resource('bank-accounts', BankAccountController::class)->only(['show', 'store', 'update', 'destroy']);
    Route::post('bank-accounts/{bank_account}/import', [BankAccountController::class, 'import'])->name('bank-accounts.import');

    Route::post('bank-accounts/{bank_account}/auto-match', [BankAccountController::class, 'autoMatch'])->name('bank-accounts.auto-match');
    Route::post('bank-accounts/{bank_account}/reconciliations', [BankReconciliationController::class, 'store'])->name('bank-reconciliations.store');
    Route::get('bank-accounts/{bank_account}/reconciliation-preview', [BankReconciliationController::class, 'preview'])->name('bank-reconciliations.preview');
    Route::get('bank-reconciliations/{bank_reconciliation}', [BankReconciliationController::class, 'show'])->name('bank-reconciliations.show');
    Route::delete('bank-reconciliations/{bank_reconciliation}', [BankReconciliationController::class, 'destroy'])->name('bank-reconciliations.destroy');
    Route::get('bank-reconciliations/{bank_reconciliation}/export', [BankReconciliationController::class, 'export'])->name('bank-reconciliations.export');

    Route::post('bank-transactions/{bank_transaction}/match', [BankTransactionController::class, 'match'])->name('bank-transactions.match');
    Route::post('bank-transactions/{bank_transaction}/unmatch', [BankTransactionController::class, 'unmatch'])->name('bank-transactions.unmatch');
    Route::post('bank-transactions/{bank_transaction}/create-and-match', [BankTransactionController::class, 'createAndMatch'])->name('bank-transactions.create-and-match');

    Route::get('exchange-rates/export', [ExchangeRateController::class, 'export'])->name('exchange-rates.export');
    Route::post('exchange-rates/sync', [ExchangeRateController::class, 'sync'])->name('exchange-rates.sync');

    Route::get('revaluation', [CurrencyRevaluationController::class, 'index'])->name('revaluation.index');
    Route::get('revaluation/export', [CurrencyRevaluationController::class, 'export'])->name('revaluation.export');
    Route::post('revaluation', [CurrencyRevaluationController::class, 'revalue'])->name('revaluation.revalue');

    Route::get('receipt-books', [TenantReceiptBookController::class, 'index'])->name('receipt-books.index');
    Route::get('receipt-books/{receiptBook}', [TenantReceiptBookController::class, 'show'])->whereNumber('receiptBook')->name('receipt-books.show');

    Route::get('gl-mapping', [GlMappingController::class, 'index'])->name('gl-mapping.index');
    Route::put('gl-mapping', [GlMappingController::class, 'update'])->name('gl-mapping.update');
    Route::put('gl-mapping/payment-accounts', [GlMappingController::class, 'updatePaymentAccounts'])->name('gl-mapping.payment-accounts');

    Route::get('period-lock', [PeriodLockController::class, 'show'])->name('period-lock.show');
    Route::put('period-lock', [PeriodLockController::class, 'update'])->name('period-lock.update');

    Route::get('budgets', [BudgetController::class, 'index'])->name('budgets.index');
    Route::get('budgets/import-template', [BudgetController::class, 'importTemplate'])->name('budgets.import-template');
    Route::get('budgets/{year}/export', [BudgetController::class, 'export'])->whereNumber('year')->name('budgets.export');
    Route::post('budgets/{year}/import', [BudgetController::class, 'import'])->whereNumber('year')->name('budgets.import');
    Route::get('budgets/{year}', [BudgetController::class, 'edit'])->whereNumber('year')->name('budgets.edit');
    Route::put('budgets/{year}', [BudgetController::class, 'update'])->whereNumber('year')->name('budgets.update');
    Route::delete('budgets/{year}', [BudgetController::class, 'destroy'])->whereNumber('year')->name('budgets.destroy');

    Route::post('journals/{journal}/attachments', [AttachmentController::class, 'storeForJournal'])->name('journals.attachments.store');
    Route::post('bills/{bill}/attachments', [AttachmentController::class, 'storeForBill'])->name('bills.attachments.store');
    Route::post('expenses/{expense}/attachments', [AttachmentController::class, 'storeForExpense'])->name('expenses.attachments.store');
    Route::get('attachments/{attachment}', [AttachmentController::class, 'show'])->name('attachments.show');
    Route::delete('attachments/{attachment}', [AttachmentController::class, 'destroy'])->name('attachments.destroy');

    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('trial-balance', [ReportController::class, 'trialBalance'])->name('trial-balance');
        Route::get('trial-balance/pdf', [ReportController::class, 'trialBalancePdf'])->name('trial-balance.pdf');
        Route::get('profit-and-loss', [ReportController::class, 'profitAndLoss'])->name('profit-and-loss');
        Route::get('profit-and-loss/export', [ReportController::class, 'profitAndLossExport'])->name('profit-and-loss.export');
        Route::get('profit-and-loss/pdf', [ReportController::class, 'profitAndLossPdf'])->name('profit-and-loss.pdf');
        Route::get('balance-sheet', [ReportController::class, 'balanceSheet'])->name('balance-sheet');
        Route::get('balance-sheet/pdf', [ReportController::class, 'balanceSheetPdf'])->name('balance-sheet.pdf');
        Route::get('cash-flow', [ReportController::class, 'cashFlow'])->name('cash-flow');
        Route::get('cash-flow/pdf', [ReportController::class, 'cashFlowPdf'])->name('cash-flow.pdf');
        Route::get('vat-return', [ReportController::class, 'vatReturn'])->name('vat-return');
        Route::get('aging', [ReportController::class, 'aging'])->name('aging');
        Route::get('budget-vs-actual', [BudgetController::class, 'report'])->name('budget-vs-actual');
        Route::get('budget-vs-actual/export', [BudgetController::class, 'reportExport'])->name('budget-vs-actual.export');
    });
});
