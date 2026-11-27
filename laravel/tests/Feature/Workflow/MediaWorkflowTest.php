<?php

namespace Tests\Feature\Workflow;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class MediaWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_replacement_and_deletion_remove_only_the_selected_work_media(): void
    {
        $user = $this->signInEditor();
        $work = $this->createEditableWork($user);
        $directories = [public_path('uploads_images'), base_path('../variance/uploads_images'),
            public_path('uploads/pdf'), base_path('../variance/uploads/pdf')];
        $sentinels = [];
        foreach ($directories as $directory) {
            File::ensureDirectoryExists($directory);
            $sentinel = $directory.'/other-'.bin2hex(random_bytes(6));
            File::put($sentinel, 'other work');
            $sentinels[] = $sentinel;
        }
        $oldPaths = [];
        for ($generation = 0; $generation < 2; $generation++) {
            $this->post('/api/works/'.$work->id.'/media', [
                'vignette' => UploadedFile::fake()->image('cover.png', 20, 20),
                'pdf' => UploadedFile::fake()->create('notice.pdf', 8, 'application/pdf'),
            ])->assertOk();
            $work->refresh();
            foreach ($oldPaths as $path) {
                $this->assertFileDoesNotExist($path);
            }
            $oldPaths = [
                $directories[0].'/'.$work->image_url, $directories[1].'/'.$work->image_url,
                $directories[2].'/'.$work->pdf_url, $directories[3].'/'.$work->pdf_url,
            ];
            $this->assertSame(hash_file('sha256', $oldPaths[0]), hash_file('sha256', $oldPaths[1]));
            $this->assertSame(hash_file('sha256', $oldPaths[2]), hash_file('sha256', $oldPaths[3]));
        }
        foreach (['vignette', 'pdf'] as $type) {
            $this->deleteJson('/api/works/'.$work->id.'/media/'.$type)->assertOk();
        }
        foreach ($oldPaths as $path) {
            $this->assertFileDoesNotExist($path);
        }
        $this->assertNull($work->fresh()->image_url);
        $this->assertNull($work->fresh()->pdf_url);
        foreach ($sentinels as $path) {
            $this->assertSame('other work', File::get($path));
            unlink($path);
        }
    }

    public function test_media_uploads_are_mirrored_to_legacy_public_paths(): void
    {
        $user = $this->signInEditor();
        $work = $this->createEditableWork($user, [], [
            'title' => "Page d'amour média",
            'short_title' => 'pdam',
        ]);

        foreach ([
            public_path('uploads_images'),
            public_path('uploads/pdf'),
            base_path('../variance/uploads_images'),
            base_path('../variance/uploads/pdf'),
        ] as $path) {
            File::ensureDirectoryExists($path);
        }

        try {
            $response = $this->post('/api/works/' . $work->id . '/media', [
                'vignette' => UploadedFile::fake()->image('cover.jpg', 16, 16),
                'pdf' => UploadedFile::fake()->create('notice.pdf', 8, 'application/pdf'),
            ]);

            $response->assertOk()
                ->assertJsonPath('success', true);

            $work->refresh();

            $this->assertNotEmpty($work->image_url);
            $this->assertMatchesRegularExpression('/^' . $work->id . '-[A-Za-z0-9]{16}\.pdf$/', $work->pdf_url);

            $publicImage = public_path('uploads_images/' . $work->image_url);
            $legacyImage = base_path('../variance/uploads_images/' . $work->image_url);
            $publicPdf = public_path('uploads/pdf/' . $work->pdf_url);
            $legacyPdf = base_path('../variance/uploads/pdf/' . $work->pdf_url);

            $this->assertFileExists($publicImage);
            $this->assertFileExists($legacyImage);
            $this->assertFileExists($publicPdf);
            $this->assertFileExists($legacyPdf);
            $this->assertSame(filesize($publicImage), filesize($legacyImage));
            $this->assertSame(filesize($publicPdf), filesize($legacyPdf));

            $this->getJson('/works/' . $work->id . '/media')
                ->assertOk()
                ->assertJsonPath('image_url', '/uploads_images/' . $work->image_url)
                ->assertJsonPath('pdf_url', '/uploads/pdf/' . $work->pdf_url);
        } finally {
            $work->refresh();

            if ($work->image_url) {
                @unlink(public_path('uploads_images/' . $work->image_url));
                @unlink(base_path('../variance/uploads_images/' . $work->image_url));
            }

            if ($work->pdf_url) {
                @unlink(public_path('uploads/pdf/' . $work->pdf_url));
                @unlink(base_path('../variance/uploads/pdf/' . $work->pdf_url));
            }
        }
    }

    public function test_media_upload_requires_work_edit_permission(): void
    {
        $owner = $this->signInEditor();
        $work = $this->createEditableWork($owner, [], [
            'title' => 'Média protégé',
            'short_title' => 'mp',
        ]);

        $otherUser = \App\Models\User::factory()->create([
            'name' => 'other-media-editor',
            'full_name' => 'Other Media Editor',
            'is_admin' => false,
        ]);
        $this->actingAs($otherUser);

        $response = $this->postJson('/api/works/' . $work->id . '/media', [
            'vignette' => UploadedFile::fake()->image('cover.jpg', 16, 16),
        ]);

        $response->assertForbidden()
            ->assertJsonPath('error', 'Vous n’avez pas la permission de modifier cette œuvre.');

        $this->assertDatabaseHas('works', [
            'id' => $work->id,
            'image_url' => null,
            'pdf_url' => null,
        ]);
    }
}
