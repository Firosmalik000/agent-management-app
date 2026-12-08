<?php

namespace App\Services\PersonalAi;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Files
{
    public function upload(int $owner, string $conversation, UploadedFile $file, string $kind): void
    {
        abort_unless(DB::table('ai_conversations')->where('id', $conversation)->where('user_id', $owner)->exists(), 404);
        abort_unless(in_array($kind, ['attachment', 'artifact'], true), 422);
        abort_unless($file->getSize() <= 2097152 && in_array($file->getMimeType(), ['text/plain', 'text/markdown', 'application/pdf', 'image/png', 'image/jpeg'], true), 422, 'Unsupported file type or size.');
        DB::transaction(function () use ($owner, $conversation, $file, $kind) {
            DB::table('users')->where('id', $owner)->lockForUpdate()->firstOrFail();
            abort_if(DB::table('ai_files')->where('user_id', $owner)->count() >= 200
                || DB::table('ai_files')->where('conversation_id', $conversation)->count() >= 50, 422, 'Private file capacity reached.');
            $id = (string) Str::uuid();
            $path = $file->storeAs('ai-files/'.$owner, $id, 'local');
            abort_unless(is_string($path), 503, 'Private storage unavailable.');
            try {
                DB::table('ai_files')->insert(['id' => $id, 'user_id' => $owner, 'conversation_id' => $conversation,
                    'name' => mb_substr(preg_replace('/[\x00-\x1f\x7f]/u', '', basename($file->getClientOriginalName())), 0, 180),
                    'mime' => $file->getMimeType(), 'bytes' => $file->getSize(), 'path' => $path,
                    'kind' => $kind, 'created_at' => now(), 'updated_at' => now()]);
            } catch (\Throwable $error) {
                Storage::disk('local')->delete($path);
                throw $error;
            }
        });
    }

    public function record(int $owner, string $id): object
    {
        $row = DB::table('ai_files')->where('id', $id)->where('user_id', $owner)->first();
        abort_unless($row, 404);

        return $row;
    }
}
