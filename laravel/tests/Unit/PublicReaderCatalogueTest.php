<?php

namespace Tests\Unit;

use App\Services\PublicCatalogue;
use App\Services\PublicComparisonResolver;
use App\Services\PublicReaderCatalogue;
use App\Services\ResolvedPublicComparison;
use PHPUnit\Framework\TestCase;

class PublicReaderCatalogueTest extends TestCase
{
    private function resolved(string $work = 'book', string $comparison = 'published'): ResolvedPublicComparison
    {
        return new ResolvedPublicComparison(
            ['id' => 1, 'name' => 'Author', 'folder' => 'author'],
            ['id' => 2, 'title' => $work, 'folder' => $work],
            ['id' => 3], [], [], '/author/'.$work.'/comparaison/'.$comparison, null,
            ['source.xhtml' => '/private/never-expose.xhtml'],
        );
    }

    private function candidate(string $work = 'book', array $folders = ['published']): array
    {
        return ['a_folder' => 'author', 'w_folder' => $work,
            'w_desc' => '<script>not compact metadata</script>',
            'comparisons' => array_map(fn ($folder) => ['c_folder' => $folder], $folders)];
    }

    public function test_unresolved_or_unavailable_works_never_supply_destinations(): void
    {
        $catalogue = $this->createMock(PublicCatalogue::class);
        $resolver = $this->createStub(PublicComparisonResolver::class);
        $catalogue->expects($this->once())->method('groups')->willReturn(['main' => [$this->candidate('invalid'), $this->candidate('unavailable')], 'allographic' => []]);
        $resolver->method('resolve')->willReturnCallback(fn ($author, $work) => $work === 'invalid' ? null : $this->resolved($work));
        $resolver->method('forWork')->willReturn(['state' => 'unavailable', 'items' => []]);
        $this->assertSame(['main' => [], 'allographic' => []], (new PublicReaderCatalogue($catalogue, $resolver))->forReader($this->resolved()));
    }

    public function test_only_resolver_links_and_compact_metadata_are_exposed_with_actual_current_selection(): void
    {
        $catalogue = $this->createMock(PublicCatalogue::class);
        $resolver = $this->createStub(PublicComparisonResolver::class);
        $catalogue->expects($this->once())->method('groups')->willReturn(['main' => [$this->candidate('book', ['stale', 'published'])], 'allographic' => []]);
        $resolver->method('resolve')->willReturnCallback(fn ($author, $work, $comparison) => $comparison === 'stale' ? null : $this->resolved());
        $resolver->method('forWork')->willReturn(['state' => 'available', 'items' => [
            ['href' => '/reader-preview/author/book/comparaison/published', 'source' => 'A', 'target' => 'B', 'current' => true],
            ['href' => '/reader-preview/author/book/comparaison/selected', 'source' => 'B', 'target' => 'C', 'current' => false],
        ]]);
        $groups = (new PublicReaderCatalogue($catalogue, $resolver))->forReader($this->resolved('book', 'selected'));
        $this->assertSame(['author_id', 'author', 'title', 'items'], array_keys($groups['main'][0]));
        $this->assertSame([false, true], array_column($groups['main'][0]['items'], 'current'));
        $this->assertStringNotContainsString('/private/', json_encode($groups));
        $this->assertStringNotContainsString('<script>', json_encode($groups));
    }

    public function test_browser_includes_works_beyond_first_catalogue_page_and_both_groups(): void
    {
        $catalogue = $this->createMock(PublicCatalogue::class);
        $resolver = $this->createStub(PublicComparisonResolver::class);
        $catalogue->expects($this->never())->method('page');
        $catalogue->expects($this->once())->method('groups')->willReturn(['main' => array_map(fn ($i) => $this->candidate('book'.$i), range(1, 45)), 'allographic' => [$this->candidate('other')]]);
        $resolver->method('resolve')->willReturnCallback(fn ($author, $work) => $this->resolved($work));
        $resolver->method('forWork')->willReturnCallback(fn ($anchor) => ['state' => 'available', 'items' => [
            ['href' => '/reader-preview'.$anchor->href, 'source' => 'A', 'target' => 'B', 'current' => true],
        ]]);
        $groups = (new PublicReaderCatalogue($catalogue, $resolver))->forReader($this->resolved('book45'));
        $this->assertCount(45, $groups['main']);
        $this->assertCount(1, $groups['allographic']);
        $this->assertTrue($groups['main'][44]['items'][0]['current']);
        $this->assertFalse($groups['allographic'][0]['items'][0]['current']);
    }
}
