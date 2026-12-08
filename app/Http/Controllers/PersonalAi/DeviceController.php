<?php

namespace App\Http\Controllers\PersonalAi;

use App\Http\Controllers\Controller;
use App\Http\Requests\PersonalAi\CapabilitiesRequest;
use App\Http\Requests\PersonalAi\EnrollDeviceRequest;
use App\Http\Requests\PersonalAi\ExchangePairingRequest;
use App\Services\PersonalAi\Devices;
use App\Services\PersonalAi\Foundation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class DeviceController extends Controller
{
    public function index(Request $request, Devices $devices): \Inertia\Response
    {
        $confirmedAt = (int) $request->session()->get('auth.password_confirmed_at', 0);
        $timeout = (int) config('auth.password_timeout', 10800);
        $passwordConfirmed = $confirmedAt > 0 && (time() - $confirmedAt) < $timeout;

        return Inertia::render('devices/index', [
            'devices' => $devices->listing($request->user()->id, true),
            'installerCommand' => 'sh '.escapeshellarg(base_path('connector/installers/install-linux.sh')).' --autostart --hub-origin '.escapeshellarg($request->getSchemeAndHttpHost()),
            'passwordConfirmed' => $passwordConfirmed,
            'openConnect' => $request->routeIs('devices.connect') || $request->boolean('connect'),
        ]);
    }

    public function linuxInstaller(Request $request): Response
    {
        $repo = escapeshellarg(base_path());
        $hub = escapeshellarg($request->getSchemeAndHttpHost());
        $script = "#!/usr/bin/env sh\nset -eu\nexec sh {$repo}/connector/installers/install-linux.sh --autostart --hub-origin {$hub}\n";

        return response($script, 200, [
            'Content-Type' => 'text/x-shellscript; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="install-personal-ai-companion.sh"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function store(EnrollDeviceRequest $request, Foundation $foundation): JsonResponse
    {
        return response()->json($foundation->registerDevice($request->user()->id, $request->validated('name')), 201);
    }

    public function pairing(EnrollDeviceRequest $request, Foundation $foundation): JsonResponse
    {
        return response()->json($foundation->createPairing($request->user()->id, $request->validated('name')), 201);
    }

    public function exchange(ExchangePairingRequest $request, Foundation $foundation): JsonResponse
    {
        return response()->json($foundation->exchangePairing($request->validated('code')), 201);
    }

    public function destroy(Request $request, string $device, Foundation $foundation): Response
    {
        $foundation->revokeDevice($request->user()->id, $device);

        return response()->noContent();
    }

    public function capabilities(CapabilitiesRequest $request, Foundation $foundation): JsonResponse
    {
        $token = $request->bearerToken();
        abort_unless(is_string($token) && preg_match('/\A[a-f0-9]{64}\z/D', $token), 401, 'Invalid device credential.');

        return response()->json(['received_at' => $foundation->syncCapabilities($token, $request->validated('report'))]);
    }

    public function heartbeat(Request $request, Foundation $foundation): JsonResponse
    {
        // Browser sessions and query-string credentials never authorize a device request.
        $token = $request->bearerToken();
        abort_unless(is_string($token) && preg_match('/\A[a-f0-9]{64}\z/D', $token), 401, 'Invalid device credential.');
        abort_if($request->getContent() !== '' && $request->all() !== [], 422, 'Heartbeat accepts no fields.');

        return response()->json(['device_id' => $foundation->heartbeat($token), 'observed_at' => now()->toIso8601String()]);
    }
}
