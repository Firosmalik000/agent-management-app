<?php

namespace App\Http\Controllers\PersonalAi;

use App\Http\Controllers\Controller;
use App\Services\PersonalAi\Artifacts;
use App\Services\PersonalAi\Files;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class FileController extends Controller
{
    public function store(Request $r, Files $files, string $conversation)
    {
        $data = $r->validate(['file' => 'required|file|max:2048|mimetypes:text/plain,text/markdown,application/pdf,image/png,image/jpeg', 'kind' => 'required|in:attachment,artifact']);
        $files->upload($r->user()->id, $conversation, $data['file'], $data['kind']);

        return back();
    }

    public function download(Request $r, Files $files, string $file)
    {
        $row = $files->record($r->user()->id, $file);

        return Storage::disk('local')->download($row->path, $row->name, ['Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store, private']);
    }

    public function preview(Request $r, Files $files, string $file)
    {
        $row = $files->record($r->user()->id, $file);
        abort_unless(in_array($row->mime, Artifacts::PREVIEW_MIMES, true), 415, 'Preview supported for safe text, document, image, video, and audio formats.');
        $binaryPreview = in_array($row->mime, [
            'application/pdf',
            'image/png',
            'image/jpeg',
            'image/webp',
            'video/mp4',
            'video/webm',
            'audio/mpeg',
            'audio/wav',
            'audio/ogg',
        ], true);
        $contentType = $binaryPreview ? $row->mime : 'text/plain; charset=UTF-8';

        return response()->file(Storage::disk('local')->path($row->path), ['Content-Type' => $contentType, 'Content-Security-Policy' => "sandbox; default-src 'none'", 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store, private']);
    }
}
