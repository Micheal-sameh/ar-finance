<?php

namespace App\Http\Middleware;

use App\Services\HoneypotService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bots fill every input they find; people never see the hidden `website`
 * field. A filled field (or an IP already caught) gets a believable
 * failure so the bot learns nothing, and the real action never runs.
 */
class RejectHoneypotBots
{
    public function __construct(private HoneypotService $honeypot) {}

    public function handle(Request $request, Closure $next): Response
    {
        $filled = filled($request->input(HoneypotService::FIELD));

        if ($filled) {
            $this->honeypot->trip($request, 'form-field');
        }

        if ($filled || $this->honeypot->isBanned($request->ip())) {
            return back()
                ->withErrors(['identifier' => 'These credentials do not match our records.'])
                ->with('success', 'If that email belongs to an account, a reset link is on its way.');
        }

        return $next($request);
    }
}
