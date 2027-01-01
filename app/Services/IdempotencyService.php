<?php

namespace App\Services;

use App\Exceptions\IdempotencyException;
use App\Support\Idempotency\IdempotentRequest;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Runs a write at most once per Idempotency-Key. A duplicate that arrives while
 * the original is running waits for it and gets its answer; it never runs the
 * handler again. Records and locks live in the default cache store, which has
 * to support atomic locks and be shared by every app instance.
 */
class IdempotencyService
{
    public const REPLAYED_HEADER = 'Idempotent-Replayed';

    private const LOCK_SECONDS = 120;

    private const MAX_BODY_BYTES = 1_048_576;

    /** Flash messages that belong to the answer and come back with a replay. */
    private const FLASH_KEYS = ['success', 'receipt_url'];

    public function __construct(private readonly int $waitSeconds = 10) {}

    /**
     * @param  Closure(Request): Response  $handle
     *
     * @throws IdempotencyException
     */
    public function run(IdempotentRequest $idempotent, Request $request, Closure $handle): Response
    {
        if ($replay = $this->replay($idempotent, $request)) {
            return $replay;
        }

        $lock = Cache::lock("idempotency-lock:{$idempotent->scope}", self::LOCK_SECONDS);

        try {
            $lock->block($this->waitSeconds);
        } catch (LockTimeoutException) {
            throw IdempotencyException::inProgress();
        }

        try {
            if ($replay = $this->replay($idempotent, $request)) {
                return $replay;
            }

            // Always the client key first, then the content lock, so two requests cannot deadlock.
            $response = $idempotent->content === null
                ? $handle($request)
                : $this->run($idempotent->content, $request, $handle);

            $this->remember($idempotent, $request, $response);

            return $response;
        } finally {
            $lock->release();
        }
    }

    private function replay(IdempotentRequest $idempotent, Request $request): ?Response
    {
        $record = Cache::get("idempotency:{$idempotent->scope}");

        if (! is_array($record)) {
            return null;
        }

        if (! hash_equals($record['fingerprint'], $idempotent->fingerprint)) {
            throw IdempotencyException::keyReused();
        }

        if ($request->hasSession()) {
            // A new submission with the same content must not look like it was saved.
            $flash = $idempotent->matchesContent
                ? ['error' => 'This was already submitted less than a minute ago, so nothing new was saved. Check the list before trying again.']
                : $record['flash'];

            foreach ($flash as $key => $value) {
                $request->session()->flash($key, $value);
            }
        }

        return new \Illuminate\Http\Response($record['body'], $record['status'], [...$record['headers'], self::REPLAYED_HEADER => 'true']);
    }

    /** Failures are not remembered, so the user can correct and submit again. */
    private function remember(IdempotentRequest $idempotent, Request $request, Response $response): void
    {
        if ($response instanceof StreamedResponse || $response instanceof BinaryFileResponse || $response->getStatusCode() >= 400) {
            return;
        }

        $flashed = $request->hasSession() ? (array) $request->session()->get('_flash.new', []) : [];
        $body = (string) $response->getContent();

        // A redirect back with errors is a 302 too.
        if (array_intersect(['errors', 'error'], $flashed) !== [] || strlen($body) > self::MAX_BODY_BYTES) {
            return;
        }

        $headers = array_filter([
            'Location' => $response->headers->get('Location'),
            'Content-Type' => $response->headers->get('Content-Type'),
            'X-Inertia' => $response->headers->get('X-Inertia'),
        ]);

        $flash = [];

        foreach (array_intersect(self::FLASH_KEYS, $flashed) as $key) {
            $flash[$key] = $request->session()->get($key);
        }

        Cache::put("idempotency:{$idempotent->scope}", [
            'fingerprint' => $idempotent->fingerprint,
            'status' => $response->getStatusCode(),
            'headers' => $headers,
            'body' => $body,
            'flash' => $flash,
        ], $idempotent->ttlSeconds);
    }
}
