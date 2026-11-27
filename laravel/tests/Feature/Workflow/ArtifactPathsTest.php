<?php

namespace Tests\Feature\Workflow;

use App\Services\ArtifactPaths;
use App\Services\PublicCatalogueStorage;
use App\Services\PublicReaderFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ArtifactPathsTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = storage_path('artifact-roots-'.bin2hex(random_bytes(6)));
        foreach (['first', 'second'] as $root) {
            File::ensureDirectoryExists($this->directory.'/'.$root.'/author/work/comparison');
            foreach (PublicCatalogueStorage::COMPONENTS as $component) {
                File::put($this->directory.'/'.$root.'/author/work/comparison/'.$component, $root);
            }
        }
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);
        parent::tearDown();
    }

    public function test_both_consumers_follow_root_changes_without_caching_or_moving_files(): void
    {
        $paths = new ArtifactPaths();
        $catalogue = new PublicCatalogueStorage($paths);
        $reader = new PublicReaderFile($paths);
        foreach (['first', 'second'] as $root) {
            config(['public_catalogue.published_root' => $this->directory.'/'.$root]);
            $file = $catalogue->comparisonFiles('author', 'work', 'comparison')['source.xhtml'];
            $this->assertSame($root, file_get_contents($file));
            $this->assertSame($root, $reader->read('author/work/comparison/source.xhtml', 100));
            $this->assertStringStartsWith(realpath($this->directory.'/'.$root).'/', $file);
        }
        $this->assertSame('first', file_get_contents($this->directory.'/first/author/work/comparison/source.xhtml'));
        $this->assertSame('second', file_get_contents($this->directory.'/second/author/work/comparison/source.xhtml'));
        File::deleteDirectory($this->directory.'/second');
        clearstatcache(true);
        $this->assertNull($catalogue->comparisonFiles('author', 'work', 'comparison'));
        $this->assertNull($reader->read('author/work/comparison/source.xhtml', 100));
    }

    public function test_invalid_roots_fail_closed_in_both_consumers(): void
    {
        $paths = new ArtifactPaths();
        $catalogue = new PublicCatalogueStorage($paths);
        $reader = new PublicReaderFile($paths);
        foreach ([null, false, [], '', 'relative/path', "/tmp/invalid\0root",
            $this->directory.'/missing', $this->directory.'/first/author/work/comparison/source.xhtml'] as $root) {
            config(['public_catalogue.published_root' => $root]);
            $this->assertNull($paths->publishedRoot());
            $this->assertNull($catalogue->comparisonFiles('author', 'work', 'comparison'));
            $this->assertNull($reader->read('author/work/comparison/source.xhtml', 100));
        }
    }

    public function test_existing_containment_and_symlink_policies_remain_distinct(): void
    {
        $root = $this->directory.'/first';
        config(['public_catalogue.published_root' => $root]);
        $catalogue = new PublicCatalogueStorage();
        $reader = new PublicReaderFile();
        File::ensureDirectoryExists($root.'/pdf');
        File::put($root.'/pdf/notice originale.pdf', 'PDF fixture');
        $this->assertSame('/uploads/pdf/notice%20originale.pdf', $catalogue->notice([
            'w_pdf' => 'notice originale.pdf', 'w_is_legacy' => false,
        ]));
        $component = $root.'/author/work/comparison/source.xhtml';
        unlink($component);
        symlink($this->directory.'/second/author/work/comparison/source.xhtml', $component);
        clearstatcache(true);
        $this->assertNull($catalogue->comparisonFiles('author', 'work', 'comparison'));
        $this->assertNull($reader->read('author/work/comparison/source.xhtml', 100));
        unlink($component);
        symlink($root.'/author/work/comparison/target.xhtml', $component);
        clearstatcache(true);
        // Catalogue historically allows an alias contained inside its root;
        // media's stricter reader continues rejecting all relative-path symlinks.
        $this->assertNotNull($catalogue->comparisonFiles('author', 'work', 'comparison'));
        $this->assertNull($reader->read('author/work/comparison/source.xhtml', 100));
        $this->assertNull($catalogue->comparisonFiles('..', 'work', 'comparison'));
        $this->assertNull($reader->read('../second/author/work/comparison/source.xhtml', 100));
    }
}
