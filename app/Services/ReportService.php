<?php

namespace App\Services;

use App\Enums\AccountType;
use App\Enums\CostCenterType;
use App\Models\Account;
use App\Repositories\Contracts\BankAccountRepositoryInterface;
use App\Repositories\Contracts\BillRepositoryInterface;
use App\Repositories\Contracts\CostCenterRepositoryInterface;
use App\Repositories\Contracts\CreditNoteRepositoryInterface;
use App\Repositories\Contracts\FixedAssetRepositoryInterface;
use App\Repositories\Contracts\InvoiceRepositoryInterface;
use App\Repositories\Contracts\JournalRepositoryInterface;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Every figure here is derived from posted journal_lines, never from
 * module tables (invoices/expenses/...) directly — the GL stays the
 * single source of truth for every report. The one exception is
 * vatReturn(): see its docblock for why that one reads invoice/bill
 * lines instead.
 */
class ReportService
{
    /**
     * These two equity accounts are never posted to directly — there's no
     * period-close step in this system (see balanceSheet()'s docblock).
     * Their balances are always derived instead: 3100 is this year's
     * revenue-minus-expenses so far, 3200 is every prior year's, combined.
     */
    private const NET_INCOME_CODE = '3100';

    private const RETAINED_EARNINGS_CODE = '3200';

    public function __construct(
        private readonly JournalRepositoryInterface $journals,
        private readonly CostCenterRepositoryInterface $costCenters,
        private readonly InvoiceRepositoryInterface $invoices,
        private readonly CreditNoteRepositoryInterface $creditNotes,
        private readonly BillRepositoryInterface $bills,
        private readonly BankAccountRepositoryInterface $bankAccounts,
        private readonly FixedAssetRepositoryInterface $fixedAssets,
    ) {}

    /**
     * @return array{
     *     rows: array<int, array{account_id: int, code: string, name: string, type: string, opening_debit: float, opening_credit: float, debit: float, credit: float, closing_debit: float, closing_credit: float}>,
     *     total_opening_debit: float,
     *     total_opening_credit: float,
     *     total_debit: float,
     *     total_credit: float,
     *     total_closing_debit: float,
     *     total_closing_credit: float,
     *     is_balanced: bool,
     * }
     */
    public function trialBalance(?string $from = null, ?string $to = null): array
    {
        $periodLinesByAccount = $this->journals->postedTotalsWithAccounts($from, $to)->groupBy('account_id');

        $openingBalances = $from
            ? $this->rawBalancesAsOf(Carbon::parse($from)->subDay()->toDateString())
            : collect();

        $accountIds = $periodLinesByAccount->keys()->merge($openingBalances->keys())->unique();

        $rows = $accountIds
            ->map(function ($accountId) use ($periodLinesByAccount, $openingBalances) {
                $accountLines = $periodLinesByAccount->get($accountId);
                $account = $accountLines ? $accountLines->first()->account : $openingBalances->get($accountId)['account'];

                $periodDebit = $accountLines ? (float) $accountLines->sum('debit') : 0.0;
                $periodCredit = $accountLines ? (float) $accountLines->sum('credit') : 0.0;
                $periodNet = round($periodDebit - $periodCredit, 2);

                $opening = $openingBalances->get($accountId)['balance'] ?? 0.0;
                $closing = round($opening + $periodNet, 2);

                return [
                    'account_id' => $account->id,
                    'code' => $account->code,
                    'name' => $account->name,
                    'type' => $account->type->value,
                    'opening_debit' => $opening > 0 ? $opening : 0.0,
                    'opening_credit' => $opening < 0 ? abs($opening) : 0.0,
                    'debit' => $periodNet > 0 ? $periodNet : 0.0,
                    'credit' => $periodNet < 0 ? abs($periodNet) : 0.0,
                    'closing_debit' => $closing > 0 ? $closing : 0.0,
                    'closing_credit' => $closing < 0 ? abs($closing) : 0.0,
                ];
            })
            ->filter(fn ($row) => $row['debit'] !== 0.0 || $row['credit'] !== 0.0
                || $row['opening_debit'] !== 0.0 || $row['opening_credit'] !== 0.0)
            ->sortBy('code')
            ->values()
            ->all();

        $totalDebit = round(array_sum(array_column($rows, 'debit')), 2);
        $totalCredit = round(array_sum(array_column($rows, 'credit')), 2);

        return [
            'rows' => $rows,
            'total_opening_debit' => round(array_sum(array_column($rows, 'opening_debit')), 2),
            'total_opening_credit' => round(array_sum(array_column($rows, 'opening_credit')), 2),
            'total_debit' => $totalDebit,
            'total_credit' => $totalCredit,
            'total_closing_debit' => round(array_sum(array_column($rows, 'closing_debit')), 2),
            'total_closing_credit' => round(array_sum(array_column($rows, 'closing_credit')), 2),
            'is_balanced' => abs($totalDebit - $totalCredit) < 0.005,
        ];
    }

    /**
     * Cumulative balance (as of now, all-time) for every account with any
     * posted activity, in the account's own normal-balance direction —
     * powers the "Balance" column on the Chart of Accounts list. An
     * account with no posted lines simply won't have a key here; callers
     * should default to 0.
     *
     * Bounded to today: a journal entry can be dated in the future (e.g. a
     * month-end depreciation/payroll run posted ahead of time), and this
     * must exclude those the same way 3100/3200 do below — otherwise
     * Revenue/Expense totals here would include activity Net Income
     * hasn't counted yet, and the two would stop reconciling.
     *
     * @return array<int, float> account_id => balance
     */
    public function accountBalances(): array
    {
        $asOf = now()->toDateString();

        $balances = $this->balancesAsOf($asOf)
            ->map(fn ($row) => $row['balance'])
            ->all();

        $split = $this->netIncomeSplitAsOf($asOf);

        if ($netIncomeAccount = Account::where('code', self::NET_INCOME_CODE)->first()) {
            $balances[$netIncomeAccount->id] = $split['current'];
        }

        if ($retainedEarningsAccount = Account::where('code', self::RETAINED_EARNINGS_CODE)->first()) {
            $balances[$retainedEarningsAccount->id] = $split['prior'];
        }

        return $balances;
    }

    /**
     * Every account's cumulative balance through $asOf, in its own
     * normal-balance direction, alongside the loaded account itself so
     * callers don't have to re-fetch it. An account with no posted
     * activity by $asOf simply won't have a key here.
     *
     * @return Collection<int, array{account: Account, balance: float}>
     */
    private function balancesAsOf(string $asOf): Collection
    {
        return $this->journals->postedTotalsWithAccounts(null, $asOf)
            ->groupBy('account_id')
            ->map(function ($lines) {
                $account = $lines->first()->account;
                $debit = (float) $lines->sum('debit');
                $credit = (float) $lines->sum('credit');
                $balance = $account->normal_balance->value === 'debit'
                    ? round($debit - $credit, 2)
                    : round($credit - $debit, 2);

                return ['account' => $account, 'balance' => $balance];
            });
    }

    /**
     * Every account's cumulative debit-minus-credit balance through $asOf,
     * unlike balancesAsOf() this is NOT flipped into the account's
     * normal-balance direction — it stays a raw net so trialBalance() can
     * bucket it into the debit/credit column by sign alone, the same way
     * it already buckets period activity.
     *
     * @return Collection<int, array{account: Account, balance: float}>
     */
    private function rawBalancesAsOf(string $asOf): Collection
    {
        return $this->journals->postedTotalsWithAccounts(null, $asOf)
            ->groupBy('account_id')
            ->map(function ($lines) {
                $account = $lines->first()->account;
                $debit = (float) $lines->sum('debit');
                $credit = (float) $lines->sum('credit');

                return ['account' => $account, 'balance' => round($debit - $credit, 2)];
            });
    }

    /**
     * Splits all-time net income as of $asOf into "this year so far" and
     * "every prior year, combined" — the two halves that 3100/3200 (and
     * the balance-sheet fallback row) show.
     *
     * @return array{current: float, prior: float}
     */
    private function netIncomeSplitAsOf(string $asOf): array
    {
        $yearStart = Carbon::parse($asOf)->startOfYear()->toDateString();
        $total = $this->netIncomeBetween(null, $asOf);
        $current = $this->netIncomeBetween($yearStart, $asOf);

        return [
            'current' => $current,
            'prior' => round($total - $current, 2),
        ];
    }

    /**
     * Revenue-minus-expenses across all posted activity in a date range.
     * $from/$to are inclusive; null on either side means unbounded.
     */
    private function netIncomeBetween(?string $from, ?string $to): float
    {
        $lines = $this->journals->postedTotalsWithAccounts($from, $to);

        $revenue = (float) $lines->filter(fn ($line) => $line->account->type === AccountType::Revenue)
            ->sum(fn ($line) => (float) $line->credit - (float) $line->debit);
        $expense = (float) $lines->filter(fn ($line) => $line->account->type === AccountType::Expense)
            ->sum(fn ($line) => (float) $line->debit - (float) $line->credit);

        return round($revenue - $expense, 2);
    }

    /**
     * Folds net-income-to-date into the balance sheet's equity rows so
     * assets always equal liabilities plus equity. Shown split across the
     * real 3100 (Net Income)/3200 (Retained Earnings) accounts when the
     * tenant has them (any existing posted-line rows for those codes are
     * replaced, since they'd otherwise double-count); falls back to one
     * synthetic row otherwise.
     *
     * @param  array<int, array{account_id: int, code: string, name: string, balance: float}>  $equity
     * @return array<int, array{account_id: int, code: string, name: string, balance: float}>
     */
    private function withNetIncomeToDate(array $equity, string $asOf): array
    {
        $netIncomeAccount = Account::where('code', self::NET_INCOME_CODE)->first();
        $retainedEarningsAccount = Account::where('code', self::RETAINED_EARNINGS_CODE)->first();

        if (! $netIncomeAccount && ! $retainedEarningsAccount) {
            $retainedEarnings = $this->netIncomeBetween(null, $asOf);

            if ($retainedEarnings !== 0.0) {
                $equity[] = [
                    'account_id' => 0,
                    'code' => '',
                    'name' => 'Retained Earnings (current period)',
                    'balance' => $retainedEarnings,
                ];
            }

            return $equity;
        }

        $split = $this->netIncomeSplitAsOf($asOf);

        $equity = array_values(array_filter(
            $equity,
            fn ($row) => ! in_array($row['code'], [self::NET_INCOME_CODE, self::RETAINED_EARNINGS_CODE], true),
        ));

        if ($netIncomeAccount) {
            $equity[] = [
                'account_id' => $netIncomeAccount->id,
                'code' => $netIncomeAccount->code,
                'name' => $netIncomeAccount->name,
                'balance' => $split['current'],
            ];
        }

        if ($retainedEarningsAccount) {
            $equity[] = [
                'account_id' => $retainedEarningsAccount->id,
                'code' => $retainedEarningsAccount->code,
                'name' => $retainedEarningsAccount->name,
                'balance' => $split['prior'],
            ];
        }

        usort($equity, fn ($a, $b) => $a['code'] <=> $b['code']);

        return $equity;
    }

    /**
     * Running balance for a single account, in date/entry order.
     * $costCenterFilter narrows to one center's lines when an int, to
     * lines with no center at all when 'unassigned', or applies no filter
     * when null — see flowBalancesByType()'s docblock for the same
     * convention.
     *
     * @return array{
     *     lines: array<int, array{date: string, description: string, reference: ?string, cost_center: ?string, debit: float, credit: float, balance: float}>,
     *     ending_balance: float,
     * }
     */
    public function generalLedger(Account $account, ?string $from = null, ?string $to = null, int|string|null $costCenterFilter = null): array
    {
        $lines = $this->journals->postedLinesForAccount($account->id, $from, $to, $costCenterFilter)
            ->sortBy(['journalEntry.date', 'journalEntry.id'])
            ->values();

        $isDebitNormal = $account->normal_balance->value === 'debit';

        $balance = 0.0;
        $rows = $lines->map(function ($line) use (&$balance, $isDebitNormal) {
            $debit = (float) $line->debit;
            $credit = (float) $line->credit;
            $balance += $isDebitNormal ? ($debit - $credit) : ($credit - $debit);

            return [
                'date' => $line->journalEntry->date->toDateString(),
                'description' => $line->description ?? $line->journalEntry->description,
                'reference' => $line->journalEntry->reference,
                'cost_center' => $line->costCenter ? "{$line->costCenter->name} (".($line->costCenter->type === CostCenterType::Profit ? 'P' : 'C').')' : null,
                'debit' => $debit,
                'credit' => $credit,
                'balance' => round($balance, 2),
            ];
        })->values()->all();

        return [
            'lines' => $rows,
            'ending_balance' => round($balance, 2),
        ];
    }

    /**
     * Revenue less expenses for a period, with an optional comparison
     * period alongside each row — computed purely from posted journal
     * lines within each date range (Revenue/Expense are "flow" accounts,
     * so unlike the balance sheet this is period-bound, not cumulative).
     *
     * @return array{
     *     from: string, to: string, compare_from: ?string, compare_to: ?string,
     *     revenue: array<int, array{account_id: int, code: string, name: string, current: float, prior: float}>,
     *     expenses: array<int, array{account_id: int, code: string, name: string, current: float, prior: float}>,
     *     total_revenue: array{current: float, prior: float},
     *     total_expenses: array{current: float, prior: float},
     *     net_profit: array{current: float, prior: float},
     * }
     */
    public function profitAndLoss(
        string $from,
        string $to,
        ?string $compareFrom = null,
        ?string $compareTo = null,
    ): array {
        $current = $this->flowBalancesByType($from, $to, [AccountType::Revenue, AccountType::Expense]);
        $prior = ($compareFrom && $compareTo)
            ? $this->flowBalancesByType($compareFrom, $compareTo, [AccountType::Revenue, AccountType::Expense])
            : collect();

        $revenue = $this->mergeComparativeRows(
            $current->get(AccountType::Revenue->value, collect()),
            $prior->get(AccountType::Revenue->value, collect()),
        );
        $expenses = $this->mergeComparativeRows(
            $current->get(AccountType::Expense->value, collect()),
            $prior->get(AccountType::Expense->value, collect()),
        );

        $totalRevenue = ['current' => round(array_sum(array_column($revenue, 'current')), 2), 'prior' => round(array_sum(array_column($revenue, 'prior')), 2)];
        $totalExpenses = ['current' => round(array_sum(array_column($expenses, 'current')), 2), 'prior' => round(array_sum(array_column($expenses, 'prior')), 2)];

        return [
            'from' => $from,
            'to' => $to,
            'compare_from' => $compareFrom,
            'compare_to' => $compareTo,
            'revenue' => $revenue,
            'expenses' => $expenses,
            'total_revenue' => $totalRevenue,
            'total_expenses' => $totalExpenses,
            'net_profit' => [
                'current' => round($totalRevenue['current'] - $totalExpenses['current'], 2),
                'prior' => round($totalRevenue['prior'] - $totalExpenses['prior'], 2),
            ],
        ];
    }

    /**
     * Same revenue/expense figures as profitAndLoss(), but broken out
     * across several columns instead of one current/prior pair — a column
     * per calendar month, per calendar quarter, or per cost center (plus
     * "Unassigned" for lines with none). Mutually exclusive with the
     * compare-to-another-period feature: a grouped view already shows
     * multiple periods/centers side by side.
     *
     * @return array{
     *     from: string, to: string, group_by: string,
     *     columns: array<int, array{key: string, label: string}>,
     *     revenue: array<int, array{account_id: int, code: string, name: string, amounts: array<string, float>, total: float}>,
     *     expenses: array<int, array{account_id: int, code: string, name: string, amounts: array<string, float>, total: float}>,
     *     total_revenue: array{amounts: array<string, float>, total: float},
     *     total_expenses: array{amounts: array<string, float>, total: float},
     *     net_profit: array{amounts: array<string, float>, total: float},
     * }
     */
    public function profitAndLossGrouped(string $from, string $to, string $groupBy): array
    {
        $columns = match ($groupBy) {
            'month' => $this->monthColumns($from, $to),
            'quarter' => $this->quarterColumns($from, $to),
            'cost_center' => $this->costCenterColumns(),
            default => throw new \InvalidArgumentException("Unsupported group_by [{$groupBy}]."),
        };

        $revenueByAccount = [];
        $expensesByAccount = [];
        $totalRevenue = [];
        $totalExpenses = [];

        $flowsByColumn = $groupBy === 'cost_center'
            ? []
            : $this->flowBalancesByPeriod(collect($columns)->mapWithKeys(fn ($column) => [$column['key'] => [$column['from'], $column['to']]])->all());

        foreach ($columns as $column) {
            $flows = $groupBy === 'cost_center'
                ? $this->flowBalancesByType($from, $to, [AccountType::Revenue, AccountType::Expense], $column['cost_center_filter'])
                : $flowsByColumn[$column['key']];

            $revenueRows = $flows->get(AccountType::Revenue->value, collect());
            $expenseRows = $flows->get(AccountType::Expense->value, collect());

            foreach ($revenueRows as $row) {
                $revenueByAccount[$row['account_id']] ??= ['account_id' => $row['account_id'], 'code' => $row['code'], 'name' => $row['name'], 'amounts' => []];
                $revenueByAccount[$row['account_id']]['amounts'][$column['key']] = $row['current'];
            }
            foreach ($expenseRows as $row) {
                $expensesByAccount[$row['account_id']] ??= ['account_id' => $row['account_id'], 'code' => $row['code'], 'name' => $row['name'], 'amounts' => []];
                $expensesByAccount[$row['account_id']]['amounts'][$column['key']] = $row['current'];
            }

            $totalRevenue[$column['key']] = round((float) $revenueRows->sum('current'), 2);
            $totalExpenses[$column['key']] = round((float) $expenseRows->sum('current'), 2);
        }

        $columnKeys = array_column($columns, 'key');
        $revenue = $this->finalizeGroupedRows($revenueByAccount, $columnKeys);
        $expenses = $this->finalizeGroupedRows($expensesByAccount, $columnKeys);

        $totalRevenueRow = $this->groupedTotalsRow($totalRevenue, $columnKeys);
        $totalExpensesRow = $this->groupedTotalsRow($totalExpenses, $columnKeys);

        $netProfitAmounts = [];
        foreach ($columnKeys as $key) {
            $netProfitAmounts[$key] = round($totalRevenueRow['amounts'][$key] - $totalExpensesRow['amounts'][$key], 2);
        }

        return [
            'from' => $from,
            'to' => $to,
            'group_by' => $groupBy,
            'columns' => array_map(fn ($c) => [
                'key' => $c['key'],
                'label' => $c['label'],
                'from' => $groupBy === 'cost_center' ? $from : $c['from'],
                'to' => $groupBy === 'cost_center' ? $to : $c['to'],
                'cost_center_id' => $c['cost_center_filter'] ?? null,
            ], $columns),
            'revenue' => $revenue,
            'expenses' => $expenses,
            'total_revenue' => $totalRevenueRow,
            'total_expenses' => $totalExpensesRow,
            'net_profit' => ['amounts' => $netProfitAmounts, 'total' => round(array_sum($netProfitAmounts), 2)],
        ];
    }

    /**
     * Monthly revenue and expense totals for each [from, to] period, from a
     * single query over the whole span instead of one per period.
     *
     * @param  array<string, array{0: string, 1: string}>  $periods  keyed by any label
     * @return array<string, array{revenue: float, expenses: float}>
     */
    public function revenueAndExpensesByPeriod(array $periods): array
    {
        return collect($this->flowBalancesByPeriod($periods))->map(fn (Collection $flows) => [
            'revenue' => round((float) $flows->get(AccountType::Revenue->value, collect())->sum('current'), 2),
            'expenses' => round((float) $flows->get(AccountType::Expense->value, collect())->sum('current'), 2),
        ])->all();
    }

    /**
     * Revenue/expense flows for several date ranges using one query for the
     * whole span (see flowBalancesByType for the per-range shape).
     *
     * @param  array<string, array{0: string, 1: string}>  $periods
     * @return array<string, Collection<string, Collection<int, array{account_id: int, code: string, name: string, current: float}>>>
     */
    private function flowBalancesByPeriod(array $periods): array
    {
        if ($periods === []) {
            return [];
        }

        $spanFrom = min(array_column($periods, 0));
        $spanTo = max(array_column($periods, 1));
        $lines = $this->journals->postedLinesWithAccounts($spanFrom, $spanTo, withEntryDate: true);

        $flows = [];
        foreach ($periods as $key => [$from, $to]) {
            $periodLines = $lines->filter(function ($line) use ($from, $to) {
                $date = $line->journalEntry->date->toDateString();

                return $date >= $from && $date <= $to;
            });

            $flows[$key] = $this->flowBalancesByType($from, $to, [AccountType::Revenue, AccountType::Expense], null, $periodLines);
        }

        return $flows;
    }

    /**
     * Actual revenue and expense per account over a period, optionally for one
     * cost center (an id) or only the lines with none ('unassigned') — the
     * "actual" side of a budget comparison.
     *
     * @return array{revenue: array<int, array{account_id: int, code: string, name: string, current: float}>, expenses: array<int, array{account_id: int, code: string, name: string, current: float}>}
     */
    public function actualsByAccount(string $from, string $to, int|string|null $costCenterFilter = null): array
    {
        $flows = $this->flowBalancesByType($from, $to, [AccountType::Revenue, AccountType::Expense], $costCenterFilter);

        return [
            'revenue' => $flows->get(AccountType::Revenue->value, collect())->all(),
            'expenses' => $flows->get(AccountType::Expense->value, collect())->all(),
        ];
    }

    /**
     * Each revenue/expense account's actual amount per calendar month of a
     * year — what a new budget can be pre-filled from.
     *
     * @return array<int, array<int, float>> Account id => month number => amount.
     */
    public function actualsByAccountAndMonth(int $year): array
    {
        $lines = $this->journals->postedLinesWithAccounts("{$year}-01-01", "{$year}-12-31", withEntryDate: true)
            ->filter(fn ($line) => in_array($line->account->type, [AccountType::Revenue, AccountType::Expense], true));

        return $lines->groupBy('account_id')->map(function ($accountLines) {
            $isRevenue = $accountLines->first()->account->type === AccountType::Revenue;

            return $accountLines->groupBy(fn ($line) => $line->journalEntry->date->month)->map(function ($monthLines) use ($isRevenue) {
                $net = $isRevenue
                    ? (float) $monthLines->sum('credit') - (float) $monthLines->sum('debit')
                    : (float) $monthLines->sum('debit') - (float) $monthLines->sum('credit');

                return round($net, 2);
            })->all();
        })->all();
    }

    /**
     * @param  array<int, array{key: string}>  $columns
     */
    private function costCenterColumns(): array
    {
        $columns = $this->costCenters->all()
            ->map(fn ($center) => ['key' => (string) $center->id, 'label' => $center->name, 'cost_center_filter' => $center->id])
            ->values()
            ->all();

        $columns[] = ['key' => 'unassigned', 'label' => 'Unassigned', 'cost_center_filter' => 'unassigned'];

        return $columns;
    }

    /**
     * One column per calendar month touched by [$from, $to], clipped to
     * that range at both ends.
     *
     * @return array<int, array{key: string, label: string, from: string, to: string}>
     */
    private function monthColumns(string $from, string $to): array
    {
        $rangeStart = Carbon::parse($from);
        $rangeEnd = Carbon::parse($to);
        $cursor = $rangeStart->copy()->startOfMonth();
        $columns = [];

        while ($cursor->lte($rangeEnd)) {
            $columns[] = [
                'key' => $cursor->format('Y-m'),
                'label' => $cursor->format('M Y'),
                'from' => $cursor->copy()->max($rangeStart)->toDateString(),
                'to' => $cursor->copy()->endOfMonth()->min($rangeEnd)->toDateString(),
            ];
            $cursor->addMonthNoOverflow();
        }

        return $columns;
    }

    /**
     * One column per calendar quarter touched by [$from, $to], clipped to
     * that range at both ends.
     *
     * @return array<int, array{key: string, label: string, from: string, to: string}>
     */
    private function quarterColumns(string $from, string $to): array
    {
        $rangeStart = Carbon::parse($from);
        $rangeEnd = Carbon::parse($to);
        $cursor = $rangeStart->copy()->firstOfQuarter();
        $columns = [];

        while ($cursor->lte($rangeEnd)) {
            $columns[] = [
                'key' => $cursor->format('Y').'-Q'.$cursor->quarter,
                'label' => 'Q'.$cursor->quarter.' '.$cursor->format('Y'),
                'from' => $cursor->copy()->max($rangeStart)->toDateString(),
                'to' => $cursor->copy()->lastOfQuarter()->min($rangeEnd)->toDateString(),
            ];
            $cursor->addQuarterNoOverflow();
        }

        return $columns;
    }

    /**
     * Zero-fills every row's amounts across all columns (in column order)
     * and adds each row's total, sorted by account code.
     *
     * @param  array<int, array{account_id: int, code: string, name: string, amounts: array<string, float>}>  $rowsByAccount
     * @param  string[]  $columnKeys
     * @return array<int, array{account_id: int, code: string, name: string, amounts: array<string, float>, total: float}>
     */
    private function finalizeGroupedRows(array $rowsByAccount, array $columnKeys): array
    {
        $rows = array_map(function ($row) use ($columnKeys) {
            $amounts = [];
            foreach ($columnKeys as $key) {
                $amounts[$key] = $row['amounts'][$key] ?? 0.0;
            }
            $row['amounts'] = $amounts;
            $row['total'] = round(array_sum($amounts), 2);

            return $row;
        }, array_values($rowsByAccount));

        usort($rows, fn ($a, $b) => $a['code'] <=> $b['code']);

        return $rows;
    }

    /**
     * @param  array<string, float>  $totalsByColumn
     * @param  string[]  $columnKeys
     * @return array{amounts: array<string, float>, total: float}
     */
    private function groupedTotalsRow(array $totalsByColumn, array $columnKeys): array
    {
        $amounts = [];
        foreach ($columnKeys as $key) {
            $amounts[$key] = $totalsByColumn[$key] ?? 0.0;
        }

        return ['amounts' => $amounts, 'total' => round(array_sum($amounts), 2)];
    }

    /**
     * Assets = Liabilities + Equity as of a date, always — this system has
     * no period-close step that sweeps net income into an equity account,
     * so the net-income-to-date figure is derived here from posted revenue
     * and expense activity instead, and folded into equity. When the
     * tenant has the standard 3100/3200 accounts (see
     * ChartOfAccountsSeeder), it's shown split across them, current year
     * vs. prior; otherwise it falls back to a single synthetic row so the
     * equation still balances.
     *
     * @return array{
     *     as_of: string,
     *     assets: array<int, array{account_id: int, code: string, name: string, balance: float}>,
     *     liabilities: array<int, array{account_id: int, code: string, name: string, balance: float}>,
     *     equity: array<int, array{account_id: int, code: string, name: string, balance: float}>,
     *     total_assets: float,
     *     total_liabilities: float,
     *     total_equity: float,
     *     is_balanced: bool,
     * }
     */
    public function balanceSheet(string $asOf): array
    {
        $lines = $this->journals->postedTotalsWithAccounts(null, $asOf);

        $byType = $this->cumulativeBalancesByType($lines);

        $assets = $byType->get(AccountType::Asset->value, collect())->values()->all();
        $liabilities = $byType->get(AccountType::Liability->value, collect())->values()->all();
        $equity = $byType->get(AccountType::Equity->value, collect())->values()->all();

        $equity = $this->withNetIncomeToDate($equity, $asOf);

        $totalAssets = round(array_sum(array_column($assets, 'balance')), 2);
        $totalLiabilities = round(array_sum(array_column($liabilities, 'balance')), 2);
        $totalEquity = round(array_sum(array_column($equity, 'balance')), 2);

        return [
            'as_of' => $asOf,
            'assets' => $assets,
            'liabilities' => $liabilities,
            'equity' => $equity,
            'total_assets' => $totalAssets,
            'total_liabilities' => $totalLiabilities,
            'total_equity' => $totalEquity,
            'is_balanced' => abs($totalAssets - ($totalLiabilities + $totalEquity)) < 0.005,
        ];
    }

    /**
     * Same Assets/Liabilities/Equity figures as balanceSheet(), but broken
     * out across several columns instead of a single as-of date — one
     * column per calendar month or quarter touched by [$from, $to], each
     * evaluated cumulatively through that column's end date (unlike
     * profitAndLossGrouped()'s columns, these are running balances, not
     * period flow). Cost-center grouping isn't offered here: equity isn't
     * cost-center-scoped, so Assets = Liabilities + Equity wouldn't hold
     * per column.
     *
     * @return array{
     *     from: string, to: string, group_by: string,
     *     columns: array<int, array{key: string, label: string}>,
     *     assets: array<int, array{account_id: int, code: string, name: string, amounts: array<string, float>, total: float}>,
     *     liabilities: array<int, array{account_id: int, code: string, name: string, amounts: array<string, float>, total: float}>,
     *     equity: array<int, array{account_id: int, code: string, name: string, amounts: array<string, float>, total: float}>,
     *     total_assets: array{amounts: array<string, float>, total: float},
     *     total_liabilities: array{amounts: array<string, float>, total: float},
     *     total_equity: array{amounts: array<string, float>, total: float},
     *     liabilities_plus_equity: array{amounts: array<string, float>, total: float},
     *     is_balanced: bool,
     * }
     */
    public function balanceSheetGrouped(string $from, string $to, string $groupBy): array
    {
        $columns = match ($groupBy) {
            'month' => $this->monthColumns($from, $to),
            'quarter' => $this->quarterColumns($from, $to),
            default => throw new \InvalidArgumentException("Unsupported group_by [{$groupBy}]."),
        };

        $assetsByAccount = [];
        $liabilitiesByAccount = [];
        $equityByAccount = [];
        $totalAssets = [];
        $totalLiabilities = [];
        $totalEquity = [];

        foreach ($columns as $column) {
            $asOf = $column['to'];
            $byType = $this->cumulativeBalancesByType($this->journals->postedTotalsWithAccounts(null, $asOf));

            $assets = $byType->get(AccountType::Asset->value, collect())->values()->all();
            $liabilities = $byType->get(AccountType::Liability->value, collect())->values()->all();
            $equity = $this->withNetIncomeToDate($byType->get(AccountType::Equity->value, collect())->values()->all(), $asOf);

            foreach ($assets as $row) {
                $assetsByAccount[$row['account_id']] ??= ['account_id' => $row['account_id'], 'code' => $row['code'], 'name' => $row['name'], 'amounts' => []];
                $assetsByAccount[$row['account_id']]['amounts'][$column['key']] = $row['balance'];
            }
            foreach ($liabilities as $row) {
                $liabilitiesByAccount[$row['account_id']] ??= ['account_id' => $row['account_id'], 'code' => $row['code'], 'name' => $row['name'], 'amounts' => []];
                $liabilitiesByAccount[$row['account_id']]['amounts'][$column['key']] = $row['balance'];
            }
            foreach ($equity as $row) {
                $equityByAccount[$row['account_id']] ??= ['account_id' => $row['account_id'], 'code' => $row['code'], 'name' => $row['name'], 'amounts' => []];
                $equityByAccount[$row['account_id']]['amounts'][$column['key']] = $row['balance'];
            }

            $totalAssets[$column['key']] = round(array_sum(array_column($assets, 'balance')), 2);
            $totalLiabilities[$column['key']] = round(array_sum(array_column($liabilities, 'balance')), 2);
            $totalEquity[$column['key']] = round(array_sum(array_column($equity, 'balance')), 2);
        }

        $columnKeys = array_column($columns, 'key');
        $assetsRows = $this->finalizeGroupedRows($assetsByAccount, $columnKeys);
        $liabilitiesRows = $this->finalizeGroupedRows($liabilitiesByAccount, $columnKeys);
        $equityRows = $this->finalizeGroupedRows($equityByAccount, $columnKeys);

        $totalAssetsRow = $this->groupedTotalsRow($totalAssets, $columnKeys);
        $totalLiabilitiesRow = $this->groupedTotalsRow($totalLiabilities, $columnKeys);
        $totalEquityRow = $this->groupedTotalsRow($totalEquity, $columnKeys);

        $liabilitiesPlusEquity = [];
        $isBalanced = true;
        foreach ($columnKeys as $key) {
            $liabilitiesPlusEquity[$key] = round($totalLiabilitiesRow['amounts'][$key] + $totalEquityRow['amounts'][$key], 2);

            if (abs($totalAssetsRow['amounts'][$key] - $liabilitiesPlusEquity[$key]) >= 0.005) {
                $isBalanced = false;
            }
        }

        return [
            'from' => $from,
            'to' => $to,
            'group_by' => $groupBy,
            'columns' => array_map(fn ($c) => ['key' => $c['key'], 'label' => $c['label'], 'from' => null, 'to' => $c['to'], 'cost_center_id' => null], $columns),
            'assets' => $assetsRows,
            'liabilities' => $liabilitiesRows,
            'equity' => $equityRows,
            'total_assets' => $totalAssetsRow,
            'total_liabilities' => $totalLiabilitiesRow,
            'total_equity' => $totalEquityRow,
            'liabilities_plus_equity' => ['amounts' => $liabilitiesPlusEquity, 'total' => round(array_sum($liabilitiesPlusEquity), 2)],
            'is_balanced' => $isBalanced,
        ];
    }

    /**
     * Cash generated/used across operating, investing, and financing
     * activities for a period, indirect method — starts from net income
     * and reconciles it to the actual change in cash by walking every
     * other balance-sheet account's change over the period.
     *
     * "Cash" means accounts backing one of the tenant's bank accounts
     * (BankAccount::account_id) — the one place this system already
     * records which GL accounts represent cash. An asset account never
     * wired up as a bank account (e.g. petty cash tracked manually) won't
     * be picked up here.
     *
     * Every other Asset/Liability account's balance change is treated as
     * an operating working-capital movement, *except* accounts a
     * FixedAsset points to: its asset_account_id's change is Investing
     * (purchases/disposals), and its accumulated_depreciation_account_id
     * is left out entirely, since its only mover — posted depreciation —
     * is already added back via the "adjustments" line below in the same
     * amount, so including both would double-count it. Equity account
     * changes (other than the derived 3100/3200 net-income rows, already
     * the starting point) are Financing — owner contributions/draws.
     *
     * @return array{
     *     from: string, to: string,
     *     operating: array{
     *         net_income: float,
     *         adjustments: array<int, array{account_id: int, code: string, name: string, amount: float}>,
     *         working_capital: array<int, array{account_id: int, code: string, name: string, amount: float}>,
     *         total: float,
     *     },
     *     investing: array{rows: array<int, array{account_id: int, code: string, name: string, amount: float}>, total: float},
     *     financing: array{rows: array<int, array{account_id: int, code: string, name: string, amount: float}>, total: float},
     *     beginning_cash: float,
     *     ending_cash: float,
     *     net_change_in_cash: float,
     *     is_reconciled: bool,
     * }
     */
    public function cashFlow(string $from, string $to): array
    {
        $periodStart = Carbon::parse($from)->subDay()->toDateString();

        $startBalances = $this->balancesAsOf($periodStart);
        $endBalances = $this->balancesAsOf($to);

        $cashAccountIds = $this->bankAccounts->all()->pluck('account_id')->unique()->filter()->values()->all();

        $fixedAssets = $this->fixedAssets->all();
        $investingAccountIds = $fixedAssets->pluck('asset_account_id')->unique()->filter()->values()->all();
        $excludedAccountIds = $fixedAssets->pluck('accumulated_depreciation_account_id')->unique()->filter()->values()->all();
        $depreciationAccountIds = $fixedAssets->pluck('depreciation_account_id')->unique()->filter()->values()->all();

        $netIncomeCodes = [self::NET_INCOME_CODE, self::RETAINED_EARNINGS_CODE];

        $workingCapital = [];
        $investingRows = [];
        $financingRows = [];

        $accountIds = $startBalances->keys()->merge($endBalances->keys())->unique();

        foreach ($accountIds as $accountId) {
            if (in_array($accountId, $cashAccountIds, true) || in_array($accountId, $excludedAccountIds, true)) {
                continue;
            }

            $startBalance = $startBalances->get($accountId)['balance'] ?? 0.0;
            $endRow = $endBalances->get($accountId) ?? $startBalances->get($accountId);
            $delta = round(($endBalances->get($accountId)['balance'] ?? 0.0) - $startBalance, 2);

            if ($delta === 0.0) {
                continue;
            }

            $account = $endRow['account'];

            if (in_array($accountId, $investingAccountIds, true)) {
                $investingRows[] = $this->cashFlowRow($account, -$delta);

                continue;
            }

            if ($account->type === AccountType::Asset) {
                $workingCapital[] = $this->cashFlowRow($account, -$delta);

                continue;
            }

            if ($account->type === AccountType::Liability) {
                $workingCapital[] = $this->cashFlowRow($account, $delta);

                continue;
            }

            if ($account->type === AccountType::Equity && ! in_array($account->code, $netIncomeCodes, true)) {
                $financingRows[] = $this->cashFlowRow($account, $delta);
            }
        }

        usort($workingCapital, fn ($a, $b) => $a['code'] <=> $b['code']);
        usort($investingRows, fn ($a, $b) => $a['code'] <=> $b['code']);
        usort($financingRows, fn ($a, $b) => $a['code'] <=> $b['code']);

        $depreciation = round(
            (float) $this->journals->postedTotalsWithAccounts($from, $to)
                ->filter(fn ($line) => in_array($line->account_id, $depreciationAccountIds, true))
                ->sum('debit'),
            2,
        );

        $adjustments = $depreciation !== 0.0
            ? [['account_id' => 0, 'code' => '', 'name' => 'Depreciation and amortization', 'amount' => $depreciation]]
            : [];

        $netIncome = $this->netIncomeBetween($from, $to);

        $operatingTotal = round(
            $netIncome + $depreciation + array_sum(array_column($workingCapital, 'amount')),
            2,
        );
        $investingTotal = round(array_sum(array_column($investingRows, 'amount')), 2);
        $financingTotal = round(array_sum(array_column($financingRows, 'amount')), 2);

        $netChangeInCash = round($operatingTotal + $investingTotal + $financingTotal, 2);

        $beginningCash = round(array_sum(array_map(
            fn ($id) => $startBalances->get($id)['balance'] ?? 0.0,
            $cashAccountIds,
        )), 2);
        $endingCash = round(array_sum(array_map(
            fn ($id) => $endBalances->get($id)['balance'] ?? 0.0,
            $cashAccountIds,
        )), 2);

        return [
            'from' => $from,
            'to' => $to,
            'operating' => [
                'net_income' => $netIncome,
                'adjustments' => $adjustments,
                'working_capital' => $workingCapital,
                'total' => $operatingTotal,
            ],
            'investing' => ['rows' => $investingRows, 'total' => $investingTotal],
            'financing' => ['rows' => $financingRows, 'total' => $financingTotal],
            'beginning_cash' => $beginningCash,
            'ending_cash' => $endingCash,
            'net_change_in_cash' => $netChangeInCash,
            'is_reconciled' => abs($netChangeInCash - round($endingCash - $beginningCash, 2)) < 0.005,
        ];
    }

    /**
     * @return array{account_id: int, code: string, name: string, amount: float}
     */
    private function cashFlowRow(Account $account, float $amount): array
    {
        return [
            'account_id' => $account->id,
            'code' => $account->code,
            'name' => $account->name,
            'amount' => round($amount, 2),
        ];
    }

    /**
     * Groups posted lines in a date range by account type, summing each
     * account's natural-direction net (credit-debit for revenue,
     * debit-credit for expense) — a period total, not a running balance.
     *
     * $costCenterFilter narrows to one center's lines when an int, to
     * lines with no center at all when 'unassigned', or applies no filter
     * when null.
     *
     * @param  AccountType[]  $types
     * @return Collection<string, Collection<int, array{account_id: int, code: string, name: string, current: float}>>
     */
    private function flowBalancesByType(string $from, string $to, array $types, int|string|null $costCenterFilter = null, ?Collection $prefetchedLines = null): Collection
    {
        $lines = ($prefetchedLines ?? $this->journals->postedTotalsWithAccounts($from, $to))
            ->filter(fn ($line) => in_array($line->account->type, $types, true));

        if ($costCenterFilter === 'unassigned') {
            $lines = $lines->filter(fn ($line) => $line->cost_center_id === null);
        } elseif ($costCenterFilter !== null) {
            $lines = $lines->filter(fn ($line) => $line->cost_center_id === $costCenterFilter);
        }

        return $lines->groupBy(fn ($line) => $line->account->type->value)
            ->map(function ($typeLines) {
                return $typeLines->groupBy('account_id')->map(function ($accountLines) {
                    $account = $accountLines->first()->account;
                    $isRevenue = $account->type === AccountType::Revenue;
                    $net = $isRevenue
                        ? (float) $accountLines->sum('credit') - (float) $accountLines->sum('debit')
                        : (float) $accountLines->sum('debit') - (float) $accountLines->sum('credit');

                    return [
                        'account_id' => $account->id,
                        'code' => $account->code,
                        'name' => $account->name,
                        'current' => round($net, 2),
                    ];
                })->filter(fn ($row) => $row['current'] !== 0.0);
            });
    }

    /**
     * Groups posted lines (already filtered to a date range by the
     * caller) by account type, summing each account's balance in its
     * *type's* normal-balance direction — deliberately not the account's
     * own normal_balance, so a contra account (e.g. Accumulated
     * Depreciation: type Asset, but credit-normal) comes out negative and
     * correctly reduces its type's total instead of inflating it. Other
     * reports (trial balance, general ledger) still use the account's own
     * normal_balance, since a ledger card should show that account's
     * natural balance positive — only this balance-sheet total needs
     * type-uniform signing for Assets = Liabilities + Equity to hold.
     *
     * @return Collection<string, Collection<int, array{account_id: int, code: string, name: string, balance: float}>>
     */
    private function cumulativeBalancesByType(Collection $lines): Collection
    {
        $balanceSheetTypes = [AccountType::Asset, AccountType::Liability, AccountType::Equity];

        return $lines
            ->filter(fn ($line) => in_array($line->account->type, $balanceSheetTypes, true))
            ->groupBy(fn ($line) => $line->account->type->value)
            ->map(function ($typeLines) {
                return $typeLines->groupBy('account_id')->map(function ($accountLines) {
                    $account = $accountLines->first()->account;
                    $net = $account->type->isDebitNormal()
                        ? (float) $accountLines->sum('debit') - (float) $accountLines->sum('credit')
                        : (float) $accountLines->sum('credit') - (float) $accountLines->sum('debit');

                    return [
                        'account_id' => $account->id,
                        'code' => $account->code,
                        'name' => $account->name,
                        'balance' => round($net, 2),
                    ];
                })->filter(fn ($row) => $row['balance'] !== 0.0)->sortBy('code');
            });
    }

    /**
     * Unions current + prior rows by account_id so a P&L section shows
     * every account active in either period, zero-filled on the side
     * where it had no activity.
     *
     * @return array<int, array{account_id: int, code: string, name: string, current: float, prior: float}>
     */
    private function mergeComparativeRows(Collection $current, Collection $prior): array
    {
        $accountIds = $current->pluck('account_id')->merge($prior->pluck('account_id'))->unique();

        return $accountIds->map(function ($accountId) use ($current, $prior) {
            $currentRow = $current->firstWhere('account_id', $accountId);
            $priorRow = $prior->firstWhere('account_id', $accountId);
            $base = $currentRow ?? $priorRow;

            return [
                'account_id' => $base['account_id'],
                'code' => $base['code'],
                'name' => $base['name'],
                'current' => $currentRow['current'] ?? 0.0,
                'prior' => $priorRow['current'] ?? 0.0,
            ];
        })->sortBy('code')->values()->all();
    }

    /**
     * Budget vs actual per active cost center, for a period. "Spent" is
     * expense-type activity tagged to the center (what a budget tracks);
     * "revenue" is included too so profit centers show their net
     * contribution, not just spend. Centers with no tagged activity in
     * the period still appear, at zero.
     *
     * @return array<int, array{
     *     cost_center_id: int, name: string, type: string, budget: ?float,
     *     spent: float, revenue: float, net: float, utilization_percent: ?float,
     * }>
     */
    public function costCenterSummary(?string $from = null, ?string $to = null): array
    {
        $centers = $this->costCenters->all();

        $actuals = $this->journals->postedTotalsWithAccounts($from, $to)
            ->filter(fn ($line) => $line->cost_center_id !== null)
            ->groupBy('cost_center_id')
            ->map(fn ($lines) => [
                'spent' => round(
                    (float) $lines->filter(fn ($line) => $line->account->type === AccountType::Expense)
                        ->sum(fn ($line) => (float) $line->debit - (float) $line->credit),
                    2,
                ),
                'revenue' => round(
                    (float) $lines->filter(fn ($line) => $line->account->type === AccountType::Revenue)
                        ->sum(fn ($line) => (float) $line->credit - (float) $line->debit),
                    2,
                ),
            ]);

        return $centers->map(function ($center) use ($actuals) {
            $actual = $actuals->get($center->id, ['spent' => 0.0, 'revenue' => 0.0]);
            $budget = $center->budget !== null ? (float) $center->budget : null;

            return [
                'cost_center_id' => $center->id,
                'name' => $center->name,
                'type' => $center->type->value,
                'budget' => $budget,
                'spent' => $actual['spent'],
                'revenue' => $actual['revenue'],
                'net' => round($actual['revenue'] - $actual['spent'], 2),
                'utilization_percent' => ($budget && $budget > 0) ? round(($actual['spent'] / $budget) * 100, 1) : null,
            ];
        })->values()->all();
    }

    /**
     * Output VAT (from posted invoices, less credit notes dated in the
     * period) less input VAT (from approved/paid bills) — net VAT payable to
     * the authority.
     *
     * Unlike every other report here, this reads invoice_lines/bill_lines
     * directly rather than scanning journal_lines for a designated "tax"
     * account. There's no tenant-level "default VAT account" setting yet
     * (each invoice/bill picks its own tax_payable/tax_receivable
     * account), so there's no single account to reliably scan in the GL.
     * The figures still match what actually posted, since send()/
     * approve() compute tax the same way — this is a reporting
     * convenience, not a second source of truth. Revisit once a Settings
     * module adds one designated VAT account per direction.
     *
     * @return array{
     *     from: string, to: string,
     *     sales_subtotal: float, output_vat: float,
     *     purchases_subtotal: float, input_vat: float,
     *     net_vat_payable: float,
     * }
     */
    public function vatReturn(string $from, string $to): array
    {
        $invoices = $this->invoices->postedBetween($from, $to);
        $bills = $this->bills->postedBetween($from, $to);

        $salesSubtotal = round($invoices->sum(fn ($invoice) => $invoice->subtotal() * (float) $invoice->exchange_rate), 2);
        $outputVat = round($invoices->sum(fn ($invoice) => $invoice->totalTax() * (float) $invoice->exchange_rate), 2);

        $creditNotes = $this->creditNotes->issuedBetween($from, $to);
        $salesSubtotal = round($salesSubtotal - (float) $creditNotes->sum('base_subtotal'), 2);
        $outputVat = round($outputVat - (float) $creditNotes->sum('base_tax'), 2);

        $purchasesSubtotal = round($bills->sum(fn ($bill) => $bill->subtotal()), 2);
        $inputVat = round($bills->sum(fn ($bill) => $bill->totalTax()), 2);

        return [
            'from' => $from,
            'to' => $to,
            'sales_subtotal' => $salesSubtotal,
            'output_vat' => $outputVat,
            'purchases_subtotal' => $purchasesSubtotal,
            'input_vat' => $inputVat,
            'net_vat_payable' => round($outputVat - $inputVat, 2),
        ];
    }

    /**
     * How much each client owes, bucketed by how overdue it is — full
     * amount only, no partial payments (invoices are full-payment-only
     * today, see InvoiceService::recordPayment()). Amounts are in base
     * currency at each invoice's *currently booked* rate ({@see
     * Invoice::bookedExchangeRate()}), so a revalued invoice ages at its
     * revalued value, not its original booking.
     *
     * Reads Invoice rows directly rather than scanning journal_lines —
     * same reasoning as vatReturn(): aging buckets need each invoice's own
     * due_date, which journal_lines don't carry.
     *
     * @return array{
     *     as_of: string,
     *     base_currency: string,
     *     rows: array<int, array{id: int, name: string, current: float, days_1_30: float, days_31_60: float, days_61_90: float, days_90_plus: float, total: float}>,
     *     totals: array{current: float, days_1_30: float, days_31_60: float, days_61_90: float, days_90_plus: float, total: float},
     * }
     */
    public function arAging(string $asOf): array
    {
        return $this->buildAging(
            $this->invoices->outstanding(),
            $asOf,
            fn ($invoice) => $invoice->client_id,
            fn ($invoice) => $invoice->client->name,
            fn ($invoice) => $invoice->due_date->toDateString(),
            fn ($invoice) => round($invoice->netTotal() * $invoice->bookedExchangeRate(), 2),
        );
    }

    /**
     * How much is owed to each vendor, bucketed the same way as
     * arAging() — bills are base-currency only, so no rate conversion.
     *
     * @return array{
     *     as_of: string,
     *     base_currency: string,
     *     rows: array<int, array{id: int, name: string, current: float, days_1_30: float, days_31_60: float, days_61_90: float, days_90_plus: float, total: float}>,
     *     totals: array{current: float, days_1_30: float, days_31_60: float, days_61_90: float, days_90_plus: float, total: float},
     * }
     */
    public function apAging(string $asOf): array
    {
        return $this->buildAging(
            $this->bills->outstanding(),
            $asOf,
            fn ($bill) => $bill->vendor_id,
            fn ($bill) => $bill->vendor->name,
            fn ($bill) => $bill->due_date->toDateString(),
            fn ($bill) => $bill->balanceDue(),
        );
    }

    /**
     * @param  Collection<int, mixed>  $records
     */
    private function buildAging(
        Collection $records,
        string $asOf,
        Closure $groupId,
        Closure $groupName,
        Closure $dueDate,
        Closure $amount,
    ): array {
        $bucketKeys = ['current', 'days_1_30', 'days_31_60', 'days_61_90', 'days_90_plus'];
        $asOfDate = Carbon::parse($asOf);

        $rows = $records
            ->groupBy($groupId)
            ->map(function ($group, $id) use ($groupName, $dueDate, $amount, $asOfDate, $bucketKeys) {
                $buckets = array_fill_keys($bucketKeys, 0.0);

                foreach ($group as $record) {
                    // diffInDays from due date -> as-of date, signed: positive
                    // means as-of is after the due date, i.e. overdue by that
                    // many days; negative/zero means not yet due.
                    $daysOverdue = Carbon::parse($dueDate($record))->diffInDays($asOfDate, false);
                    $bucket = match (true) {
                        $daysOverdue <= 0 => 'current',
                        $daysOverdue <= 30 => 'days_1_30',
                        $daysOverdue <= 60 => 'days_31_60',
                        $daysOverdue <= 90 => 'days_61_90',
                        default => 'days_90_plus',
                    };
                    $buckets[$bucket] += $amount($record);
                }

                foreach ($buckets as $key => $value) {
                    $buckets[$key] = round($value, 2);
                }

                return [
                    'id' => (int) $id,
                    'name' => $groupName($group->first()),
                    ...$buckets,
                    'total' => round(array_sum($buckets), 2),
                ];
            })
            ->sortByDesc('total')
            ->values()
            ->all();

        $totals = array_fill_keys([...$bucketKeys, 'total'], 0.0);
        foreach ($rows as $row) {
            foreach ($totals as $key => $value) {
                $totals[$key] = round($value + $row[$key], 2);
            }
        }

        return [
            'as_of' => $asOf,
            'base_currency' => strtoupper(auth()->user()->tenant->base_currency ?? 'EGP'),
            'rows' => $rows,
            'totals' => $totals,
        ];
    }
}
