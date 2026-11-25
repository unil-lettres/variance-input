<?php

namespace Tests\Feature\Workflow;

use App\Models\Author;
use App\Models\Comparison;
use App\Models\Version;
use App\Models\Work;
use App\Services\PublicCatalogue;
use App\Services\PublicCatalogueStorage;
use App\Services\PublicComparisonResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PublicComparisonResolverTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = storage_path('public-resolver-'.bin2hex(random_bytes(6)));
        File::ensureDirectoryExists($this->root);
        config(['public_catalogue.published_root' => $this->root]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    private function fixture(string $authorFolder = 'author', ?string $scope = 'prod'): array
    {
        $author = Author::factory()->create(['folder' => $authorFolder]);
        $work = Work::factory()->for($author)->create(['folder' => 'same-work', 'is_legacy' => true, 'catalog_group' => 'main']);
        $source = Version::factory()->for($work)->create(['folder' => 'source-with-hyphens', 'name' => 'Première édition']);
        $target = Version::factory()->for($work)->create(['folder' => 'target-with-hyphens', 'name' => 'Édition remaniée']);
        $comparison = Comparison::factory()->create(['source_id' => $source->id, 'target_id' => $target->id,
            'folder' => 'opaque-comparison-key', 'publication_scope' => $scope, 'number' => 0.1, 'prefix_label' => '« Conte »,']);
        $dir = $this->root.'/'.$authorFolder.'/same-work/opaque-comparison-key';
        File::ensureDirectoryExists($dir);
        foreach (PublicCatalogueStorage::COMPONENTS as $file) {
            File::put($dir.'/'.$file, '<p id="'.$file.'">Distinct '.$file.'</p>');
        }
        return compact('author', 'work', 'source', 'target', 'comparison', 'dir');
    }

    private function resolve(string $author = 'author')
    {
        return app(PublicComparisonResolver::class)->resolve($author, 'same-work', 'opaque-comparison-key');
    }

    public function test_resolves_relations_and_opaque_hyphenated_identifiers_without_side_effects(): void
    {
        $f = $this->fixture();
        File::ensureDirectoryExists($this->root.'/pdf');
        File::put($this->root.'/pdf/'.$f['work']->id.'.pdf', '%PDF synthetic');
        $f['work']->update(['pdf_url' => null]);
        $php = '<?php file_put_contents('.var_export($this->root.'/executed', true).', "bad"); ?>';
        File::put($f['dir'].'/source.xhtml', $php);
        $files = collect(File::allFiles($this->root))->mapWithKeys(fn ($p) => [$p->getPathname() => hash_file('sha256', $p->getPathname())])->all();
        $before = [];
        foreach (['authors', 'works', 'versions', 'comparisons'] as $table) {
            $before[$table] = DB::table($table)->orderBy('id')->get()->toJson();
        }
        Bus::fake(); Queue::fake();
        Cache::shouldReceive('put', 'add', 'forever', 'remember', 'rememberForever', 'forget', 'flush', 'increment', 'decrement')->never();
        DB::flushQueryLog(); DB::enableQueryLog();
        $resolved = $this->resolve();
        $queries = DB::getQueryLog(); DB::disableQueryLog();
        $this->assertNotNull($resolved);
        $this->assertSame($f['source']->id, $resolved->source['id']);
        $this->assertSame('source-with-hyphens', $resolved->source['folder']);
        $this->assertSame($f['target']->id, $resolved->target['id']);
        $this->assertSame('Édition remaniée', $resolved->target['name']);
        $this->assertSame('« Conte »,', $resolved->comparison['prefix_label']);
        $this->assertEquals(0.1, $resolved->comparison['number']);
        $this->assertSame('/author/same-work/comparaison/opaque-comparison-key', $resolved->href);
        $this->assertSame('/uploads/pdf/'.$f['work']->id.'.pdf', $resolved->notice);
        foreach (PublicCatalogueStorage::COMPONENTS as $file) {
            $this->assertSame(realpath($f['dir'].'/'.$file), $resolved->componentPath($file));
        }
        $this->assertNull($resolved->componentPath('../private'));
        $this->assertStringNotContainsString($this->root, json_encode($resolved, JSON_UNESCAPED_SLASHES));
        $this->assertCount(1, $queries);
        $this->assertStringStartsWith('select ', strtolower($queries[0]['query']));
        foreach ($before as $table => $rows) {
            $this->assertSame($rows, DB::table($table)->orderBy('id')->get()->toJson());
        }
        foreach ($files as $path => $hash) {
            $this->assertSame($hash, hash_file('sha256', $path));
        }
        $this->assertFileDoesNotExist($this->root.'/executed');
        Bus::assertNothingDispatched(); Queue::assertNothingPushed();
    }

    public function test_author_qualifies_work_and_comparison_folders(): void
    {
        $one = $this->fixture('one'); $two = $this->fixture('two');
        $this->assertSame($one['work']->id, $this->resolve('one')->work['id']);
        $this->assertSame($two['work']->id, $this->resolve('two')->work['id']);
        $this->assertNull($this->resolve('missing'));
        $this->assertNull($this->resolve('ONE'));
    }

    public function test_scope_policy_matches_catalogue_including_stale_mirrors(): void
    {
        $f = $this->fixture();
        foreach (['prod', null, 'dev', '', 'other', 'PROD'] as $scope) {
            $f['comparison']->update(['publication_scope' => $scope]);
            $allowed = $scope === null || $scope === 'prod';
            $this->assertSame($allowed, $this->resolve() !== null, var_export($scope, true));
            $this->assertCount($allowed ? 1 : 0, app(PublicCatalogue::class)->page()['main']);
        }
    }

    public function test_rejects_cross_work_targets_and_duplicate_identities_before_scope_filtering(): void
    {
        $f = $this->fixture(); $other = $this->fixture('other');
        $f['comparison']->update(['target_id' => $other['target']->id]);
        $this->assertNull($this->resolve());
        $f['comparison']->update(['target_id' => null]);
        $this->assertNull($this->resolve());
        $f['comparison']->update(['target_id' => $f['target']->id]);
        $this->assertNotNull($this->resolve());
        $duplicate = $f['comparison']->replicate();
        $duplicate->publication_scope = 'dev'; $duplicate->save();
        $this->assertNull($this->resolve());
    }

    public function test_rejects_duplicate_work_folders_with_the_same_comparison_key(): void
    {
        $f = $this->fixture();
        $work = Work::factory()->for($f['author'])->create(['folder' => 'same-work']);
        $s = Version::factory()->for($work)->create(); $t = Version::factory()->for($work)->create();
        Comparison::factory()->create(['source_id' => $s->id, 'target_id' => $t->id,
            'folder' => 'opaque-comparison-key', 'publication_scope' => 'prod']);
        $this->assertNull($this->resolve());
    }

    public function test_requires_every_regular_component_and_never_falls_back_to_editorial_files(): void
    {
        $f = $this->fixture();
        foreach (PublicCatalogueStorage::COMPONENTS as $file) {
            $contents = File::get($f['dir'].'/'.$file);
            unlink($f['dir'].'/'.$file);
            $this->assertNull($this->resolve(), $file);
            mkdir($f['dir'].'/'.$file);
            $this->assertNull($this->resolve(), 'directory '.$file);
            rmdir($f['dir'].'/'.$file); File::put($f['dir'].'/'.$file, $contents);
        }
        foreach ([$this->root.'/missing', '', null, '.', 'relative', $this->root."\0", $f['dir'].'/source.xhtml'] as $root) {
            config(['public_catalogue.published_root' => $root]);
            $this->assertNull($this->resolve());
        }
    }

    public function test_rejects_escaping_file_and_directory_symlinks(): void
    {
        $f = $this->fixture();
        $outside = $this->root.'-outside'; File::ensureDirectoryExists($outside);
        try {
            File::put($outside.'/source.xhtml', 'Private text');
            unlink($f['dir'].'/source.xhtml'); symlink($outside.'/source.xhtml', $f['dir'].'/source.xhtml');
            $this->assertNull($this->resolve());
            unlink($f['dir'].'/source.xhtml');
            File::put($f['dir'].'/source.xhtml', 'Restored public text');
            $this->assertNotNull($this->resolve());
            rename($this->root.'/author', $outside.'/author');
            symlink($outside.'/author', $this->root.'/author');
            $this->assertNull($this->resolve());
            unlink($this->root.'/author');
        } finally {
            File::deleteDirectory($outside);
        }
    }

    public function test_rejects_decoded_and_encoded_path_manipulation_without_querying(): void
    {
        $resolver = app(PublicComparisonResolver::class);
        DB::flushQueryLog(); DB::enableQueryLog();
        foreach (['', '.', '..', 'a/b', 'a\\b', "a\0b", '%2f', '%252e%252e', 'author?x', "author\n", str_repeat('x', 256)] as $bad) {
            $this->assertNull($resolver->resolve($bad, 'work', 'pair'));
            $this->assertNull($resolver->resolve('author', $bad, 'pair'));
            $this->assertNull($resolver->resolve('author', 'work', $bad));
        }
        $this->assertSame([], DB::getQueryLog()); DB::disableQueryLog();
    }
}
