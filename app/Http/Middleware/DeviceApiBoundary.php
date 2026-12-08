<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class DeviceApiBoundary
{
    public function handle(Request $request, Closure $next, string $maxBytes = '2048'): Response
    {
        abort_unless($request->isSecure() || app()->environment('testing'), 400, 'HTTPS required.');
        abort_if(strlen($request->getContent()) > (int) $maxBytes, 413, 'Payload too large.');
        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
