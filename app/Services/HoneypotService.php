<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Records honeypot hits and keeps a short-lived blocklist of the IPs that
 * fell into one. Nothing here ever tells the caller they were caught.
 */
class HoneypotService
{
    public const FIELD = 'website';

    private const BAN_MINUTES = 60;

    public function trip(Request $request, string $trap): void
    {
        Cache::put($this->banKey($request->ip()), true, now()->addMinutes(self::BAN_MINUTES));

        Log::channel('security')->warning('Honeypot tripped', [
            'trap' => $trap,
            'ip' => $request->ip(),
            'method' => $request->method(),
            'path' => $request->path(),
            'user_agent' => $request->userAgent(),
        ]);
    }

    public function isBanned(?string $ip): bool
    {
        return Cache::has($this->banKey($ip));
    }

    /**
     * Decoy paths that only scanners and bots request.
     *
     * @return array<int, string>
     */
    public function decoyPaths(): array
    {
        return [
            'wp-login.php',
            'wp-admin',
            'xmlrpc.php',
            'phpmyadmin',
            'admin.php',
            'administrator',
            '.env',
            '.git/config',
        ];
    }

    private function banKey(?string $ip): string
    {
        return 'honeypot:ban:'.$ip;
    }
}
