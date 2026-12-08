<?php

namespace App\Services\PersonalAi;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Artifacts
{
    public const TYPES = ['text', 'code', 'markdown', 'image', 'video', 'audio', 'document', 'dataset'];

    public const VISIBILITIES = ['local_only', 'synced'];

    public const INLINE_MIMES = [
        'text' => 'text/plain',
        'markdown' => 'text/markdown',
        'code' => 'text/plain',
        'document' => 'text/markdown',
        'dataset' => 'application/json',
    ];

    public const PREVIEW_MIMES = [
        'text/plain',
        'text/markdown',
        'application/json',
        'text/csv',
        'application/pdf',
        'image/png',
        'image/jpeg',
        'image/webp',
        'video/mp4',
        'video/webm',
        'audio/mpeg',
        'audio/wav',
        'audio/ogg',
    ];

    public function hasUnifiedColumns(): bool
    {
        return Schema::hasTable('ai_files')
            && Schema::hasColumns('ai_files', ['project_id', 'workflow_id', 'workflow_step_id', 'artifact_type', 'visibility', 'provenance_json']);
    }

    public function list(int $owner, ?string $workflowId = null, ?string $projectId = null, ?string $artifactType = null): array
    {
        if (! Schema::hasTable('ai_files')) {
            return [];
        }

        $unified = $this->hasUnifiedColumns();
        $query = DB::table('ai_files')->where('user_id', $owner);

        if ($unified) {
            $query->when($workflowId !== null, fn ($q) => $q->where('workflow_id', $workflowId))
                ->when($projectId !== null, fn ($q) => $q->where('project_id', $projectId))
                ->when($artifactType !== null, fn ($q) => $q->where('artifact_type', $artifactType));
        }

        return $query->orderByDesc('created_at')
            ->limit(100)
            ->get()
            ->map(fn ($row) => $this->serialize($row, $unified))
            ->all();
    }

    public function createGenerated(int $owner, array $data): array
    {
        abort_unless(Schema::hasTable('ai_files'), 409, 'Artifacts storage table unavailable.');

        $unified = $this->hasUnifiedColumns();
        if (! $unified) {
            abort_if(empty($data['conversation_id']), 409, 'Run pending intelligence migrations for standalone workflow artifacts.');
        }

        $typeCandidate = $data['artifact_type'] ?? 'markdown';
        $type = in_array($typeCandidate, self::TYPES, true) ? $typeCandidate : 'markdown';
        $mime = self::INLINE_MIMES[$type] ?? 'text/plain';
        $content = (string) ($data['content'] ?? '');
        abort_unless($content !== '' && strlen($content) <= 2097152, 422, 'Generated artifact must be 1 byte–2 MiB.');

        if (! empty($data['conversation_id'])) {
            abort_unless(DB::table('ai_conversations')->where('id', $data['conversation_id'])->where('user_id', $owner)->exists(), 404);
        }
        if (! empty($data['project_id'])) {
            abort_unless(DB::table('ai_projects')->where('id', $data['project_id'])->where('user_id', $owner)->exists(), 404);
        }

        return DB::transaction(function () use ($owner, $data, $unified, $type, $mime, $content) {
            DB::table('users')->where('id', $owner)->lockForUpdate()->firstOrFail();
            abort_if(DB::table('ai_files')->where('user_id', $owner)->count() >= 500, 422, 'Artifact capacity reached.');

            $id = (string) Str::uuid();
            $path = 'ai-files/'.$owner.'/'.$id;
            abort_unless(Storage::disk('local')->put($path, $content), 503, 'Private artifact storage unavailable.');

            $name = mb_substr(preg_replace('/[\x00-\x1f\x7f]/u', '', basename((string) ($data['name'] ?? 'artifact.md'))), 0, 180) ?: 'artifact.md';
            $visibilityCandidate = $data['visibility'] ?? 'synced';
            $visibility = in_array($visibilityCandidate, self::VISIBILITIES, true) ? $visibilityCandidate : 'synced';
            $provenance = [
                'agent' => $data['agent'] ?? 'hermes',
                'model' => $data['model'] ?? null,
                'skills' => array_values($data['skills'] ?? []),
                'local_path' => $data['local_path'] ?? null,
            ];

            $row = [
                'id' => $id,
                'user_id' => $owner,
                'conversation_id' => $data['conversation_id'] ?? null,
                'name' => $name,
                'mime' => $mime,
                'bytes' => strlen($content),
                'path' => $path,
                'kind' => 'artifact',
                'created_at' => now(),
                'updated_at' => now(),
            ];

            if ($unified) {
                $row['project_id'] = $data['project_id'] ?? null;
                $row['workflow_id'] = $data['workflow_id'] ?? null;
                $row['workflow_step_id'] = $data['workflow_step_id'] ?? null;
                $row['task_id'] = $data['task_id'] ?? null;
                $row['artifact_type'] = $type;
                $row['visibility'] = $visibility;
                $row['provenance_json'] = json_encode($provenance, JSON_THROW_ON_ERROR);
            }

            try {
                DB::table('ai_files')->insert($row);
            } catch (\Throwable $e) {
                Storage::disk('local')->delete($path);
                throw $e;
            }

            return $this->serialize(DB::table('ai_files')->where('id', $id)->first(), $unified);
        });
    }

    public function record(int $owner, string $id): object
    {
        $row = DB::table('ai_files')->where('id', $id)->where('user_id', $owner)->first();
        abort_unless($row, 404);

        return $row;
    }

    private function serialize(object $row, bool $unified): array
    {
        return [
            'id' => $row->id,
            'conversation_id' => $row->conversation_id,
            'project_id' => $unified ? ($row->project_id ?? null) : null,
            'workflow_id' => $unified ? ($row->workflow_id ?? null) : null,
            'workflow_step_id' => $unified ? ($row->workflow_step_id ?? null) : null,
            'name' => $row->name,
            'mime' => $row->mime,
            'bytes' => (int) $row->bytes,
            'kind' => $row->kind,
            'artifact_type' => $unified ? ($row->artifact_type ?? 'document') : 'document',
            'visibility' => $unified ? ($row->visibility ?? 'synced') : 'synced',
            'provenance' => $unified ? (json_decode($row->provenance_json ?? '{}', true) ?: []) : [],
            'previewable' => in_array($row->mime, self::PREVIEW_MIMES, true),
            'created_at' => $row->created_at,
        ];
    }
}
