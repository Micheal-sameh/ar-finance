<?php

namespace App\Policies;

use App\Models\CreditNote;
use App\Models\User;

/**
 * Credit notes follow the invoice permissions. Issuing one posts to the
 * ledger, so it needs the same permission as sending an invoice.
 */
class CreditNotePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('invoices.view');
    }

    public function view(User $user, CreditNote $creditNote): bool
    {
        return $user->can('invoices.view');
    }

    public function create(User $user): bool
    {
        return $user->can('invoices.manage');
    }
}
