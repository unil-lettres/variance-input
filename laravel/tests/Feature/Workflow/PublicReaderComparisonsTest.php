<?php

namespace Tests\Feature\Workflow;

use App\Models\{Author, Work, Version, Comparison};
use App\Services\{PublicCatalogue, PublicCatalogueStorage, PublicComparisonResolver};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, File};
use Tests\TestCase;

class PublicReaderComparisonsTest extends TestCase
{
    use RefreshDatabase;

    private string $root;
    private Work $work;
    private Comparison $current;
    private string $url = '/reader-preview/author/work/comparaison/current';

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = storage_path('reader-switching-'.bin2hex(random_bytes(6)));
        File::ensureDirectoryExists($this->root);
        config(['public_catalogue.published_root' => $this->root]);
        $author = Author::factory()->create(['folder' => 'author', 'name' => 'Auteur']);
        $this->work = Work::factory()->for($author)->create(['folder' => 'work', 'title' => 'Œuvre', 'is_legacy' => false]);
        $this->current = $this->pair($this->work, 'current', ['number' => 1]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    private function pair(Work $work, string $folder, array $attributes = [], bool $files = true): Comparison
    {
        $source = Version::factory()->for($work)->create(['folder' => 'source-'.$folder, 'name' => 'Source '.$folder]);
        $target = Version::factory()->for($work)->create(['folder' => 'target-'.$folder, 'name' => 'Cible '.$folder]);
        $comparison = Comparison::factory()->create(array_replace(['folder' => $folder, 'source_id' => $source->id,
            'target_id' => $target->id, 'number' => 2, 'sort_order' => null, 'prefix_label' => 'Auto', 'publication_scope' => 'prod'], $attributes));
        if ($files) {
            $dir = $this->root.'/'.$work->author->folder.'/'.$work->folder.'/'.$folder;
            File::ensureDirectoryExists($dir);
            foreach (PublicCatalogueStorage::COMPONENTS as $component) File::put($dir.'/'.$component,
                in_array($component, ['source.xhtml', 'target.xhtml']) ? '<span>'.$component.' '.$folder.'</span>' : '');
        }
        return $comparison;
    }

    private function choices(): array
    {
        $resolver = app(PublicComparisonResolver::class);
        return $resolver->forWork($resolver->resolve('author', 'work', 'current'));
    }

    public function test_only_complete_public_pairs_of_this_exact_work_are_listed(): void
    {
        $this->pair($this->work, 'public-pair-with-hyphens');
        $this->pair($this->work, 'legacy-null', ['publication_scope' => null]);
        foreach (['dev', '', 'unknown', 'Prod'] as $i => $scope) $this->pair($this->work, 'hidden-'.$i, ['publication_scope' => $scope]);
        $this->pair($this->work, 'missing-files', [], false);
        $this->pair($this->work, 'bad.folder');
        $other = Work::factory()->for($this->work->author)->create(['folder' => 'other-work']);
        $foreign = $this->pair($other, 'other-pair');
        $this->pair($this->work, 'cross-work', ['target_id' => $foreign->target_id]);
        // Same route prefix, but a different work record. Never borrow its pairs.
        $alias = Work::factory()->for($this->work->author)->create(['folder' => 'work']);
        $this->pair($alias, 'other-owner');
        $choices = $this->choices();
        $this->assertSame('available', $choices['state']);
        $this->assertSame(['current', 'public-pair-with-hyphens', 'legacy-null'], array_map(fn ($x) => basename($x['href']), $choices['items']));
        $this->assertSame([true, false, false], array_column($choices['items'], 'current'));
        $body = $this->get($this->url)->assertOk();
        foreach (['hidden-', 'missing-files', 'bad.folder', 'cross-work'] as $value) $body->assertDontSee($value);
        // The new catalogue spans works; the metadata selector remains work-local.
        $document = new \DOMDocument();
        $document->loadHTML($body->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        $xpath = new \DOMXPath($document);
        $this->assertSame(0, $xpath->query('//section[@id="reader-context-bar"]//a[contains(@href,"other-owner") or contains(@href,"other-pair")]')->length);
        $body->assertSee('href="/reader-preview/author/other-work/comparaison/other-pair"', false);
    }

    public function test_ambiguous_identity_is_excluded_even_when_the_conflict_is_a_draft_or_other_work(): void
    {
        $this->pair($this->work, 'duplicate');
        $this->pair($this->work, 'duplicate', ['publication_scope' => 'dev']);
        $this->pair($this->work, 'other-collision');
        $work = Work::factory()->for($this->work->author)->create(['folder' => 'work']);
        $this->pair($work, 'other-collision', ['publication_scope' => 'dev']);
        $this->assertCount(1, $this->choices()['items']);
        $this->get(str_replace('/current', '/duplicate', $this->url))->assertNotFound();
        $this->get(str_replace('/current', '/other-collision', $this->url))->assertNotFound();
    }

    public function test_number_sort_order_nulls_and_ties_match_catalogue_order_and_labels(): void
    {
        $this->current->update(['number' => 9, 'sort_order' => null]);
        $this->pair($this->work, 'first', ['number' => 0.1, 'sort_order' => 0, 'prefix_label' => '« Conte »,']);
        $this->pair($this->work, 'tie-a', ['number' => 3, 'sort_order' => 2]);
        $this->pair($this->work, 'tie-b', ['number' => 4, 'sort_order' => 2]);
        $this->pair($this->work, 'last', ['number' => null]);
        $items = $this->choices()['items'];
        $this->assertSame(['first', 'tie-a', 'tie-b', 'current', 'last'], array_map(fn ($x) => basename($x['href']), $items));
        $this->assertSame('0.1. « Conte », Source first', $items[0]['source']);
        $this->assertSame('5. Source last', $items[4]['source']);
        $catalogue = app(PublicCatalogue::class)->page()['main'][0]['comparisons'];
        $this->assertSame(array_column($catalogue, 'label'), array_column($items, 'source'));
        $this->assertSame(array_column($catalogue, 't_name'), array_column($items, 'target'));
    }

    public function test_legacy_prefixes_and_missing_numbers_keep_catalogue_spelling(): void
    {
        $this->work->update(['is_legacy' => true]);
        $this->current->update(['prefix_label' => " Auto  ", 'number' => null]);
        $this->pair($this->work, 'second', ['prefix_label' => '« Première »', 'number' => 0.2]);
        $items = $this->choices()['items'];
        $this->assertSame(['0.2. « Première » Source second', ' Auto  Source current'], array_column($items, 'source'));
        $this->assertSame(array_column(app(PublicCatalogue::class)->page()['main'][0]['comparisons'], 'label'), array_column($items, 'source'));
    }

    public function test_escaped_labels_and_direct_preview_links_are_available_without_script(): void
    {
        $pair = $this->pair($this->work, 'second');
        Version::find($pair->source_id)->update(['name' => '<script>bad()</script>']);
        Version::find($pair->target_id)->update(['name' => 'Cible & <b>littérale</b>']);
        $this->get($this->url)->assertOk()->assertSee('aria-label="Comparaisons de cette œuvre"', false)
            ->assertSee('href="/reader-preview/author/work/comparaison/second"', false)
            ->assertSee('aria-current="page"', false)->assertSee('id="reader-comparison-current"', false)->assertSee('1. Source current → Cible current')
            ->assertSee('&lt;script&gt;bad()&lt;/script&gt;', false)->assertDontSee('<script>bad()', false)
            ->assertSee('Cible &amp; &lt;b&gt;littérale&lt;/b&gt;', false)->assertDontSee($this->root, false);
    }

    public function test_revocation_and_missing_components_are_rechecked_when_a_choice_is_opened(): void
    {
        $pair = $this->pair($this->work, 'second');
        $url = str_replace('/current', '/second', $this->url);
        $this->get($this->url)->assertSee($url, false);
        $pair->update(['publication_scope' => 'dev']);
        $this->get($url)->assertNotFound();
        $this->get($this->url)->assertDontSee($url, false);
        $pair->update(['publication_scope' => 'prod']);
        unlink($this->root.'/author/work/second/r.xhtml');
        $this->get($url)->assertNotFound();
        $this->get($this->url)->assertDontSee($url, false);
    }

    public function test_a_rejected_text_still_offers_other_published_comparisons(): void
    {
        $this->pair($this->work, 'second');
        File::put($this->root.'/author/work/current/source.xhtml', "<span>Bad\xc3 text</span>");
        $this->get($this->url)->assertStatus(422)->assertSee('href="/reader-preview/author/work/comparaison/second"', false)
            ->assertDontSee('data-reader-text=', false);
        $this->get(str_replace('/current', '/second', $this->url))->assertOk()->assertSee('source.xhtml second');
    }

    public function test_choice_lookup_is_one_bounded_select_without_writes_or_content_validation(): void
    {
        $this->pair($this->work, 'second');
        File::put($this->root.'/author/work/second/source.xhtml', '<?php unsafe(); ?>');
        $resolver = app(PublicComparisonResolver::class);
        $current = $resolver->resolve('author', 'work', 'current');
        $before = collect(File::allFiles($this->root))->mapWithKeys(fn ($p) => [$p->getPathname() => hash_file('sha256', $p)])->all();
        DB::flushQueryLog(); DB::enableQueryLog();
        $items = $resolver->forWork($current)['items'];
        $queries = DB::getQueryLog(); DB::disableQueryLog();
        $this->assertCount(1, $queries);$this->assertStringStartsWith('select ', strtolower($queries[0]['query']));
        $this->assertCount(2, $items);
        foreach ($before as $path => $hash) $this->assertSame($hash, hash_file('sha256', $path));
        $this->get(str_replace('/current', '/second', $this->url))->assertStatus(422)->assertDontSee('unsafe()');
    }

    public function test_oversized_candidate_set_withholds_choices_without_truncation_or_hiding_text(): void
    {
        $rows = [];
        for ($i = 0; $i < PublicComparisonResolver::MAX_WORK_COMPARISONS; $i++) $rows[] = [
            'folder' => 'extra-'.$i, 'source_id' => $this->current->source_id, 'target_id' => $this->current->target_id,
            'number' => 2, 'publication_scope' => 'dev'];
        DB::table('comparisons')->insert($rows);
        $this->assertSame(['state' => 'unavailable', 'items' => []], $this->choices());
        $this->get($this->url)->assertOk()->assertSee('source.xhtml current')
            ->assertSee('Les autres comparaisons ne sont pas disponibles')->assertDontSee('class="reader-comparisons"', false);
    }

    public function test_one_eligible_comparison_has_no_unnecessary_switcher(): void
    {
        $this->get($this->url)->assertOk()->assertDontSee('class="reader-comparisons"', false)->assertSee('source.xhtml current');
    }
}
