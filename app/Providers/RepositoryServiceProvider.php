<?php

namespace App\Providers;

use App\Repositories\Contracts\AccountRepositoryInterface;
use App\Repositories\Contracts\AttachmentRepositoryInterface;
use App\Repositories\Contracts\BankAccountRepositoryInterface;
use App\Repositories\Contracts\BankTransactionRepositoryInterface;
use App\Repositories\Contracts\BillRepositoryInterface;
use App\Repositories\Contracts\BudgetRepositoryInterface;
use App\Repositories\Contracts\ClientRepositoryInterface;
use App\Repositories\Contracts\CostCenterRepositoryInterface;
use App\Repositories\Contracts\CreditNoteRepositoryInterface;
use App\Repositories\Contracts\EmployeeRepositoryInterface;
use App\Repositories\Contracts\ExchangeRateRepositoryInterface;
use App\Repositories\Contracts\ExpenseRepositoryInterface;
use App\Repositories\Contracts\FixedAssetRepositoryInterface;
use App\Repositories\Contracts\GlMappingRepositoryInterface;
use App\Repositories\Contracts\InvoiceRepositoryInterface;
use App\Repositories\Contracts\JournalImportRepositoryInterface;
use App\Repositories\Contracts\JournalRepositoryInterface;
use App\Repositories\Contracts\PaymentAccountRepositoryInterface;
use App\Repositories\Contracts\PayrollRunRepositoryInterface;
use App\Repositories\Contracts\PeriodLockRepositoryInterface;
use App\Repositories\Contracts\PurchaseOrderRepositoryInterface;
use App\Repositories\Contracts\QuotationRepositoryInterface;
use App\Repositories\Contracts\ReceiptBookRepositoryInterface;
use App\Repositories\Contracts\ReceivedPaymentRepositoryInterface;
use App\Repositories\Contracts\RecurringJournalRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Repositories\Contracts\VendorRepositoryInterface;
use App\Repositories\Eloquent\EloquentAccountRepository;
use App\Repositories\Eloquent\EloquentAttachmentRepository;
use App\Repositories\Eloquent\EloquentBankAccountRepository;
use App\Repositories\Eloquent\EloquentBankTransactionRepository;
use App\Repositories\Eloquent\EloquentBillRepository;
use App\Repositories\Eloquent\EloquentBudgetRepository;
use App\Repositories\Eloquent\EloquentClientRepository;
use App\Repositories\Eloquent\EloquentCostCenterRepository;
use App\Repositories\Eloquent\EloquentCreditNoteRepository;
use App\Repositories\Eloquent\EloquentEmployeeRepository;
use App\Repositories\Eloquent\EloquentExchangeRateRepository;
use App\Repositories\Eloquent\EloquentExpenseRepository;
use App\Repositories\Eloquent\EloquentFixedAssetRepository;
use App\Repositories\Eloquent\EloquentGlMappingRepository;
use App\Repositories\Eloquent\EloquentInvoiceRepository;
use App\Repositories\Eloquent\EloquentJournalImportRepository;
use App\Repositories\Eloquent\EloquentJournalRepository;
use App\Repositories\Eloquent\EloquentPaymentAccountRepository;
use App\Repositories\Eloquent\EloquentPayrollRunRepository;
use App\Repositories\Eloquent\EloquentPeriodLockRepository;
use App\Repositories\Eloquent\EloquentPurchaseOrderRepository;
use App\Repositories\Eloquent\EloquentQuotationRepository;
use App\Repositories\Eloquent\EloquentReceiptBookRepository;
use App\Repositories\Eloquent\EloquentReceivedPaymentRepository;
use App\Repositories\Eloquent\EloquentRecurringJournalRepository;
use App\Repositories\Eloquent\EloquentUserRepository;
use App\Repositories\Eloquent\EloquentVendorRepository;
use Illuminate\Support\ServiceProvider;

class RepositoryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AccountRepositoryInterface::class, EloquentAccountRepository::class);
        $this->app->bind(PeriodLockRepositoryInterface::class, EloquentPeriodLockRepository::class);
        $this->app->bind(AttachmentRepositoryInterface::class, EloquentAttachmentRepository::class);
        $this->app->scoped(JournalRepositoryInterface::class, EloquentJournalRepository::class);
        $this->app->scoped(JournalImportRepositoryInterface::class, EloquentJournalImportRepository::class);
        $this->app->bind(ClientRepositoryInterface::class, EloquentClientRepository::class);
        $this->app->bind(VendorRepositoryInterface::class, EloquentVendorRepository::class);
        $this->app->bind(InvoiceRepositoryInterface::class, EloquentInvoiceRepository::class);
        $this->app->bind(CreditNoteRepositoryInterface::class, EloquentCreditNoteRepository::class);
        $this->app->bind(QuotationRepositoryInterface::class, EloquentQuotationRepository::class);
        $this->app->bind(ExpenseRepositoryInterface::class, EloquentExpenseRepository::class);
        $this->app->bind(ReceivedPaymentRepositoryInterface::class, EloquentReceivedPaymentRepository::class);
        $this->app->bind(CostCenterRepositoryInterface::class, EloquentCostCenterRepository::class);
        $this->app->bind(PurchaseOrderRepositoryInterface::class, EloquentPurchaseOrderRepository::class);
        $this->app->bind(BillRepositoryInterface::class, EloquentBillRepository::class);
        $this->app->bind(BudgetRepositoryInterface::class, EloquentBudgetRepository::class);
        $this->app->bind(FixedAssetRepositoryInterface::class, EloquentFixedAssetRepository::class);
        $this->app->bind(GlMappingRepositoryInterface::class, EloquentGlMappingRepository::class);
        $this->app->bind(ReceiptBookRepositoryInterface::class, EloquentReceiptBookRepository::class);
        $this->app->bind(PaymentAccountRepositoryInterface::class, EloquentPaymentAccountRepository::class);
        $this->app->bind(EmployeeRepositoryInterface::class, EloquentEmployeeRepository::class);
        $this->app->bind(PayrollRunRepositoryInterface::class, EloquentPayrollRunRepository::class);
        $this->app->bind(BankAccountRepositoryInterface::class, EloquentBankAccountRepository::class);
        $this->app->bind(BankTransactionRepositoryInterface::class, EloquentBankTransactionRepository::class);
        $this->app->bind(ExchangeRateRepositoryInterface::class, EloquentExchangeRateRepository::class);
        $this->app->bind(RecurringJournalRepositoryInterface::class, EloquentRecurringJournalRepository::class);
        $this->app->bind(UserRepositoryInterface::class, EloquentUserRepository::class);
    }
}
