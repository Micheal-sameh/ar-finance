<?php

namespace App\Http\Requests\Journals;

use App\DTOs\CreateJournalEntryData;
use App\Enums\AccountType;
use App\Enums\CostCenterType;
use App\Enums\JournalSourceType;
use App\Models\Account;
use App\Models\CostCenter;
use App\Rules\ExistsInTenant;
use App\Services\ReceiptBookService;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Validation\Validator;

class StoreJournalEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('journals.create');
    }

    public function rules(): array
    {
        return [
            'date' => ['required', 'date'],
            'description' => ['required', 'string', 'max:255'],
            'reference' => ['nullable', 'string', 'max:255'],
            'receipt_number' => ['nullable', 'string', 'max:50'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.account_id' => ['required', new ExistsInTenant('accounts')],
            'lines.*.debit' => ['required', 'numeric', 'min:0'],
            'lines.*.credit' => ['required', 'numeric', 'min:0'],
            'lines.*.exchange_rate' => ['nullable', 'numeric', 'gt:0'],
            'lines.*.cost_center_id' => ['nullable', new ExistsInTenant('cost_centers')],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            foreach ((array) $this->input('lines', []) as $index => $line) {
                $hasAmount = (float) ($line['debit'] ?? 0) > 0 || (float) ($line['credit'] ?? 0) > 0;

                if ($hasAmount && empty($line['cost_center_id'])) {
                    $validator->errors()->add("lines.{$index}.cost_center_id", 'The cost center field is required.');
                }
            }

            $receiptNumber = trim((string) $this->input('receipt_number', ''));

            if ($receiptNumber !== '' && $problem = app(ReceiptBookService::class)->receiptNumberProblem($receiptNumber, app(TenantContext::class)->id())) {
                $validator->errors()->add('receipt_number', $problem);
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $lines = (array) $this->input('lines', []);
            $accountTypes = $this->accountTypes($lines);
            $centerTypes = CostCenter::query()
                ->whereIn('id', collect($lines)->pluck('cost_center_id')->filter())
                ->pluck('type', 'id');

            $currencies = $this->accountCurrencies($lines);

            foreach ($lines as $index => $line) {
                if (($currencies[$line['account_id']] ?? $this->baseCurrency()) !== $this->baseCurrency() && empty($line['exchange_rate'])) {
                    $validator->errors()->add("lines.{$index}.exchange_rate", "Enter the exchange rate for this {$currencies[$line['account_id']]} account.");
                }

                $requiredCenterType = $this->requiredCenterType($accountTypes[$line['account_id']] ?? null);

                if ($requiredCenterType !== null && ($centerTypes[$line['cost_center_id']] ?? null) !== $requiredCenterType) {
                    $validator->errors()->add(
                        "lines.{$index}.cost_center_id",
                        $requiredCenterType === CostCenterType::Profit
                            ? 'Revenue accounts require a profit center.'
                            : 'Cost accounts require a cost center.',
                    );
                }
            }
        });
    }

    public function toDto(): CreateJournalEntryData
    {
        $data = $this->validated();
        $data['source_type'] = JournalSourceType::Manual->value;
        $data['created_by'] = $this->user()->id;
        $data['lines'] = $this->inBaseCurrency($data['lines']);

        return CreateJournalEntryData::fromArray($data);
    }

    /**
     * Amounts on a foreign-currency account are typed in that currency.
     * The currency always comes from the account, never from the request.
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<int, array<string, mixed>>
     */
    private function inBaseCurrency(array $lines): array
    {
        $currencies = $this->accountCurrencies($lines);

        return array_map(function (array $line) use ($currencies) {
            $currency = $currencies[$line['account_id']] ?? $this->baseCurrency();

            if ($currency === $this->baseCurrency()) {
                unset($line['exchange_rate']);

                return $line;
            }

            $rate = (float) $line['exchange_rate'];

            return [
                ...$line,
                'debit' => round((float) $line['debit'] * $rate, 2),
                'credit' => round((float) $line['credit'] * $rate, 2),
                'currency' => $currency,
                'foreign_amount' => round((float) $line['debit'] + (float) $line['credit'], 2),
            ];
        }, $lines);
    }

    private function baseCurrency(): string
    {
        return app(TenantContext::class)->tenant()?->base_currency ?? 'EGP';
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return Collection<int|string, string>
     */
    private function accountCurrencies(array $lines): Collection
    {
        return Account::query()
            ->whereIn('id', collect($lines)->pluck('account_id')->filter())
            ->pluck('currency', 'id');
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return Collection<int|string, AccountType>
     */
    private function accountTypes(array $lines): Collection
    {
        return Account::query()
            ->whereIn('id', collect($lines)->pluck('account_id')->filter())
            ->pluck('type', 'id');
    }

    private function requiredCenterType(?AccountType $type): ?CostCenterType
    {
        return match ($type) {
            AccountType::Revenue => CostCenterType::Profit,
            AccountType::Expense => CostCenterType::Cost,
            default => null,
        };
    }
}
