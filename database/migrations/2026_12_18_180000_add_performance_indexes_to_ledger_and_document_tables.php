<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Index definitions per table: [columns, index name].
     *
     * @return array<string, array<int, array{0: array<int, string>, 1: string}>>
     */
    private function indexes(): array
    {
        return [
            'journal_entries' => [
                [['tenant_id', 'posted_at', 'date'], 'je_tenant_posted_date_idx'],
                [['tenant_id', 'source_type', 'date'], 'je_tenant_source_date_idx'],
                [['tenant_id', 'created_by'], 'je_tenant_creator_idx'],
            ],
            'journal_lines' => [
                [['journal_entry_id', 'account_id', 'cost_center_id'], 'jl_entry_account_cc_idx'],
                [['account_id', 'journal_entry_id'], 'jl_account_entry_idx'],
            ],
            'invoices' => [
                [['tenant_id', 'status', 'due_date'], 'inv_tenant_status_due_idx'],
                [['tenant_id', 'issue_date'], 'inv_tenant_issue_idx'],
            ],
            'bills' => [
                [['tenant_id', 'status', 'due_date'], 'bills_tenant_status_due_idx'],
                [['tenant_id', 'bill_date'], 'bills_tenant_bill_date_idx'],
            ],
            'expenses' => [
                [['tenant_id', 'status', 'date'], 'exp_tenant_status_date_idx'],
            ],
            'bookings' => [
                [['tenant_id', 'starts_at'], 'bookings_tenant_starts_idx'],
            ],
            'audit_logs' => [
                [['tenant_id', 'created_at'], 'audit_tenant_created_idx'],
            ],
            'journal_imports' => [
                [['tenant_id', 'user_id', 'status'], 'ji_tenant_user_status_idx'],
            ],
        ];
    }

    public function up(): void
    {
        foreach ($this->indexes() as $table => $indexes) {
            Schema::table($table, function (Blueprint $blueprint) use ($indexes) {
                foreach ($indexes as [$columns, $name]) {
                    $blueprint->index($columns, $name);
                }
            });
        }
    }

    public function down(): void
    {
        foreach ($this->indexes() as $table => $indexes) {
            Schema::table($table, function (Blueprint $blueprint) use ($indexes) {
                foreach ($indexes as [, $name]) {
                    $blueprint->dropIndex($name);
                }
            });
        }
    }
};
