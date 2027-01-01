<?php

namespace App\Policies;

use App\Models\Quotation;
use App\Models\User;

/**
 * Quotations follow the invoice permissions.
 */
class QuotationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('invoices.view');
    }

    public function view(User $user, Quotation $quotation): bool
    {
        return $user->can('invoices.view');
    }

    public function create(User $user): bool
    {
        return $user->can('invoices.create');
    }

    public function update(User $user, Quotation $quotation): bool
    {
        return $user->can('invoices.create');
    }
}
