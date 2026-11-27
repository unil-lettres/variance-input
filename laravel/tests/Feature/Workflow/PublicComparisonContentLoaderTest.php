<?php

namespace Tests\Feature\Workflow;

use App\Services\PublicCatalogueStorage;
use App\Services\PublicComparisonContentException;
use App\Services\PublicComparisonContentLoader;
use App\Services\PublicComparisonMarkup;
use App\Services\ResolvedPublicComparison;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class PublicComparisonContentLoaderTest extends TestCase
{
    private string $root;
    private string $dir;
    private ResolvedPublicComparison $comparison;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = storage_path('content-loader-'.bin2hex(random_bytes(6)));
        $this->dir = $this->root.'/author/work/pair';
        File::ensureDirectoryExists($this->dir);
        config(['public_catalogue.published_root' => $this->root]);
        foreach (PublicCatalogueStorage::COMPONENTS as $file) {
            File::put($this->dir.'/'.$file, '<li>Alpha</li>');
        }
        File::put($this->dir.'/source.xhtml', '<span>Édition originale <em>été</em></span>');
        File::put($this->dir.'/target.xhtml', '<span>Édition remaniée <sup>2</sup></span>');
        $this->comparison = new ResolvedPublicComparison(
            ['folder' => 'author'], ['folder' => 'work'], ['folder' => 'pair'], [], [],
            '/author/work/comparaison/pair', null,
            (new PublicCatalogueStorage)->comparisonFiles('author', 'work', 'pair'),
        );
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    private function loader(?PublicCatalogueStorage $storage = null, int $perFile = 4194304, int $total = 16777216): PublicComparisonContentLoader
    {
        return new PublicComparisonContentLoader($storage ?? new PublicCatalogueStorage, new PublicComparisonMarkup, $perFile, $total);
    }

    private function rejected(callable $load, string $reason): void
    {
        try {
            $load();
            $this->fail('Expected explicit content rejection.');
        } catch (PublicComparisonContentException $error) {
            $this->assertSame($reason, $error->reason);
            $this->assertSame('Published comparison content is unavailable.', $error->getMessage());
            $this->assertStringNotContainsString($this->root, $error->getMessage());
        }
    }

    public function test_reads_complete_asymmetric_text_without_mutating_files_and_allows_empty_variations(): void
    {
        File::put($this->dir.'/d.xhtml', '');
        $before = [];
        foreach (PublicCatalogueStorage::COMPONENTS as $file) {
            $before[$file] = hash_file('sha256', $this->dir.'/'.$file);
        }
        $result = $this->loader()->load($this->comparison);
        $this->assertSame('<span>Édition originale <em>été</em></span>', $result->componentHtml('source.xhtml'));
        $this->assertSame('<span>Édition remaniée <sup>2</sup></span>', $result->componentHtml('target.xhtml'));
        $this->assertSame('', $result->componentHtml('d.xhtml'));
        $this->assertNull($result->componentHtml('../private'));
        $this->assertSame($before, $result->sha256);
        foreach ($before as $file => $hash) {
            $this->assertSame($hash, hash_file('sha256', $this->dir.'/'.$file));
            $this->assertSame(filesize($this->dir.'/'.$file), $result->byteSizes[$file]);
        }
        $this->assertStringNotContainsString($this->root, json_encode($result));
        $this->assertStringNotContainsString('originale', json_encode($result));
    }

    public function test_never_executes_corpus_php_or_returns_a_partly_accepted_comparison(): void
    {
        File::put($this->dir.'/target.xhtml', '<?php file_put_contents('.var_export($this->root.'/executed', true).', "bad"); ?>');
        $this->rejected(fn () => $this->loader()->load($this->comparison), 'unsupported_markup');
        $this->assertFileDoesNotExist($this->root.'/executed');
    }

    public function test_rejects_changed_missing_and_escaping_paths_since_resolution(): void
    {
        unlink($this->dir.'/source.xhtml');
        $this->rejected(fn () => $this->loader()->load($this->comparison), 'file_unavailable');
        $outside = $this->root.'-outside'; File::put($outside, 'Private');
        try {
            symlink($outside, $this->dir.'/source.xhtml');
            $this->rejected(fn () => $this->loader()->load($this->comparison), 'file_unavailable');
        } finally {
            unlink($this->dir.'/source.xhtml'); unlink($outside);
        }
    }

    public function test_rejects_in_place_changes_after_an_earlier_component_was_read(): void
    {
        $path = $this->dir.'/d.xhtml';
        $storage = new class($path) extends PublicCatalogueStorage {
            private int $calls = 0;
            public function __construct(private string $path) { parent::__construct(); }
            public function comparisonFiles(string $author, string $work, string $comparison): ?array
            {
                if (++$this->calls === 3) {
                    $mtime = filemtime($this->path);
                    file_put_contents($this->path, '<li>Bravo</li>');
                    touch($this->path, $mtime);
                }
                return parent::comparisonFiles($author, $work, $comparison);
            }
        };
        $this->rejected(fn () => $this->loader($storage)->load($this->comparison), 'publication_changed');
    }

    public function test_rejects_atomic_replacement_of_an_open_component(): void
    {
        $path = $this->dir.'/d.xhtml';
        $storage = new class($path) extends PublicCatalogueStorage {
            private int $calls = 0;
            public function __construct(private string $path) { parent::__construct(); }
            public function comparisonFiles(string $author, string $work, string $comparison): ?array
            {
                if (++$this->calls === 3) {
                    file_put_contents($this->path.'.new', '<li>Bravo</li>');
                    rename($this->path.'.new', $this->path);
                }
                return parent::comparisonFiles($author, $work, $comparison);
            }
        };
        $this->rejected(fn () => $this->loader($storage)->load($this->comparison), 'publication_changed');
    }

    public function test_enforces_each_size_bound_and_never_truncates(): void
    {
        $largest = max(array_map(fn ($file) => filesize($this->dir.'/'.$file), PublicCatalogueStorage::COMPONENTS));
        $total = array_sum(array_map(fn ($file) => filesize($this->dir.'/'.$file), PublicCatalogueStorage::COMPONENTS));
        $this->assertNotNull($this->loader(null, $largest, $total)->load($this->comparison));
        $this->rejected(fn () => $this->loader(null, $largest - 1, $total)->load($this->comparison), 'content_too_large');
        $this->rejected(fn () => $this->loader(null, $largest, $total - 1)->load($this->comparison), 'content_too_large');
    }

    public function test_rejects_invalid_utf8_and_empty_source_without_lossy_conversion(): void
    {
        File::put($this->dir.'/source.xhtml', "<span>Broken\xc3 text</span>");
        $hash = hash_file('sha256', $this->dir.'/source.xhtml');
        $this->rejected(fn () => $this->loader()->load($this->comparison), 'invalid_encoding');
        $this->assertSame($hash, hash_file('sha256', $this->dir.'/source.xhtml'));
        File::put($this->dir.'/source.xhtml', " \n");
        $this->rejected(fn () => $this->loader()->load($this->comparison), 'empty_text');
    }
}
