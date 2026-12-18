<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Modules\Booking\Models\BookableItem;
use App\Support\TenantContext;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ordinary users always have a tenant. A Platform Admin has none of their
 * own, so instead of making them switch into a service first, the tenant is
 * worked out per request: from the record the route is acting on (edit,
 * delete, approve, pay...), or from an explicit `for_tenant` param (create
 * flows — see TenantContext). The rest of the request then runs as that
 * tenant. With neither, there is nothing to act on, so a create page asks
 * which service it is for and anything else bounces to the Platform
 * dashboard.
 */
class EnsureTenantContext
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->tenantContext->isPlatformAdmin()) {
            return $next($request);
        }

        // Treasury decisions are made in the treasury's books, even while the
        // Platform user is switched into some other service.
        $treasuryId = $this->treasuryTenantOfRoute($request);

        if ($treasuryId !== null) {
            return $this->tenantContext->runAs($treasuryId, fn () => $next($request));
        }

        if ($this->tenantContext->isImpersonating()) {
            return $next($request);
        }

        $tenantId = $this->tenantOfBoundRecord($request);

        if ($tenantId !== null) {
            return $this->tenantContext->runAs($tenantId, fn () => $next($request));
        }

        if ($request->isMethod('GET') && str_ends_with((string) $request->route()?->getName(), '.create')) {
            return Inertia::render('Platform/ChooseService', [
                'tenants' => Tenant::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
                'continueUrl' => $request->url(),
            ])->toResponse($request);
        }

        return redirect()->route('platform.dashboard')
            ->with('error', 'Select a service to manage its data.');
    }

    /**
     * The treasury routes that act as the treasurer (everything except asking
     * for a transfer, which is a service's own action). The index is the
     * treasurer's page unless a service is switched in, which shows that
     * service's own requests instead.
     */
    private function treasuryTenantOfRoute(Request $request): ?int
    {
        $name = (string) $request->route()?->getName();

        if (! str_starts_with($name, 'treasury.') || $name === 'treasury.request') {
            return null;
        }

        if ($name === 'treasury.index' && $this->tenantContext->isImpersonating()) {
            return null;
        }

        return $this->tenantOfBoundRecord($request)
            ?? Tenant::query()->where('is_treasury', true)->where('is_active', true)->value('id');
    }

    /**
     * Route model binding is unscoped for a Platform Admin with no active
     * tenant (TenantScope skips), so any bound record from any service
     * resolves — its tenant_id is the tenant to act as.
     */
    private function tenantOfBoundRecord(Request $request): ?int
    {
        foreach ($request->route()?->parameters() ?? [] as $parameter) {
            // A record that sits in two ledgers says which one decisions are made in.
            if ($parameter instanceof Model && method_exists($parameter, 'actingTenantId')) {
                return $parameter->actingTenantId();
            }

            if ($parameter instanceof Model && $parameter->getAttribute('tenant_id') !== null) {
                return (int) $parameter->getAttribute('tenant_id');
            }
        }

        // Booking a slot from the combined calendar names the item, not a
        // service — the item's own tenant is the one the booking belongs to.
        $itemId = $request->input('bookable_item_id');

        if ($request->routeIs('bookings.store') && is_scalar($itemId) && ctype_digit((string) $itemId)) {
            return BookableItem::query()->whereKey((int) $itemId)->value('tenant_id');
        }

        return null;
    }
}
