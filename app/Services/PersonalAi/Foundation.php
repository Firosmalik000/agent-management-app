<?php

namespace App\Services\PersonalAi;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Internal foundation only: no agent execution, arbitrary commands or public device API. */
class Foundation
{
    /** @return array{id: string, token: string} */
    public function registerDevice(int $owner, string $name): array
    {
        if (trim($name) === '' || mb_strlen($name) > 100) {
            throw ValidationException::withMessages(['name' => 'A device name of 1–100 characters is required.']);
        }
        $id = (string) Str::uuid();
        $token = bin2hex(random_bytes(32));
        DB::table('ai_devices')->insert([
            'id' => $id, 'user_id' => $owner, 'name' => trim($name),
            'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays(30),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['id' => $id, 'token' => $token];
    }

    /** @return array{code: string, expires_at: string} */
    public function createPairing(int $owner, string $name): array
    {
        if (trim($name) === '' || mb_strlen($name) > 100) {
            throw ValidationException::withMessages(['name' => 'A device name of 1–100 characters is required.']);
        }
        $code = bin2hex(random_bytes(16));
        $expires = now()->addMinutes(5);
        DB::table('ai_device_pairings')->insert(['id' => (string) Str::uuid(), 'user_id' => $owner,
            'device_name' => trim($name), 'code_hash' => hash('sha256', $code),
            'expires_at' => $expires, 'created_at' => now()]);

        return ['code' => $code, 'expires_at' => $expires->toIso8601String()];
    }

    /** @return array{id: string, token: string} */
    public function exchangePairing(string $code): array
    {
        return DB::transaction(function () use ($code) {
            $pairing = DB::table('ai_device_pairings')->where('code_hash', hash('sha256', $code))->lockForUpdate()->first();
            abort_unless($pairing && ! $pairing->consumed_at && $pairing->expires_at > now()->toDateTimeString(), 401, 'Invalid or expired pairing code.');
            // Conditional consumption is also a database-level fence against replay.
            $consumed = DB::table('ai_device_pairings')->where('id', $pairing->id)->whereNull('consumed_at')
                ->where('expires_at', '>', now())->update(['consumed_at' => now()]);
            abort_unless($consumed === 1, 401, 'Invalid or expired pairing code.');

            return $this->registerDevice($pairing->user_id, $pairing->device_name);
        });
    }

    public function revokeDevice(int $owner, string $id): void
    {
        DB::table('ai_devices')->where('id', $id)->where('user_id', $owner)
            ->update(['revoked_at' => now(), 'updated_at' => now()]);
    }

    public function syncCapabilities(string $token, array $report): string
    {
        return DB::transaction(function () use ($token, $report) {
            $device = $this->device($token);
            $received = now();
            DB::table('ai_devices')->where('id', $device->id)->update([
                'capabilities' => json_encode($report, JSON_THROW_ON_ERROR),
                'capabilities_received_at' => $received, 'updated_at' => $received,
            ]);

            return $received->toIso8601String();
        });
    }

    public function heartbeat(string $token): string
    {
        return DB::transaction(function () use ($token) {
            $device = $this->device($token);
            DB::table('ai_devices')->where('id', $device->id)->update(['last_seen_at' => now(), 'updated_at' => now()]);

            return $device->id;
        });
    }

    public function submit(int $owner, string $key, string $objective): string
    {
        if (trim($key) === '' || strlen($key) > 100 || trim($objective) === '' || strlen($objective) > 10000) {
            throw ValidationException::withMessages(['task' => 'Submission key and bounded objective are required.']);
        }

        return DB::transaction(function () use ($owner, $key, $objective) {
            // Owner row serializes same-owner submission keys on MySQL as well as claims.
            DB::table('users')->where('id', $owner)->lockForUpdate()->firstOrFail();
            $existing = DB::table('ai_tasks')->where('user_id', $owner)->where('submission_key', $key)->first();
            if ($existing) {
                abort_unless($existing->objective === $objective, 409, 'Submission key conflict.');

                return $existing->id;
            }
            $id = (string) Str::uuid();
            DB::table('ai_tasks')->insert(['id' => $id, 'user_id' => $owner, 'submission_key' => $key,
                'objective' => $objective, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);

            return $id;
        });
    }

    /** @return array{task_id: string, attempt_id: string}|null */
    public function claim(string $token, ?string $key = null): ?array
    {
        return DB::transaction(function () use ($token, $key) {
            $device = $this->device($token);
            DB::table('users')->where('id', $device->user_id)->lockForUpdate()->firstOrFail();
            if ($key !== null) {
                $existing = DB::table('ai_tasks')->where('device_id', $device->id)->where('claim_key', $key)->first();
                if ($existing) {
                    return ['task_id' => $existing->id, 'attempt_id' => $existing->attempt_id, 'objective' => $existing->objective, 'lease_expires_at' => $existing->lease_expires_at, 'status' => $existing->status];
                }
            }
            $task = DB::table('ai_tasks')->where('user_id', $device->user_id)->where('status', 'pending')
                ->orderBy('created_at')->orderBy('id')->lockForUpdate()->first();
            if (! $task) {
                return null;
            }
            $attempt = (string) Str::uuid();
            DB::table('ai_tasks')->where('id', $task->id)->update(['status' => 'claimed', 'device_id' => $device->id,
                'attempt_id' => $attempt, 'claim_key' => $key, 'lease_expires_at' => now()->addSeconds(60), 'updated_at' => now()]);

            return ['task_id' => $task->id, 'attempt_id' => $attempt, 'objective' => $task->objective, 'lease_expires_at' => now()->addSeconds(60)->toDateTimeString(), 'status' => 'claimed'];
        });
    }

    public function recordEvent(string $token, string $task, string $attempt, string $event, string $kind): void
    {
        if (! Str::isUuid($event) || ! in_array($kind, ['started', 'heartbeat', 'interrupted'], true)) {
            throw ValidationException::withMessages(['event' => 'Invalid event identity or kind.']);
        }
        DB::transaction(function () use ($token, $task, $attempt, $event, $kind) {
            $device = $this->device($token);
            $row = DB::table('ai_tasks')->where('id', $task)->where('user_id', $device->user_id)->lockForUpdate()->first();
            abort_unless($row && $row->device_id === $device->id && $row->attempt_id === $attempt, 409, 'Stale or unauthorized claim.');
            $existing = DB::table('ai_task_events')->where('device_id', $device->id)->where('event_id', $event)->first();
            if ($existing) {
                abort_unless($existing->task_id === $task && $existing->attempt_id === $attempt && $existing->kind === $kind, 409, 'Event identity conflict.');

                return;
            }
            abort_unless(in_array($row->status, ['claimed', 'running'], true) && $row->lease_expires_at > now()->toDateTimeString(), 409, 'Expired claim requires reconciliation.');
            DB::table('ai_task_events')->insert(['task_id' => $task, 'device_id' => $device->id,
                'attempt_id' => $attempt, 'event_id' => $event, 'kind' => $kind, 'created_at' => now()]);
            DB::table('ai_tasks')->where('id', $task)->update(['status' => $kind === 'interrupted' ? 'interrupted' : 'running',
                'lease_expires_at' => now()->addSeconds(60), 'updated_at' => now()]);
        });
    }

    /** Persist completion or checkpoint with a fenced, idempotent write. */
    public function deliver(string $token, string $task, string $attempt, string $kind, string $identity, string $text, ?string $status = null): void
    {
        DB::transaction(function () use ($token, $task, $attempt, $kind, $identity, $text, $status) {
            $device = $this->device($token);
            $row = DB::table('ai_tasks')->where('id', $task)->where('user_id', $device->user_id)->lockForUpdate()->first();
            abort_unless($row && $row->device_id === $device->id && $row->attempt_id === $attempt, 409, 'Stale or unauthorized claim.');
            if ($kind === 'completion' && $row->completion_key !== null) {
                abort_unless($row->completion_key === $identity && $row->result === $text && $row->status === $status, 409, 'Completion conflict.');

                return;
            }
            $checkpoint = $kind === 'checkpoint' ? DB::table('ai_task_checkpoints')->where('task_id', $task)->where('revision', (int) $identity)->first() : null;
            if ($checkpoint) {
                abort_unless($checkpoint->attempt_id === $attempt && $checkpoint->summary === $text, 409, 'Checkpoint conflict.');

                return;
            }
            abort_unless(in_array($row->status, ['claimed', 'running'], true) && $row->lease_expires_at > now()->toDateTimeString(), 409, 'Expired claim requires reconciliation.');
            if ($kind === 'completion') {
                DB::table('ai_tasks')->where('id', $task)->update(['completion_key' => $identity, 'result' => $text, 'status' => $status, 'updated_at' => now()]);

                return;
            }
            $latest = (int) DB::table('ai_task_checkpoints')->where('task_id', $task)->max('revision');
            abort_unless((int) $identity === $latest + 1, 409, 'Checkpoint revision conflict.');
            DB::table('ai_task_checkpoints')->insert(['task_id' => $task, 'attempt_id' => $attempt,
                'revision' => (int) $identity, 'summary' => $text, 'created_at' => now()]);
        });
    }

    /** Read a coherent recovery snapshot; never renew, requeue or execute work. */
    public function reconcile(string $token, string $key): ?array
    {
        return DB::transaction(function () use ($token, $key) {
            $device = $this->device($token);
            $task = DB::table('ai_tasks')->where('user_id', $device->user_id)
                ->where('device_id', $device->id)->where('claim_key', $key)->lockForUpdate()->first();
            if (! $task) {
                return null;
            }
            $checkpoint = DB::table('ai_task_checkpoints')->where('task_id', $task->id)
                ->where('attempt_id', $task->attempt_id)->orderByDesc('revision')->first();
            $active = in_array($task->status, ['claimed', 'running'], true);
            $leaseValid = $active && $task->lease_expires_at > now()->toDateTimeString();

            return ['task_id' => $task->id, 'attempt_id' => $task->attempt_id, 'status' => $task->status,
                'objective' => $task->objective, 'lease_expires_at' => $task->lease_expires_at,
                'lease_valid' => $leaseValid, 'reconciliation_required' => $active && ! $leaseValid,
                'observed_at' => now()->toIso8601String(),
                'completion' => $task->completion_key === null ? null : ['key' => $task->completion_key, 'text' => $task->result],
                'checkpoint' => $checkpoint === null ? null : ['revision' => $checkpoint->revision, 'text' => $checkpoint->summary],
                'last_event_id' => DB::table('ai_task_events')->where('task_id', $task->id)
                    ->where('attempt_id', $task->attempt_id)->orderByDesc('id')->value('event_id')];
        });
    }

    private function device(string $token): object
    {
        $device = DB::table('ai_devices')->where('token_hash', hash('sha256', $token))->lockForUpdate()->first();
        abort_unless($device && ! $device->revoked_at && $device->expires_at > now()->toDateTimeString(), 401, 'Invalid device credential.');

        return $device;
    }
}
