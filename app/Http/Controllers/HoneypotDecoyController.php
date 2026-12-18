<?php

namespace App\Http\Controllers;

use App\Services\HoneypotService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers the paths scanners probe (wp-login.php, .env, ...). Real users
 * never visit them, so any hit is logged and the IP is blocked from the
 * guest forms for a while.
 */
class HoneypotDecoyController extends Controller
{
    public function __invoke(Request $request, HoneypotService $honeypot): Response
    {
        $honeypot->trip($request, 'decoy-path');

        abort(404);
    }
}
