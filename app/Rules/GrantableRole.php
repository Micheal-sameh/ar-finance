<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Auth;

/**
 * Both platform roles reach every tenant, so only platform users may grant
 * them. Platform Admin is stricter still: only a Platform Admin can grant it,
 * so a Portal Manager can never escalate anyone to it.
 */
class GrantableRole implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === 'Platform Admin' && ! Auth::user()->hasRole('Platform Admin')) {
            $fail('Only a Platform Admin can grant the Platform Admin role.');
        }

        if ($value === 'Portal Manager' && ! Auth::user()->isPlatformAdmin()) {
            $fail('Only a Platform Admin or Portal Manager can grant the Portal Manager role.');
        }
    }
}
