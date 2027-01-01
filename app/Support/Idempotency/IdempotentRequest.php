<?php

namespace App\Support\Idempotency;

use App\Exceptions\IdempotencyException;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

final class IdempotentRequest
{
    public const HEADER = 'Idempotency-Key';

    /**
     * Routes that also refuse the same content for a minute, whatever its key:
     * the ones that create a record or move money and have no status to refuse
     * a repeat with.
     *
     * Left out on purpose: approve, send, convert, reverse and the like, where a
     * row lock and status check already refuse a repeat and say why; anything that replaces state (budgets, GL mapping),
     * anything legitimate to run again at once because the ledger already
     * guards it (depreciation, revaluation, bank reconciliation), and match,
     * unmatch and tenant switching, which go A → B → A.
     */
    public const CONTENT_LOCKED_ROUTES = [
        'accounts.store', 'accounts.import',
        'bank-accounts.store', 'bank-accounts.import',
        'bank-transactions.create-and-match',
        'bills.store', 'bills.mark-paid',
        'bookable-items.store', 'booking-types.store', 'bookings.store',
        'clients.store', 'vendors.store',
        'cost-centers.store', 'cost-centers.import',
        'donations.store', 'donors.store',
        'employees.store',
        'expenses.store',
        'fixed-assets.store',
        'invoices.store', 'invoices.record-payment', 'invoices.credit-notes.store',
        'quotations.store',
        'recurring-journals.store',
        'journals.attachments.store', 'bills.attachments.store', 'expenses.attachments.store',
        'journals.store', 'journals.import',
        'payroll-runs.store',
        'platform.tenants.store', 'platform.tenants.receipt-books.store', 'platform.users.store',
        'purchase-orders.store',
        'received-payments.store',
        'treasury.request', 'treasury.fund', 'treasury.move',
    ];

    private const KEY_FORMAT = '/^[A-Za-z0-9_\-:.]{8,128}$/';

    private function __construct(
        public readonly string $scope,
        public readonly string $fingerprint,
        public readonly int $ttlSeconds,
        public readonly ?self $content = null,
        public readonly bool $matchesContent = false,
    ) {}

    /**
     * Null when the request is not covered: a read, a guest, or an unkeyed
     * write outside the content-locked routes. Keys are per user and per
     * tenant acted on, so run this after the `tenant` middleware.
     *
     * @throws IdempotencyException
     */
    public static function fromRequest(Request $request): ?self
    {
        $user = $request->user();

        if ($request->isMethodSafe() || $user === null) {
            return null;
        }

        $key = $request->header(self::HEADER);
        $locksContent = $request->routeIs(...self::CONTENT_LOCKED_ROUTES);

        if ($key === null && ! $locksContent) {
            return null;
        }

        if ($key !== null && ! preg_match(self::KEY_FORMAT, $key)) {
            throw IdempotencyException::malformedKey();
        }

        $actor = (app(TenantContext::class)->id() ?? 'central').':'.$user->getAuthIdentifier();
        $fingerprint = hash('sha256', $request->method().'|'.$request->getPathInfo().'|'
            .json_encode(self::normalize($request->except(['_token'])), JSON_THROW_ON_ERROR));

        $content = $locksContent ? new self("{$actor}:content:{$fingerprint}", $fingerprint, 60, matchesContent: true) : null;

        return $key === null
            ? $content
            : new self("{$actor}:key:".hash('sha256', $key), $fingerprint, 86_400, $content);
    }

    private static function normalize(mixed $value): mixed
    {
        if ($value instanceof UploadedFile) {
            return [$value->getClientOriginalName(), $value->isValid() ? hash_file('sha256', $value->getPathname()) : null];
        }

        if (! is_array($value)) {
            return $value;
        }

        ksort($value);

        return array_map(self::normalize(...), $value);
    }
}
