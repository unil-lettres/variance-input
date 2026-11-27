<?php

namespace Tests\Feature\Workflow;

use App\Models\Comparison;
use App\Models\Version;
use App\Services\LegacyExportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use ZipArchive;

class EditorialArtifactPathsTest extends TestCase
{
    use RefreshDatabase;

    public static function inputLocations(): array
    {
        return ['editorial preferred' => [0], 'public alias fallback' => [1], 'mirror fallback' => [2]];
    }

    #[DataProvider('inputLocations')]
    public function test_launch_preserves_input_precedence_bytes_and_remote_paths(int $firstAvailable): void
    {
        $user = $this->signInEditor();
        $work = $this->createEditableWork($user);
        $token = bin2hex(random_bytes(6));
        $source = Version::factory()->for($work)->create(['folder' => 'src-'.$token]);
        $target = Version::factory()->for($work)->create(['folder' => 'tgt-'.$token]);
        $originals = [];
        foreach ([$source, $target] as $version) {
            $locations = [
                storage_path("app/public/uploads/versions/{$version->folder}.xml"),
                public_path("uploads/versions/{$version->folder}.xml"),
                base_path("../variance/uploads/versions/{$version->folder}.xml"),
            ];
            foreach (array_slice($locations, $firstAvailable, null, true) as $index => $path) {
                File::ensureDirectoryExists(dirname($path));
                $originals[$path] = '<TEI><text><body><p>Édition '.$version->folder.' copie '.$index.'</p></body></text></TEI>';
                File::put($path, $originals[$path]);
            }
        }
        Http::fake(['http://medite:5000/run_diff2' => Http::response(['task_id' => 'synthetic-task'])]);
        $response = $this->postJson('/api/run_medite', [
            'source_version' => $source->id, 'target_version' => $target->id,
            'work_id' => $work->id, 'lg_pivot' => 7, 'ratio' => 15,
        ])->assertOk();
        $id = $response->json('comparison_id');
        $output = "/app/uploads/{$work->author->folder}/{$work->folder}/comparisons/{$id}";
        Http::assertSent(fn ($request) =>
            $request['source_filename'] === "/app/uploads/__medite_inputs/{$id}/{$source->folder}.xml"
            && $request['target_filename'] === "/app/uploads/__medite_inputs/{$id}/{$target->folder}.xml"
            && $request['xhtml_output_dir'] === $output
            && $request['output_xml'] === $output."/{$source->folder}-{$target->folder}.xml"
        );
        foreach ([$source, $target] as $version) {
            $staged = base_path("../variance/uploads/__medite_inputs/{$id}/{$version->folder}.xml");
            $this->assertSame('<TEI><text><body><p>Édition '.$version->folder.' copie '.$firstAvailable.'</p></body></text></TEI>', File::get($staged));
        }
        foreach ($originals as $path => $contents) {
            $this->assertSame($contents, File::get($path), 'Staging must not overwrite any source copy.');
        }

        // Cleanup shares the staging contract, but must not delete another job or the version sources.
        $neighbour = $id + 10000;
        foreach ([storage_path('app/public'), base_path('../variance')] as $root) {
            foreach ([$id, $neighbour] as $comparisonId) {
                $directory = "{$root}/uploads/__medite_inputs/{$comparisonId}";
                File::ensureDirectoryExists($directory);
                File::put($directory.'/keep.xml', 'fixture');
            }
        }
        $this->deleteJson('/comparisons/'.$id)->assertOk();
        foreach ([storage_path('app/public'), base_path('../variance')] as $root) {
            $this->assertDirectoryDoesNotExist("{$root}/uploads/__medite_inputs/{$id}");
            $this->assertSame('fixture', File::get("{$root}/uploads/__medite_inputs/{$neighbour}/keep.xml"));
        }
        foreach ($originals as $path => $contents) {
            $this->assertSame($contents, File::get($path));
        }
    }

    public function test_missing_input_does_not_send_a_medite_request(): void
    {
        $user = $this->signInEditor();
        $work = $this->createEditableWork($user);
        $source = Version::factory()->for($work)->create(['folder' => 'missing-'.bin2hex(random_bytes(6))]);
        $target = Version::factory()->for($work)->create(['folder' => 'present-'.bin2hex(random_bytes(6))]);
        $this->writeVersionXml($target);
        Http::fake();
        $this->postJson('/api/run_medite', [
            'source_version' => $source->id, 'target_version' => $target->id,
            'work_id' => $work->id, 'lg_pivot' => 7, 'ratio' => 15,
        ])->assertUnprocessable()->assertJsonPath('message', "Comparaison refusée : le fichier TEI-XML de la version « {$source->name} » est introuvable.");
        Http::assertNothingSent();
    }

    public function test_public_alias_draft_is_usable_for_export_and_publication_without_moving_it(): void
    {
        $user = $this->signInEditor();
        $work = $this->createEditableWork($user);
        $source = Version::factory()->for($work)->create();
        $target = Version::factory()->for($work)->create();
        $comparison = Comparison::factory()->create([
            'source_id' => $source->id, 'target_id' => $target->id,
            'created_by' => $user->id, 'folder' => 'fallback-'.bin2hex(random_bytes(6)),
            'publication_scope' => 'dev',
        ]);
        $draft = $this->writeComparisonArtifacts($comparison);
        $alias = public_path("uploads/{$work->author->folder}/{$work->folder}/comparisons/{$comparison->id}");
        File::ensureDirectoryExists(dirname($alias));
        $this->assertTrue(File::copyDirectory($draft, $alias));
        $this->assertTrue(File::deleteDirectory($draft));
        $original = File::get($alias.'/source.xhtml');
        $service = app(LegacyExportService::class);
        $export = $service->createExportForComparison($comparison);
        $this->assertSame('ready', $export['status']);
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($service->absolutePathFromSnapshot($export)));
        $this->assertSame($original, $zip->getFromName($comparison->folder.'/source.xhtml'));
        $zip->close();

        $this->postJson('/api/publish_xhtml', [
            'comparison_id' => $comparison->id, 'destination' => 'prod',
        ])->assertOk()->assertJsonPath('missing_files', []);
        $this->assertSame('prod', $comparison->fresh()->publication_scope);
        $this->assertSame($original, File::get($alias.'/source.xhtml'));
        $this->assertDirectoryDoesNotExist($draft);
        foreach ([storage_path('app/public'), base_path('../variance')] as $root) {
            $this->assertFileExists("{$root}/uploads/{$work->author->folder}/{$work->folder}/{$comparison->folder}/source.xhtml");
        }
    }
}
