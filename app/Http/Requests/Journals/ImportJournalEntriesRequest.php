<?php

namespace App\Http\Requests\Journals;

use App\Http\Requests\Concerns\ReadsSpreadsheetRows;
use App\Support\TenantContext;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use PhpOffice\PhpSpreadsheet\Shared\Date as SpreadsheetDate;
use Throwable;

/**
 * An uploaded .xlsx/.xls/.csv with one journal LINE per row; rows sharing
 * the same "entry" value form one journal entry. Only structural checks
 * happen here (required columns, parseable date, numeric amounts, exactly
 * one side per line). Accounts, cost centers and balancing need the ledger
 * and are left to JournalService::import().
 */
class ImportJournalEntriesRequest extends FormRequest
{
    use ReadsSpreadsheetRows;

    private const HEADER_ALIASES = [
        'entry' => 'entry',
        'entry_no' => 'entry',
        'entry no' => 'entry',
        'journal' => 'entry',
        'date' => 'date',
        'description' => 'description',
        'reference' => 'reference',
        'account_code' => 'account_code',
        'account code' => 'account_code',
        'account' => 'account_code',
        'code' => 'account_code',
        'debit' => 'debit',
        'credit' => 'credit',
        'cost_center' => 'cost_center',
        'cost center' => 'cost_center',
        'center' => 'cost_center',
        'line_description' => 'line_description',
        'line description' => 'line_description',
        'memo' => 'line_description',
    ];

    /** @var array<int, array{row: int, entry: string, date: string, description: string, reference: ?string, account_code: string, debit: float, credit: float, cost_center: ?string, line_description: ?string}> */
    private array $parsedRows = [];

    public function authorize(): bool
    {
        return $this->user()->can('journals.create');
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:5120'],
            'tenant_id' => [
                Rule::requiredIf(fn () => $this->isChoosingTenant()),
                'nullable',
                Rule::exists('tenants', 'id')->where('is_active', true),
            ],
        ];
    }

    /**
     * Only a Platform Admin in the combined view has to name the service.
     */
    private function isChoosingTenant(): bool
    {
        return app(TenantContext::class)->isViewingAllTenants();
    }

    public function tenantId(): ?int
    {
        return $this->isChoosingTenant() && $this->filled('tenant_id') ? $this->integer('tenant_id') : null;
    }

    public function messages(): array
    {
        return ['tenant_id.required' => 'Choose the service to import into.'];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->has('file')) {
                return;
            }

            $sheetRows = $this->readSheet();

            if ($sheetRows === null) {
                $this->flushMessages($validator);

                return;
            }

            $columns = $this->mapHeader(array_shift($sheetRows), self::HEADER_ALIASES);

            foreach (['entry', 'date', 'description', 'account_code', 'debit', 'credit'] as $required) {
                if (! in_array($required, $columns, true)) {
                    $this->messages[] = "The file must have a \"{$required}\" column.";
                }
            }

            if ($this->messages === []) {
                foreach ($sheetRows as $index => $cells) {
                    $values = $this->rowValues($columns, $cells);

                    if (! $this->isBlankRow($values)) {
                        $this->parseRow($index + 2, $values); // +1 zero-based, +1 header row.
                    }
                }

                if ($this->messages === [] && $this->parsedRows === []) {
                    $this->messages[] = 'No journal lines found to import.';
                }
            }

            $this->flushMessages($validator);
        });
    }

    /**
     * @param  array<string, string>  $values
     */
    private function parseRow(int $rowNumber, array $values): void
    {
        foreach (['entry', 'date', 'description', 'account_code'] as $required) {
            if (($values[$required] ?? '') === '') {
                $this->messages[] = "Row {$rowNumber}: {$required} is required.";

                return;
            }
        }

        $date = $this->parseDate($values['date']);

        if ($date === null) {
            $this->messages[] = "Row {$rowNumber}: \"{$values['date']}\" is not a valid date (use yyyy-mm-dd).";

            return;
        }

        $debit = $this->parseAmount($values['debit'] ?? '');
        $credit = $this->parseAmount($values['credit'] ?? '');

        if ($debit === null || $credit === null || $debit < 0 || $credit < 0) {
            $this->messages[] = "Row {$rowNumber}: debit and credit must be numbers, zero or more.";

            return;
        }

        if (($debit > 0) === ($credit > 0)) {
            $this->messages[] = "Row {$rowNumber}: enter either a debit or a credit amount, not both or neither.";

            return;
        }

        $this->parsedRows[] = [
            'row' => $rowNumber,
            'entry' => $values['entry'],
            'date' => $date,
            'description' => $values['description'],
            'reference' => ($values['reference'] ?? '') !== '' ? $values['reference'] : null,
            'account_code' => $values['account_code'],
            'debit' => $debit,
            'credit' => $credit,
            'cost_center' => ($values['cost_center'] ?? '') !== '' ? $values['cost_center'] : null,
            'line_description' => ($values['line_description'] ?? '') !== '' ? $values['line_description'] : null,
        ];
    }

    /**
     * Cells arrive as display strings ("2026-12-18", "12/18/2026") or, for
     * unformatted date cells, as an Excel serial number.
     */
    private function parseDate(string $input): ?string
    {
        try {
            if (is_numeric($input) && (float) $input > 20000) {
                return SpreadsheetDate::excelToDateTimeObject((float) $input)->format('Y-m-d');
            }

            return Carbon::parse($input)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Blank means 0; thousands separators ("1,234.50") are tolerated.
     */
    private function parseAmount(string $input): ?float
    {
        $input = str_replace(',', '', $input);

        if ($input === '') {
            return 0.0;
        }

        return is_numeric($input) ? round((float) $input, 2) : null;
    }

    /**
     * @return array<int, array{row: int, entry: string, date: string, description: string, reference: ?string, account_code: string, debit: float, credit: float, cost_center: ?string, line_description: ?string}>
     */
    public function rows(): array
    {
        return $this->parsedRows;
    }
}
