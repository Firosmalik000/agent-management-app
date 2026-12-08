<?php

namespace Tests\Feature\PersonalAi;

use App\Models\User;
use App\Services\PersonalAi\Conversations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class FileTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_upload_download_and_content_validation(): void
    {
        Storage::fake('local');
        $u = User::factory()->create();
        $id = (new Conversations)->create($u->id, (string) Str::uuid(), 'Files');
        $this->actingAs($u->fresh())->post('/chat/'.$id.'/files', ['file' => UploadedFile::fake()->createWithContent('note.txt', 'TEST DOUBLE plain text'), 'kind' => 'artifact'])->assertRedirect();
        $file = DB::table('ai_files')->first();
        $this->get('/files/'.$file->id.'/download')->assertOk();
        $this->get('/files/'.$file->id.'/preview')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->post('/chat/'.$id.'/files', ['file' => UploadedFile::fake()->createWithContent('evil.html', '<script>alert(1)</script>'), 'kind' => 'artifact'])->assertSessionHasErrors('file');
        $this->actingAs(User::factory()->create()->fresh())->get('/files/'.$file->id.'/download')->assertNotFound();
    }
}
