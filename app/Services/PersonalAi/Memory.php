<?php

namespace App\Services\PersonalAi;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class Memory
{
    public const SCOPES = ['global', 'project', 'conversation', 'workflow'];

    public const KINDS = ['preference', 'fact', 'decision', 'lesson', 'summary'];

    public function hasTable(): bool
    {
        return Schema::hasTable('ai_memories');
    }

    public function list(int $owner, ?string $projectId = null, ?string $scope = null): array
    {
        if (! $this->hasTable()) {
            return [];
        }

        return DB::table('ai_memories')
            ->where('user_id', $owner)
            ->when($projectId !== null, fn ($q) => $q->where(fn ($sub) => $sub->where('project_id', $projectId)->orWhere('scope', 'global')))
            ->when($scope !== null, fn ($q) => $q->where('scope', $scope))
            ->orderByDesc('pinned')
            ->orderByDesc('updated_at')
            ->limit(100)
            ->get()
            ->map(fn ($row) => $this->serialize($row))
            ->all();
    }

    public function store(int $owner, array $data): array
    {
        abort_unless($this->hasTable(), 409, 'Run pending intelligence migrations before storing memories.');

        if (! empty($data['project_id'])) {
            abort_unless(DB::table('ai_projects')->where('id', $data['project_id'])->where('user_id', $owner)->exists(), 404);
        }

        $id = (string) Str::uuid();
        $tags = array_values(array_slice(array_filter(array_map(fn ($t) => trim((string) $t), $data['tags'] ?? [])), 0, 10));
        $now = now();

        $scopeCandidate = $data['scope'] ?? 'global';
        $kindCandidate = $data['kind'] ?? 'fact';

        DB::table('ai_memories')->insert([
            'id' => $id,
            'user_id' => $owner,
            'project_id' => $data['project_id'] ?? null,
            'scope' => in_array($scopeCandidate, self::SCOPES, true) ? $scopeCandidate : 'global',
            'kind' => in_array($kindCandidate, self::KINDS, true) ? $kindCandidate : 'fact',
            'title' => mb_substr(trim((string) $data['title']), 0, 160),
            'content' => mb_substr(trim((string) $data['content']), 0, 4000),
            'tags_json' => json_encode($tags, JSON_THROW_ON_ERROR),
            'confidence' => max(10, min(100, (int) ($data['confidence'] ?? 85))),
            'pinned' => (bool) ($data['pinned'] ?? false),
            'source_task_id' => $data['source_task_id'] ?? null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $this->serialize(DB::table('ai_memories')->where('id', $id)->first());
    }

    public function togglePin(int $owner, string $id): array
    {
        abort_unless($this->hasTable(), 409, 'Run pending intelligence migrations first.');
        $row = DB::table('ai_memories')->where('id', $id)->where('user_id', $owner)->first();
        abort_unless($row, 404);

        DB::table('ai_memories')->where('id', $id)->update([
            'pinned' => ! (bool) $row->pinned,
            'updated_at' => now(),
        ]);

        return $this->serialize(DB::table('ai_memories')->where('id', $id)->first());
    }

    public function delete(int $owner, string $id): void
    {
        if (! $this->hasTable()) {
            return;
        }
        $deleted = DB::table('ai_memories')->where('id', $id)->where('user_id', $owner)->delete();
        abort_unless($deleted > 0, 404);
    }

    /**
     * Selectively pack pinned + keyword-relevant memories within a strict UTF-8 byte budget.
     */
    public function relevantFor(int $owner, ?string $projectId, string $query, int $maxBytes = 1200, int $limit = 4): array
    {
        if (! $this->hasTable()) {
            return [];
        }

        $candidates = DB::table('ai_memories')
            ->where('user_id', $owner)
            ->where(fn ($q) => $q->where('scope', 'global')->when($projectId !== null, fn ($sub) => $sub->orWhere('project_id', $projectId)))
            ->orderByDesc('pinned')
            ->orderByDesc('confidence')
            ->orderByDesc('updated_at')
            ->limit(40)
            ->get();

        $terms = $this->terms($query);
        $scored = [];
        foreach ($candidates as $row) {
            $haystack = strtolower($row->title.' '.$row->content.' '.($row->tags_json ?? ''));
            $hits = 0;
            foreach ($terms as $term) {
                if (str_contains($haystack, $term)) {
                    $hits++;
                }
            }
            if (! $row->pinned && $hits === 0) {
                continue;
            }
            $score = ($row->pinned ? 100 : 0) + ($hits * 15) + (int) $row->confidence;
            $scored[] = ['score' => $score, 'row' => $row];
        }

        usort($scored, fn ($a, $b) => $b['score'] <=> $a['score']);

        $selected = [];
        $usedBytes = 0;
        $selectedIds = [];
        foreach (array_slice($scored, 0, $limit) as $item) {
            $row = $item['row'];
            $entry = [
                'id' => $row->id,
                'scope' => $row->scope,
                'kind' => $row->kind,
                'title' => $row->title,
                'content' => mb_substr($row->content, 0, 320),
                'pinned' => (bool) $row->pinned,
            ];
            $entryBytes = strlen(json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            if ($usedBytes + $entryBytes > $maxBytes) {
                break;
            }
            $usedBytes += $entryBytes;
            $selected[] = $entry;
            $selectedIds[] = $row->id;
        }

        if ($selectedIds) {
            DB::table('ai_memories')->whereIn('id', $selectedIds)->update(['last_used_at' => now()]);
        }

        return $selected;
    }

    private function terms(string $text): array
    {
        preg_match_all('/[a-z0-9_-]{3,}/', strtolower($text), $matches);

        return array_values(array_unique(array_slice($matches[0] ?? [], 0, 20)));
    }

    private function serialize(object $row): array
    {
        return [
            'id' => $row->id,
            'project_id' => $row->project_id,
            'scope' => $row->scope,
            'kind' => $row->kind,
            'title' => $row->title,
            'content' => $row->content,
            'tags' => json_decode($row->tags_json ?? '[]', true) ?: [],
            'confidence' => (int) $row->confidence,
            'pinned' => (bool) $row->pinned,
            'last_used_at' => $row->last_used_at,
            'updated_at' => $row->updated_at,
        ];
    }
}
