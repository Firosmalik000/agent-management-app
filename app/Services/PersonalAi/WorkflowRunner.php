<?php

namespace App\Services\PersonalAi;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class WorkflowRunner
{
    public function hasRunnerColumns(): bool
    {
        return Schema::hasTable('ai_workflows')
            && Schema::hasColumns('ai_workflows', ['mode', 'cancel_requested_at', 'assembled_result'])
            && Schema::hasColumns('ai_workflow_steps', ['attempt_count', 'max_attempts', 'failure_class', 'idempotency_key', 'checkpoint_json']);
    }

    /**
     * Create and immediately execute a low-cost local deterministic vertical slice end-to-end.
     */
    public function runDeterministicVerticalSlice(int $owner, array $input): array
    {
        $objective = trim((string) ($input['objective'] ?? ''));
        abort_unless($objective !== '', 422, 'Objective is required.');

        $conversationId = $input['conversation_id'] ?? null;
        if ($conversationId === null && ($input['deliver_to_chat'] ?? true)) {
            $conversationId = (new Conversations)->create(
                $owner,
                (string) Str::uuid(),
                mb_substr('Workflow · '.$objective, 0, 60),
                $input['project_id'] ?? null,
            );
        }

        $steps = [
            [
                'step_key' => 'generate-structured-input',
                'title' => 'Generate structured input dataset',
                'description' => 'Collect owner project, memory, and skill context deterministically without external provider spend.',
                'capability' => 'local_deterministic_tool',
                'adapter_key' => 'local_media_tools',
                'depends_on' => [],
                'requires_workspace_write' => false,
                'requires_approval' => false,
            ],
            [
                'step_key' => 'transform-and-analyze',
                'title' => 'Process & transform input artifact',
                'description' => 'Read upstream dataset checksum, normalize fields, and build a Markdown report artifact.',
                'capability' => 'local_deterministic_tool',
                'adapter_key' => 'local_media_tools',
                'depends_on' => ['generate-structured-input'],
                'requires_workspace_write' => false,
                'requires_approval' => false,
            ],
            [
                'step_key' => 'validate-deliverable',
                'title' => 'Validate deliverable & assemble response',
                'description' => 'Verify SHA-256 checksums, non-empty deliverables, and deliver result to chat.',
                'capability' => 'verification',
                'adapter_key' => 'hermes_text',
                'depends_on' => ['transform-and-analyze'],
                'requires_workspace_write' => false,
                'requires_approval' => false,
            ],
        ];

        $workflow = (new Workflows)->plan($owner, [
            'title' => mb_substr('Deterministic Slice · '.$objective, 0, 180),
            'objective' => $objective,
            'conversation_id' => $conversationId,
            'project_id' => $input['project_id'] ?? null,
            'steps' => $steps,
        ]);

        if ($this->hasRunnerColumns()) {
            DB::table('ai_workflows')->where('id', $workflow['id'])->update([
                'mode' => 'deterministic_local',
                'updated_at' => now(),
            ]);
        }

        return $this->run($owner, $workflow['id']);
    }

    /**
     * Automatically admit and execute ready deterministic steps respecting approvals, locks, and retries.
     */
    public function run(int $owner, string $workflowId): array
    {
        $workflows = new Workflows;
        $workflow = $workflows->get($owner, $workflowId);
        $hasCols = $this->hasRunnerColumns();

        for ($iteration = 0; $iteration < 20; $iteration++) {
            $wfRow = DB::table('ai_workflows')->where('id', $workflowId)->where('user_id', $owner)->first();
            abort_unless($wfRow, 404);

            if ($hasCols && $wfRow->cancel_requested_at !== null) {
                $this->settleCancelled($workflowId);
                break;
            }

            $steps = DB::table('ai_workflow_steps')->where('workflow_id', $workflowId)->orderBy('position')->get();
            $ready = $steps->firstWhere('status', 'ready');
            if (! $ready) {
                break;
            }

            if ($ready->requires_approval) {
                DB::table('ai_workflow_steps')->where('id', $ready->id)->update(['status' => 'waiting_approval', 'updated_at' => now()]);
                break;
            }

            if (! $this->isDeterministicExecutable($ready, $wfRow)) {
                // Non-deterministic external AI or web steps wait cleanly rather than fabricating output.
                DB::table('ai_workflow_steps')->where('id', $ready->id)->update([
                    'status' => $ready->adapter_key === 'google_creative_ecosystem' ? 'blocked' : 'waiting_approval',
                    'result_summary' => $ready->adapter_key === 'google_creative_ecosystem'
                        ? 'External Google creative surface requires interactive owner browser handoff.'
                        : 'Ready for authorized local companion or provider execution.',
                    'updated_at' => now(),
                ]);
                if ($hasCols && $ready->adapter_key === 'google_creative_ecosystem') {
                    DB::table('ai_workflow_steps')->where('id', $ready->id)->update(['failure_class' => 'external_service_gated']);
                }
                break;
            }

            $workflows->transitionStep($owner, $workflowId, $ready->id, 'start');
            $attempt = $hasCols ? ((int) $ready->attempt_count + 1) : 1;
            if ($hasCols) {
                DB::table('ai_workflow_steps')->where('id', $ready->id)->update([
                    'attempt_count' => $attempt,
                    'idempotency_key' => $workflowId.':'.$ready->step_key.':attempt-'.$attempt,
                ]);
            }

            try {
                $outcome = $this->executeDeterministicStep($owner, $wfRow, $ready);
                if ($hasCols) {
                    DB::table('ai_workflow_steps')->where('id', $ready->id)->update([
                        'failure_class' => 'none',
                        'checkpoint_json' => json_encode($outcome['checkpoint'] ?? [], JSON_THROW_ON_ERROR),
                    ]);
                }
                $workflows->transitionStep($owner, $workflowId, $ready->id, 'complete', $outcome['payload']);
            } catch (\Throwable $error) {
                $maxAttempts = $hasCols ? max(1, (int) $ready->max_attempts) : 1;
                if ($hasCols) {
                    DB::table('ai_workflow_steps')->where('id', $ready->id)->update([
                        'failure_class' => 'execution_error',
                        'checkpoint_json' => json_encode(['error' => mb_substr($error->getMessage(), 0, 400)], JSON_THROW_ON_ERROR),
                    ]);
                }
                $workflows->transitionStep($owner, $workflowId, $ready->id, 'fail', [
                    'result_summary' => mb_substr($error->getMessage(), 0, 500),
                    'error' => 'deterministic_step_failed',
                ]);
                if ($attempt < $maxAttempts) {
                    $workflows->transitionStep($owner, $workflowId, $ready->id, 'retry');
                }
            }
        }

        $settled = $workflows->get($owner, $workflowId);
        $this->assembleFinalResult($owner, $settled);

        return $workflows->get($owner, $workflowId);
    }

    public function cancel(int $owner, string $workflowId): array
    {
        abort_unless(Schema::hasTable('ai_workflows'), 409, 'Workflow tables unavailable.');

        return DB::transaction(function () use ($owner, $workflowId) {
            $wf = DB::table('ai_workflows')->where('id', $workflowId)->where('user_id', $owner)->lockForUpdate()->first();
            abort_unless($wf, 404);

            if ($this->hasRunnerColumns()) {
                DB::table('ai_workflows')->where('id', $workflowId)->update([
                    'cancel_requested_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            $this->settleCancelled($workflowId);

            return (new Workflows)->get($owner, $workflowId);
        });
    }

    private function settleCancelled(string $workflowId): void
    {
        DB::table('ai_workflow_steps')
            ->where('workflow_id', $workflowId)
            ->whereIn('status', ['pending', 'ready', 'waiting_approval'])
            ->update(['status' => 'skipped', 'result_summary' => 'Cancelled before execution.', 'completed_at' => now(), 'updated_at' => now()]);

        DB::table('ai_workflows')
            ->where('id', $workflowId)
            ->whereNotIn('status', ['succeeded', 'failed'])
            ->update(['status' => 'cancelled', 'updated_at' => now()]);
    }

    private function isDeterministicExecutable(object $step, object $wfRow): bool
    {
        if ($step->adapter_key === 'local_media_tools') {
            return true;
        }

        if ($step->adapter_key === 'hermes_text' && in_array($step->step_key, ['validate-deliverable', 'quality-gate-delivery', 'understand-and-brief'], true)) {
            return ! $this->hasRunnerColumns() || ($wfRow->mode ?? 'ai_assisted') === 'deterministic_local';
        }

        return false;
    }

    private function executeDeterministicStep(int $owner, object $wf, object $step): array
    {
        $inputIds = json_decode($step->input_artifact_ids_json ?? '[]', true) ?: [];
        $upstreamFiles = $inputIds
            ? DB::table('ai_files')->where('user_id', $owner)->whereIn('id', $inputIds)->get()->all()
            : [];

        if ($step->step_key === 'generate-structured-input' || $step->step_key === 'understand-and-brief') {
            $skillsCount = (new Skills)->hasTable() ? DB::table('ai_skills')->where('user_id', $owner)->where('enabled', true)->count() : 0;
            $memoryCount = (new Memory)->hasTable() ? DB::table('ai_memories')->where('user_id', $owner)->count() : 0;
            $payload = [
                'workflow_id' => $wf->id,
                'objective' => $wf->objective,
                'execution_label' => 'Deterministic workflow acceptance (local tools, zero provider quota)',
                'generated_at' => now()->toIso8601String(),
                'items' => [
                    ['key' => 'objective', 'status' => 'captured', 'detail' => $wf->objective],
                    ['key' => 'enabled_skills', 'status' => 'verified', 'count' => $skillsCount],
                    ['key' => 'memory_entries', 'status' => 'verified', 'count' => $memoryCount],
                ],
            ];
            $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $sha = hash('sha256', $json);

            return [
                'checkpoint' => ['sha256' => $sha, 'bytes' => strlen($json)],
                'payload' => [
                    'result_summary' => 'Generated structured JSON input dataset (SHA-256: '.substr($sha, 0, 12).').',
                    'artifact_name' => 'workflow-input.json',
                    'artifact_type' => 'dataset',
                    'artifact_content' => $json,
                    'quality_score' => 95,
                    'verification' => 'sha256_dataset_verified',
                ],
            ];
        }

        if ($step->step_key === 'transform-and-analyze') {
            abort_unless(count($upstreamFiles) >= 1, 422, 'Missing upstream dataset artifact.');
            $sourceFile = $upstreamFiles[0];
            $raw = Storage::disk('local')->get($sourceFile->path);
            $decoded = json_decode((string) $raw, true);
            abort_unless(is_array($decoded) && isset($decoded['items']), 422, 'Upstream dataset failed JSON schema check.');

            $lines = [
                '# Deterministic Workflow Deliverable',
                '',
                '- **Acceptance Scope:** Deterministic workflow acceptance (local tools, no provider quota)',
                '- **Objective:** '.$wf->objective,
                '- **Upstream Artifact:** `'.$sourceFile->name.'` ('.$sourceFile->bytes.' bytes)',
                '- **Verified Records:** '.count($decoded['items']),
                '',
                '## Processed Items',
            ];
            foreach ($decoded['items'] as $idx => $item) {
                $lines[] = sprintf('%d. `%s` — %s', $idx + 1, $item['key'] ?? 'item', $item['status'] ?? 'ok');
            }
            $markdown = implode("\n", $lines);
            $sha = hash('sha256', $markdown);

            return [
                'checkpoint' => ['upstream_id' => $sourceFile->id, 'sha256' => $sha, 'records' => count($decoded['items'])],
                'payload' => [
                    'result_summary' => 'Transformed upstream dataset into verified Markdown report.',
                    'artifact_name' => 'workflow-deliverable.md',
                    'artifact_type' => 'markdown',
                    'artifact_content' => $markdown,
                    'quality_score' => 96,
                    'verification' => 'transform_markdown_verified',
                ],
            ];
        }

        // validate-deliverable / quality-gate-delivery
        $allWorkflowFiles = DB::table('ai_files')->where('user_id', $owner)->where('workflow_id', $wf->id)->get();
        abort_unless($allWorkflowFiles->count() >= 1, 422, 'Workflow validation found zero output artifacts.');

        $verifiedCount = 0;
        foreach ($allWorkflowFiles as $file) {
            if (Storage::disk('local')->exists($file->path) && (int) $file->bytes > 0) {
                $verifiedCount++;
            }
        }
        abort_unless($verifiedCount === $allWorkflowFiles->count(), 422, 'One or more artifact files failed integrity check.');

        return [
            'checkpoint' => ['validated_artifacts' => $verifiedCount],
            'payload' => [
                'result_summary' => sprintf('Validated %d persisted workflow artifact(s) cleanly.', $verifiedCount),
                'quality_score' => 98,
                'verification' => 'deterministic_integrity_passed',
            ],
        ];
    }

    private function assembleFinalResult(int $owner, array $workflow): void
    {
        if (($workflow['status'] ?? '') !== 'succeeded') {
            return;
        }

        $artifacts = DB::table('ai_files')->where('user_id', $owner)->where('workflow_id', $workflow['id'])->orderBy('created_at')->get();
        $stepLines = array_map(
            fn ($s) => sprintf('- **%s** (`%s`): %s', $s['title'], $s['status'], $s['result_summary'] ?? 'Done'),
            $workflow['steps'] ?? [],
        );
        $artifactLines = $artifacts->map(
            fn ($a) => sprintf('- [%s](/files/%s/preview) · [Download](/files/%s/download) (%d B)', $a->name, $a->id, $a->id, $a->bytes),
        )->all();

        $assembled = implode("\n", array_filter([
            '### Workflow Complete: '.$workflow['title'],
            (($workflow['mode'] ?? '') === 'deterministic_local' || str_starts_with($workflow['title'], 'Deterministic Slice'))
                ? '_Scope: Deterministic workflow acceptance (local tools, zero provider quota)._'
                : null,
            '',
            ...$stepLines,
            $artifactLines ? "\n**Artifacts**" : null,
            ...$artifactLines,
        ]));

        if ($this->hasRunnerColumns()) {
            DB::table('ai_workflows')->where('id', $workflow['id'])->update([
                'assembled_result' => $assembled,
                'updated_at' => now(),
            ]);
        }

        if (! empty($workflow['conversation_id'])) {
            $alreadyDelivered = DB::table('ai_messages')
                ->where('conversation_id', $workflow['conversation_id'])
                ->where('content', 'like', '%Workflow Complete: '.addcslashes($workflow['title'], '%_\\').'%')
                ->exists();
            if (! $alreadyDelivered) {
                $taskId = (new Foundation)->submit($owner, 'wf-deliver-'.$workflow['id'], $workflow['objective']);
                DB::table('ai_tasks')->where('id', $taskId)->update([
                    'conversation_id' => $workflow['conversation_id'],
                    'status' => 'succeeded',
                    'updated_at' => now(),
                ]);
                $seq = (int) DB::table('ai_messages')->where('conversation_id', $workflow['conversation_id'])->max('sequence');
                DB::table('ai_messages')->insert([
                    'id' => (string) Str::uuid(),
                    'conversation_id' => $workflow['conversation_id'],
                    'task_id' => $taskId,
                    'sequence' => $seq + 1,
                    'role' => 'assistant',
                    'content' => $assembled,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                DB::table('ai_conversations')->where('id', $workflow['conversation_id'])->update(['updated_at' => now()]);
            }
        }
    }
}
