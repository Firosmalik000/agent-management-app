<?php

namespace App\Services\PersonalAi;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Projects
{
    private const WORKSPACE_COLUMNS = ['project_type', 'device_id', 'workspace_path', 'workspace_summary'];

    public function hasWorkspaceColumns(): bool
    {
        return Schema::hasColumns('ai_projects', self::WORKSPACE_COLUMNS);
    }

    public function listing(int $owner)
    {
        $hasWorkspace = $this->hasWorkspaceColumns();
        $columns = ['id', 'name', 'description', 'instructions', 'updated_at'];
        if ($hasWorkspace) {
            $columns = array_merge($columns, self::WORKSPACE_COLUMNS);
        }

        $page = DB::table('ai_projects')
            ->where('user_id', $owner)
            ->orderByDesc('updated_at')
            ->simplePaginate(20, $columns);

        $page->getCollection()->transform(function ($row) use ($hasWorkspace) {
            $summary = null;
            if ($hasWorkspace && is_string($row->workspace_summary ?? null)) {
                $decoded = json_decode($row->workspace_summary, true);
                $summary = is_array($decoded) ? $decoded : null;
            }

            return [
                'id' => $row->id,
                'name' => $row->name,
                'project_type' => $hasWorkspace ? ($row->project_type ?? 'general') : 'general',
                'description' => $row->description,
                'instructions' => $row->instructions,
                'device_id' => $hasWorkspace ? ($row->device_id ?? null) : null,
                'workspace_path' => $hasWorkspace ? ($row->workspace_path ?? null) : null,
                'workspace_summary' => $summary,
            ];
        });

        return $page;
    }

    public function save(int $owner, array $data, ?string $id = null): string
    {
        $hasWorkspace = $this->hasWorkspaceColumns();
        $payload = [
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'instructions' => $data['instructions'] ?? null,
        ];

        if ($hasWorkspace) {
            $deviceId = $data['device_id'] ?? null;
            if ($deviceId !== null && $deviceId !== '') {
                $ownsDevice = DB::table('ai_devices')
                    ->where('id', $deviceId)
                    ->where('user_id', $owner)
                    ->whereNull('revoked_at')
                    ->exists();
                if (! $ownsDevice) {
                    throw ValidationException::withMessages(['device_id' => 'Selected device must be an active device owned by you.']);
                }
            } else {
                $deviceId = null;
            }

            $payload['project_type'] = $data['project_type'] ?? 'general';
            $payload['device_id'] = $deviceId;
            $payload['workspace_path'] = ($data['workspace_path'] ?? '') !== '' ? $data['workspace_path'] : null;
            $payload['workspace_summary'] = isset($data['workspace_summary']) && is_array($data['workspace_summary'])
                ? json_encode($data['workspace_summary'], JSON_THROW_ON_ERROR)
                : null;
        }

        if ($id === null) {
            $newId = isset($data['id']) && is_string($data['id']) ? $data['id'] : (string) Str::uuid();
            abort_if(DB::table('ai_projects')->where('id', $newId)->exists(), 409, 'Project ID conflict.');
            DB::table('ai_projects')->insert($payload + ['id' => $newId, 'user_id' => $owner, 'created_at' => now(), 'updated_at' => now()]);

            return $newId;
        }

        abort_unless(DB::table('ai_projects')->where('id', $id)->where('user_id', $owner)->exists(), 404);
        DB::table('ai_projects')->where('id', $id)->where('user_id', $owner)->update($payload + ['updated_at' => now()]);

        return $id;
    }
}
