<?php

namespace App\Http\Controllers\PersonalAi;

use App\Http\Controllers\Controller;
use App\Http\Requests\PersonalAi\CapabilitiesRequest;
use App\Http\Requests\PersonalAi\EnrollDeviceRequest;
use App\Http\Requests\PersonalAi\ExchangePairingRequest;
use App\Services\PersonalAi\Foundation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class DeviceController extends Controller
{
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
