<?php

namespace App\Models\Concerns;

trait LocksForUpdate
{
    /**
     * Re-reads this record under a row lock, so a status check made next
     * cannot be overtaken by another request. Call it first thing inside
     * the transaction that writes.
     */
    public function lockAndRefresh(): static
    {
        $current = $this->newQueryWithoutScopes()->lockForUpdate()->findOrFail($this->getKey());

        return $this->setRawAttributes($current->getAttributes(), true);
    }
}
