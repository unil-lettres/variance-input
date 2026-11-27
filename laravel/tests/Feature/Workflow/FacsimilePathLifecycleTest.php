<?php

namespace Tests\Feature\Workflow;

use App\Jobs\ProcessFacsimileImage;
use App\Models\Version;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\ImageManager;
use Tests\TestCase;

class FacsimilePathLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private array $ownedPaths = [];

    protected function tearDown(): void
    {
        foreach ($this->ownedPaths as $path) {
            if (is_dir($path)) {
                File::deleteDirectory($path);
            } elseif (is_file($path)) {
                unlink($path);
            }
        }
        parent::tearDown();
    }

    private function fixture(): array
    {
        $user = $this->signInEditor();
        $work = $this->createEditableWork($user);
        $version = Version::factory()->for($work)->create(['folder' => 'fac-'.bin2hex(random_bytes(6))]);
        $relative = "uploads/{$work->author->folder}/{$work->folder}/{$version->folder}";
        $queue = "facsimile_queue/{$work->author->folder}/{$work->folder}/{$version->folder}";
        $paths = [
            'source' => storage_path('app/public/'.$relative),
            'legacy' => base_path('../variance/'.$relative),
            'queue' => storage_path('app/private/'.$queue),
            'backup' => storage_path('app/private/facsimile_backups/'.$version->id),
            'cancel' => storage_path('app/private/facsimile_cancel/'.$version->id.'.flag'),
        ];
        array_push($this->ownedPaths, ...array_values($paths));
        foreach (['source', 'legacy'] as $key) {
            File::ensureDirectoryExists($paths[$key]);
            File::put($paths[$key].'/old.jpg', $key.' original');
        }
        return [$version, $relative, $queue, $paths];
    }

    public function test_reset_process_cancel_restore_and_late_job_keep_the_same_paths(): void
    {
        Queue::fake();
        [$version, $relative, $queue, $paths] = $this->fixture();
        config(['variance.facsimile_max_long_edge' => 60, 'variance.facsimile_thumb_width' => 20]);
        $this->postJson('/api/upload_facsimiles', [
            'version_id' => $version->id, 'reset' => true,
            'images' => [UploadedFile::fake()->image('001.png', 80, 120)],
        ])->assertOk()->assertJsonPath('files_added', 1);

        $this->assertSame('source original', File::get($paths['backup'].'/source/old.jpg'));
        $this->assertSame('legacy original', File::get($paths['backup'].'/legacy/old.jpg'));
        $this->assertFileDoesNotExist($paths['source'].'/old.jpg');
        $job = Queue::pushed(ProcessFacsimileImage::class)->sole();
        $this->assertSame($relative, $job->outputDir);
        $this->assertSame($queue.'/img_'.$version->folder.'_001.png', $job->queuedPath);
        $payload = serialize($job);
        $this->assertStringNotContainsString('ArtifactPaths', $payload);
        $job = unserialize($payload);
        $job->handle(app(ImageManager::class));
        $main = $paths['source'].'/img_'.$version->folder.'_001.jpg';
        $thumb = $paths['source'].'/img_'.$version->folder.'_001_thumb.jpg';
        $this->assertSame([40, 60], array_slice(getimagesize($main), 0, 2));
        $this->assertSame([20, 30], array_slice(getimagesize($thumb), 0, 2));
        $this->assertFalse(Storage::disk('local')->exists($job->queuedPath));

        $this->deleteJson('/api/versions/'.$version->id.'/facsimiles/cancel-upload')
            ->assertOk()->assertJsonPath('restored_previous', true);
        $this->assertSame('source original', File::get($paths['source'].'/old.jpg'));
        $this->assertSame('legacy original', File::get($paths['legacy'].'/old.jpg'));
        $this->assertFileExists($paths['cancel']);
        $this->assertDirectoryDoesNotExist($paths['backup']);
        // A serialized job arriving after cancellation uses the same flag and cannot overwrite restoration.
        Storage::disk('local')->put($job->queuedPath, 'late upload');
        $job->handle(app(ImageManager::class));
        $this->assertFalse(Storage::disk('local')->exists($job->queuedPath));
        $this->assertFileDoesNotExist($main);
        $this->assertSame('source original', File::get($paths['source'].'/old.jpg'));
        $this->postJson('/api/upload_facsimiles', [
            'version_id' => $version->id,
            'images' => [UploadedFile::fake()->image('002.png')],
        ])->assertStatus(409)->assertJsonPath('status', 'cancelled');
    }

    public function test_cancel_without_restoration_does_not_reinstate_the_old_series(): void
    {
        Queue::fake();
        [$version, , , $paths] = $this->fixture();
        $this->postJson('/api/upload_facsimiles', [
            'version_id' => $version->id, 'reset' => true,
            'images' => [UploadedFile::fake()->image('001.png')],
        ])->assertOk();
        $this->deleteJson('/api/versions/'.$version->id.'/facsimiles/cancel-upload', ['restore_previous' => false])
            ->assertOk()->assertJsonPath('restored_previous', false);
        foreach (['source', 'legacy', 'queue', 'backup'] as $key) {
            $this->assertDirectoryDoesNotExist($paths[$key]);
        }
        $this->assertFileExists($paths['cancel']);
    }

    public function test_version_deletion_preserves_other_versions_queue_and_recovery_files(): void
    {
        [$version, , , $paths] = $this->fixture();
        [, , , $neighbour] = $this->fixture();
        // Both versions must remain editable by the actor used for deletion.
        $this->grantWorkEditPermission(auth()->user(), $version->work);
        foreach ([$paths, $neighbour] as $set) {
            foreach (['queue', 'backup'] as $key) {
                File::ensureDirectoryExists($set[$key]);
                File::put($set[$key].'/keep', 'recovery');
            }
            File::ensureDirectoryExists(dirname($set['cancel']));
            File::put($set['cancel'], 'cancelled');
        }
        $this->deleteJson('/api/versions/'.$version->id)->assertOk();
        foreach ($paths as $path) {
            $this->assertFalse(file_exists($path));
        }
        foreach ($neighbour as $path) {
            $this->assertTrue(file_exists($path));
        }
        $this->assertSame('recovery', File::get($neighbour['backup'].'/keep'));
    }
}
