<?php

namespace Tests\Feature\Workflow;

use App\Models\Author;
use App\Models\Comparison;
use App\Models\Version;
use App\Models\Work;
use App\Services\PublicCatalogueStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class PublicReaderMediaTest extends TestCase
{
    use RefreshDatabase;

    private string $root;
    private string $directory;
    private string $manifest;
    private string $url = '/reader-preview/author/work/comparaison/opaque-pair';
    private Comparison $comparison;
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a9WQAAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = storage_path('public-media-'.bin2hex(random_bytes(6)));
        $this->directory = $this->root.'/author/work/source-with-hyphens';
        File::ensureDirectoryExists($this->directory);
        File::ensureDirectoryExists($this->root.'/author/work/opaque-pair');
        config(['public_catalogue.published_root' => $this->root]);
        $author = Author::factory()->create(['folder' => 'author']);
        $work = Work::factory()->for($author)->create(['folder' => 'work']);
        $source = Version::factory()->for($work)->create(['folder' => 'source-with-hyphens']);
        $target = Version::factory()->for($work)->create(['folder' => 'target-with-hyphens']);
        $this->comparison = Comparison::factory()->create(['source_id' => $source->id, 'target_id' => $target->id,
            'folder' => 'opaque-pair', 'publication_scope' => 'prod']);
        foreach (PublicCatalogueStorage::COMPONENTS as $file) File::put($this->root.'/author/work/opaque-pair/'.$file,
            in_array($file, ['source.xhtml', 'target.xhtml']) ? '<span>Readable text</span>' : '');
        File::put($this->directory.'/page.png', base64_decode(self::PNG));
        $this->manifest = $this->directory.'/images_source_author--work--opaque-pair.json';
        $this->writeManifest([['big' => '/uploads/author/work/source-with-hyphens/page.png']]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    private function writeManifest(mixed $entries): void { File::put($this->manifest, json_encode($entries)); }
    private function imageUrl(int $index = 1): string { return $this->url.'/facsimiles/source/'.$index; }

    public function test_only_resolved_published_manifest_images_are_served_without_a_session(): void
    {
        $response = $this->get($this->imageUrl());
        $response->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame(base64_decode(self::PNG), $response->getContent());
        $this->assertEmpty($response->headers->getCookies());
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->head($this->imageUrl())->assertOk()->assertContent('');
        $this->get($this->url)->assertOk()->assertSee('data-reader-media="source"', false)
            ->assertSee('data-image-count="1"', false)->assertDontSee('source-with-hyphens/page.png', false)
            ->assertSee('Aucun fac-similé disponible');
        File::put($this->directory.'/unlisted.png', base64_decode(self::PNG));
        $this->get($this->url.'/facsimiles/source/unlisted.png')->assertNotFound();
        $this->get($this->imageUrl(2))->assertNotFound();
        $this->get($this->url.'/facsimiles/target/1')->assertNotFound();
    }

    public function test_manifest_order_is_retained_and_revocation_is_checked_on_every_request(): void
    {
        $this->writeManifest([['big' => '/uploads/author/work/source-with-hyphens/missing.png'], ['big' => '/uploads/author/work/source-with-hyphens/page.png']]);
        $this->get($this->imageUrl(1))->assertNotFound();
        $this->get($this->imageUrl(2))->assertOk();
        $this->writeManifest([]);
        $this->get($this->imageUrl(2))->assertNotFound();
        $this->get($this->url)->assertOk()->assertSee('Readable text')->assertDontSee('data-reader-media=', false);
    }

    public function test_jpeg_and_legacy_small_only_manifest_entries_are_supported(): void
    {
        $jpeg = File::get(base_path('tests/Fixtures/public-reader-page.jpg'));
        File::put($this->directory.'/page.jpg', $jpeg);
        $this->writeManifest([['small' => '/uploads/author/work/source-with-hyphens/page.jpg']]);
        $this->get($this->imageUrl())->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertContent($jpeg);
    }

    public function test_external_cross_version_encoded_and_non_image_paths_reject_the_whole_role(): void
    {
        foreach (['https://example.test/x.png', '//example.test/x.png', '/uploads/author/work/target-with-hyphens/page.png',
            '/uploads/author/work/source-with-hyphens/../page.png', '/uploads/author/work/source-with-hyphens/%70age.png',
            '/uploads/author/work/source-with-hyphens/page.png?x=1', '/uploads/author/work/source-with-hyphens/page.svg',
            '/uploads/author/work/source-with-hyphens/nested/page.png', '/storage/uploads/author/work/source-with-hyphens/page.png'] as $url) {
            $this->writeManifest([['big' => '/uploads/author/work/source-with-hyphens/page.png'], ['big' => $url]]);
            $this->get($this->imageUrl())->assertNotFound();
            $this->get($this->url)->assertOk()->assertSee('Readable text')->assertDontSee('data-reader-media=', false);
        }
    }

    public function test_malformed_overlarge_or_non_list_manifests_preserve_text_availability(): void
    {
        foreach (['{', '{}', 'null', '[1]', '"string"', '{"0":{"big":"/uploads/author/work/source-with-hyphens/page.png"}}', str_repeat(' ', 1024 * 1024 + 1)] as $raw) {
            File::put($this->manifest, $raw);
            $this->get($this->imageUrl())->assertNotFound();
            $this->get($this->url)->assertOk()->assertSee('Readable text');
        }
        $this->writeManifest(array_fill(0, 5001, ['big' => '/uploads/author/work/source-with-hyphens/page.png']));
        $this->get($this->imageUrl())->assertNotFound();
    }

    public function test_symlinks_are_rejected_even_when_the_destination_is_in_the_published_root(): void
    {
        rename($this->directory.'/page.png', $this->root.'/other.png');
        symlink($this->root.'/other.png', $this->directory.'/page.png');
        $this->get($this->imageUrl())->assertNotFound();
        unlink($this->directory.'/page.png');rename($this->root.'/other.png', $this->directory.'/page.png');
        rename($this->manifest, $this->root.'/manifest.json');symlink($this->root.'/manifest.json', $this->manifest);
        $this->get($this->imageUrl())->assertNotFound();
        unlink($this->manifest);rename($this->root.'/manifest.json', $this->manifest);
        rename($this->directory, $this->root.'/elsewhere');symlink($this->root.'/elsewhere', $this->directory);
        $this->get($this->imageUrl())->assertNotFound();
        unlink($this->directory);
    }

    public function test_non_image_and_oversized_files_are_not_served_as_images(): void
    {
        foreach (['<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', '<?php echo "secret"; ?>', '<html>Not an image</html>'] as $bytes) {
            File::put($this->directory.'/page.png', $bytes);
            $this->get($this->imageUrl())->assertNotFound()->assertDontSee('secret');
        }
        $file = fopen($this->directory.'/page.png', 'wb');ftruncate($file, 24 * 1024 * 1024 + 1);fclose($file);
        $this->get($this->imageUrl())->assertNotFound();
    }

    public function test_draft_or_incomplete_comparisons_cannot_serve_images(): void
    {
        $this->get($this->imageUrl())->assertOk();
        $this->comparison->update(['publication_scope' => 'dev']);
        $this->get($this->imageUrl())->assertNotFound();
        $this->comparison->update(['publication_scope' => 'prod']);
        unlink($this->root.'/author/work/opaque-pair/r.xhtml');
        $this->get($this->imageUrl())->assertNotFound();
    }

    public function test_media_path_and_environment_guards_run_before_database_access(): void
    {
        DB::flushQueryLog();DB::enableQueryLog();
        foreach (['/admin', '/unexpected'] as $prefix) $this->withHeaders(['X-Forwarded-Prefix' => $prefix])->get($this->imageUrl())->assertNotFound();
        $this->flushHeaders();
        foreach (['production', 'staging'] as $env) {$this->app->instance('env', $env);$this->get($this->imageUrl())->assertNotFound();}
        $this->app->instance('env', 'testing');
        foreach (['0', '01', '-1', '5001', '%31', '%2e%2e', '1/extra'] as $index) $this->get($this->url.'/facsimiles/source/'.$index)->assertNotFound();
        $this->get(str_replace('/author/', '/%61uthor/', $this->imageUrl()))->assertNotFound();
        $this->get('/admin'.$this->imageUrl())->assertNotFound();
        $this->post($this->imageUrl())->assertStatus(405);
        $this->assertSame([], DB::getQueryLog());DB::disableQueryLog();
    }

    private function chapter(array $data = []): int
    {
        return DB::table('chapters')->insertGetId(array_merge(['folder' => 'opaque-pair', 'level' => '1',
            'chapter_parent' => null, 'label_source' => 'Titre source <script>evil()</script>', 'label_target' => 'Titre cible',
            'start_line_source' => '1', 'start_line_target' => 'IV', 'id_tome_source' => 1, 'id_tome_target' => 0], $data));
    }

    public function test_chapters_preserve_both_labels_root_conventions_and_volume_occurrences(): void
    {
        $parent = $this->chapter();
        $this->chapter(['chapter_parent' => $parent, 'level' => '1.1', 'label_source' => 'Enfant']);
        $this->chapter(['chapter_parent' => 0, 'level' => '2', 'label_source' => 'Deuxième racine']);
        $response = $this->get($this->url)->assertOk()->assertSee('Titre source &lt;script&gt;evil()&lt;/script&gt;', false)
            ->assertDontSee('<script>evil()', false)->assertSee('Titre cible')->assertSee('data-source-volume="1"', false)
            ->assertSee('data-target-page="IV"', false)->assertSee('Enfant')->assertSee('Deuxième racine');
        $this->assertSame(3, substr_count($response->getContent(), '<tr data-reader-chapter'));
    }

    public function test_shared_folder_chapters_are_withheld_even_when_the_other_owner_is_a_draft(): void
    {
        $this->chapter();
        Comparison::factory()->create(['folder' => 'opaque-pair', 'publication_scope' => 'dev']);
        $this->get($this->url)->assertOk()->assertSee('Readable text')->assertDontSee('Titre cible')
            ->assertDontSee('data-reader-chapter', false)->assertSee('Le chapitrage n’est pas disponible');
    }

    public function test_orphaned_or_cyclic_chapter_hierarchies_do_not_render_partial_lists(): void
    {
        $id = $this->chapter();$orphan = $this->chapter(['chapter_parent' => 999999]);
        $this->get($this->url)->assertOk()->assertDontSee('data-reader-chapter', false);
        DB::table('chapters')->where('id', $orphan)->update(['chapter_parent' => $id]);
        DB::table('chapters')->where('id', $id)->update(['chapter_parent' => $orphan]);
        $this->get($this->url)->assertOk()->assertDontSee('data-reader-chapter', false);
    }
}
