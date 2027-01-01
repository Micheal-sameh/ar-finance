<?php

namespace App\Support\Excel;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The starter workbook for the journal entries import: the columns
 * JournalService::import() understands, one obviously fake balanced
 * example entry (greyed out) and an Instructions sheet.
 */
class JournalImportTemplate
{
    public static function download(): StreamedResponse
    {
        $writer = new Xlsx(self::build());

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, 'journal-entries-import-template.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private static function build(): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Journals');

        $sheet->fromArray(['entry', 'date', 'description', 'reference', 'account_code', 'debit', 'credit', 'cost_center', 'line_description', 'exchange_rate'], null, 'A1');
        $sheet->getStyle('A1:J1')->getFont()->setBold(true);

        $sheet->fromArray([
            ['EX-1', '2026-01-31', 'Example entry (replace or delete)', 'REF-001', '1000', 100, '', 'General', 'Example debit line'],
            ['EX-1', '2026-01-31', 'Example entry (replace or delete)', 'REF-001', '2000', '', 100, 'General', 'Example credit line'],
        ], null, 'A2');
        $sheet->getStyle('A2:I3')->getFont()->setItalic(true)->getColor()->setRGB('9CA3AF');

        $sheet->getStyle('A2:A1000')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        $sheet->getStyle('E2:E1000')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        $sheet->getStyle('B2:B1000')->getNumberFormat()->setFormatCode('yyyy-mm-dd');

        foreach (range('A', 'J') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        $notes = $spreadsheet->createSheet();
        $notes->setTitle('Instructions');
        $notes->fromArray([
            ['Column', 'Required', 'Notes'],
            ['entry', 'Yes', 'Any label. Rows with the same entry value are the lines of ONE journal entry.'],
            ['date', 'Yes', 'yyyy-mm-dd. Must be the same on every row of an entry.'],
            ['description', 'Yes', 'Must be the same on every row of an entry.'],
            ['reference', 'No', 'Must be the same on every row of an entry.'],
            ['account_code', 'Yes', 'Code of an active, non-parent account.'],
            ['debit', 'Yes*', 'A number. Each line needs either a debit or a credit, not both.'],
            ['credit', 'Yes*', 'A number. Each entry must balance: total debits = total credits.'],
            ['cost_center', 'Yes', 'Name of an active center. Revenue accounts need a profit center, expense accounts a cost center.'],
            ['line_description', 'No', 'A note for this line.'],
            ['exchange_rate', 'Foreign accounts', 'Only for an account held in another currency (for example USD): debit/credit are in that currency, and this is how much one unit is worth in your base currency. The entry must balance after conversion.'],
            ['', '', ''],
            ['Delete the grey example rows on the Journals sheet before importing. If any entry is invalid, nothing is posted.', '', ''],
        ], null, 'A1');
        $notes->getStyle('A1:C1')->getFont()->setBold(true);

        foreach (range('A', 'C') as $column) {
            $notes->getColumnDimension($column)->setAutoSize(true);
        }

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }
}
