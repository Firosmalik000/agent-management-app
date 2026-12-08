<?php

namespace App\Services\PersonalAi;

use Illuminate\Support\Facades\DB;

class Devices
{
    public function listing(int $owner, bool $includeRevoked = false): array
    {
        return DB::table('ai_devices')->where('user_id', $owner)
            ->when(! $includeRevoked, fn ($q) => $q->whereNull('revoked_at')->where('expires_at', '>', now()))
            ->orderByDesc('created_at')->limit(50)
            ->get(['id', 'name', 'last_seen_at', 'expires_at', 'revoked_at', 'capabilities', 'capabilities_received_at'])
            ->map(function ($device) {
                $report = json_decode($device->capabilities ?? '{}', true) ?? [];
                $recent = $device->last_seen_at !== null && $device->last_seen_at >= now()->subMinutes(3)->toDateTimeString();

                return ['id' => $device->id, 'name' => $device->name, 'last_seen_at' => $device->last_seen_at,
                    'expires_at' => $device->expires_at, 'revoked_at' => $device->revoked_at,
                    'availability' => $device->revoked_at ? 'revoked' : ($device->expires_at <= now()->toDateTimeString() ? 'expired' : ($recent ? 'recent_heartbeat' : 'offline_or_not_started')),
                    'connector_mode' => $report['runtime']['mode'] ?? 'not_reported',
                    'execution_permission' => $report['runtime']['execution_permission'] ?? 'not_reported',
                    'hermes' => $report['runtime']['hermes'] ?? 'not_checked',
                    'provider' => $report['runtime']['provider'] ?? 'unknown',
                    'reported_at' => $device->capabilities_received_at];
            })->all();
    }
}
