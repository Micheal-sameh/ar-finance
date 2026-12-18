<?php

namespace App\Modules\Treasury\Services;

use App\Enums\AccountType;
use App\Enums\GlMappingRole;
use App\Models\Account;
use App\Models\GlMapping;
use App\Models\Tenant;
use App\Repositories\Contracts\AccountRepositoryInterface;
use RuntimeException;

/**
 * Makes sure a tenant has the ledger accounts the treasury posts to, and
 * that its GL mapping points at them. Safe to run again and again: a role
 * that is already mapped is left alone, an account that already exists (by
 * name) is mapped instead of duplicated, and only what is missing is created.
 *
 * Works on the tenant it is given, whoever is logged in — it never relies on
 * the current tenant context.
 */
class TreasuryAccountProvisioner
{
    public function __construct(private readonly AccountRepositoryInterface $accounts) {}

    /**
     * What each role needs: the account to create when nothing suitable exists.
     *
     * @var array<string, array{name: string, type: AccountType, parent: string}>
     */
    private const DEFINITIONS = [
        'treasury_cash' => ['name' => 'Cash on Hand', 'type' => AccountType::Asset, 'parent' => '1200'],
        'treasury_receivable' => ['name' => 'Due from Treasury', 'type' => AccountType::Asset, 'parent' => '1200'],
        'treasury_payable' => ['name' => 'Due to Treasury', 'type' => AccountType::Liability, 'parent' => '2200'],
        'treasury_held' => ['name' => 'Held for Tenants', 'type' => AccountType::Liability, 'parent' => '2200'],
        'treasury_advances' => ['name' => 'Advances to Tenants', 'type' => AccountType::Asset, 'parent' => '1200'],
        'treasury_safe' => ['name' => 'Treasury Safe', 'type' => AccountType::Asset, 'parent' => '1200'],
    ];

    /**
     * Cash accounts a tenant already maps for other modules — reused as its
     * treasury cash account before a new one is made.
     *
     * @var array<int, GlMappingRole>
     */
    private const EXISTING_CASH_ROLES = [
        GlMappingRole::DonationCashPayment,
        GlMappingRole::BookingCashPayment,
    ];

    /**
     * @return array<int, array{role: string, status: 'mapped'|'linked'|'created', account: string}>
     */
    public function provision(Tenant $tenant): array
    {
        $roles = $tenant->is_treasury
            ? [GlMappingRole::TreasuryHeld, GlMappingRole::TreasuryAdvances]
            : [GlMappingRole::TreasuryCash, GlMappingRole::TreasuryReceivable, GlMappingRole::TreasuryPayable];

        $results = array_map(fn (GlMappingRole $role) => $this->ensureRole($tenant, $role), $roles);

        if ($tenant->is_treasury) {
            $this->ensureAccount($tenant, self::DEFINITIONS['treasury_safe']);
        }

        return $results;
    }

    /**
     * @return array{role: string, status: 'mapped'|'linked'|'created', account: string}
     */
    private function ensureRole(Tenant $tenant, GlMappingRole $role): array
    {
        $mapping = GlMapping::query()->withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('role', $role->value)->first();

        if ($mapping !== null) {
            $account = Account::query()->withoutGlobalScopes()->find($mapping->account_id);

            return ['role' => $role->value, 'status' => 'mapped', 'account' => $account ? "{$account->code} {$account->name}" : '—'];
        }

        $definition = self::DEFINITIONS[$role->value];
        $account = $role === GlMappingRole::TreasuryCash ? $this->existingCashAccount($tenant) : null;
        $account ??= $this->accountNamed($tenant, $definition['name'], $definition['type']);
        $created = false;

        if ($account === null) {
            $account = $this->ensureAccount($tenant, $definition, $created);
        }

        GlMapping::query()->withoutGlobalScopes()->create(['tenant_id' => $tenant->id, 'role' => $role->value, 'account_id' => $account->id]);

        return ['role' => $role->value, 'status' => $created ? 'created' : 'linked', 'account' => "{$account->code} {$account->name}"];
    }

    private function existingCashAccount(Tenant $tenant): ?Account
    {
        foreach (self::EXISTING_CASH_ROLES as $role) {
            $accountId = GlMapping::query()->withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('role', $role->value)->value('account_id');
            $account = $accountId ? Account::query()->withoutGlobalScopes()->find($accountId) : null;

            if ($account !== null && $account->type === AccountType::Asset && $account->is_active && ! $account->children()->exists()) {
                return $account;
            }
        }

        return null;
    }

    private function accountNamed(Tenant $tenant, string $name, AccountType $type): ?Account
    {
        return Account::query()->withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('type', $type->value)
            ->where('is_active', true)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->whereDoesntHave('children')
            ->first();
    }

    /**
     * Finds the account by name or creates it under its usual parent.
     *
     * @param  array{name: string, type: AccountType, parent: string}  $definition
     *
     * @throws RuntimeException
     */
    private function ensureAccount(Tenant $tenant, array $definition, bool &$created = false): Account
    {
        $existing = $this->accountNamed($tenant, $definition['name'], $definition['type']);

        if ($existing !== null) {
            return $existing;
        }

        $created = true;
        $parent = $this->usableParent($tenant, $definition['parent'], $definition['type']);
        $code = $parent !== null ? $this->freeNestedCode($tenant, $definition['parent']) : null;

        if ($code === null) {
            $parent = null;
            $code = $this->freeTopLevelCode($tenant, $definition['parent']);
        }

        return Account::query()->withoutGlobalScopes()->create([
            'tenant_id' => $tenant->id,
            'code' => $code,
            'name' => $definition['name'],
            'type' => $definition['type'],
            'normal_balance' => $definition['type']->defaultNormalBalance(),
            'currency' => strtoupper($tenant->base_currency ?: 'EGP'),
            'parent_id' => $parent?->id,
            'is_active' => true,
            'is_deletable' => false,
        ]);
    }

    /**
     * The parent to nest under — only when it is a grouping account of the
     * right type. A leaf is never turned into a parent if it carries postings
     * or is in use (GL mapping, bank account, payment account): a parent can
     * no longer be posted to, which would break whatever uses it.
     */
    private function usableParent(Tenant $tenant, string $code, AccountType $type): ?Account
    {
        $parent = Account::query()->withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('code', $code)->first();

        if ($parent === null || $parent->type !== $type) {
            return null;
        }

        if ($parent->children()->exists()) {
            return $parent;
        }

        $inUse = $parent->journalLines()->exists()
            || $this->accounts->isLinkedToSetup($parent->id);

        return $inUse ? null : $parent;
    }

    /**
     * Next unused child code following the chart convention (a child of 1200
     * is 1210, 1220, …), or null when the parent has no free slot left.
     */
    private function freeNestedCode(Tenant $tenant, string $parentCode): ?string
    {
        $taken = Account::query()->withoutGlobalScopes()->where('tenant_id', $tenant->id)->pluck('code')->all();

        foreach (range((int) $parentCode + 10, (int) $parentCode + 90, 10) as $candidate) {
            if (! in_array((string) $candidate, $taken, true)) {
                return (string) $candidate;
            }
        }

        return null;
    }

    /**
     * Next unused code in the parent's thousand-section (1900, 1910, … then
     * 1901, 1902, …) for an account that is not nested, so it still lands in
     * the right part of the chart.
     *
     * @throws RuntimeException
     */
    private function freeTopLevelCode(Tenant $tenant, string $parentCode): string
    {
        $taken = Account::query()->withoutGlobalScopes()->where('tenant_id', $tenant->id)->pluck('code')->all();
        $section = (int) floor((int) $parentCode / 1000) * 1000;

        foreach ([...range($section + 900, $section + 990, 10), ...range($section + 901, $section + 999)] as $candidate) {
            if (! in_array((string) $candidate, $taken, true)) {
                return (string) $candidate;
            }
        }

        throw new RuntimeException("No free account code is left in the {$section}s for {$tenant->name}.");
    }
}
