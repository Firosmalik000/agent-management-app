<?php

namespace App\Http\Controllers\PersonalAi;

use App\Http\Controllers\Controller;
use App\Http\Requests\PersonalAi\TaskDeviceRequest;
use App\Services\PersonalAi\Foundation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class TaskDeviceController extends Controller
{
    public function reconcile(Request $request, Foundation $service, string $key): JsonResponse
    {
        $token = $request->bearerToken();
        abort_unless(is_string($token) && preg_match('/\A[a-f0-9]{64}\z/D', $token), 401, 'Invalid device credential.');
        abort_if($request->query() !== [] || ! in_array($request->getContent(), ['', '[]', '{}'], true), 422, 'Reconciliation accepts only the claim key path parameter.');

        return response()->json(['claim' => $service->reconcile($token, $key)]);
    }

    public function __invoke(TaskDeviceRequest $request, Foundation $service, ?string $task = null, ?string $operation = null): JsonResponse|Response
    {
        $token = $request->bearerToken();
        abort_unless(is_string($token) && preg_match('/\A[a-f0-9]{64}\z/D', $token), 401, 'Invalid device credential.');
        $data = $request->validated();
        if ($task === null) {
            return response()->json(['claim' => $service->claim($token, $data['key'], $data['task_id'] ?? null)]);
        }
        if ($operation === 'progress') {
            $service->progress($token, $task, $data['attempt_id'], $data['sequence'], $data['kind'], $data['text']);

            return response()->noContent();
        }
        if ($operation === 'lease') {
            $service->renewLease($token, $task, $data['attempt_id'], $data['session_id']);

            return response()->noContent();
        }
        if ($operation === 'session') {
            $service->mapSession($token, $task, $data['attempt_id'], $data['session_id']);

            return response()->noContent();
        }
        if ($operation === 'event') {
            $service->recordEvent($token, $task, $data['attempt_id'], $data['event_id'], $data['kind']);

            return response()->noContent();
        }
        $service->deliver($token, $task, $data['attempt_id'], $operation === 'result' ? 'completion' : $operation,
            (string) ($data['revision'] ?? $data['key']), $data['text'], $data['status'] ?? null);

        return response()->noContent();
    }
}
