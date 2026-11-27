<?php

namespace Tests\Feature\Workflow;

use App\Models\Author;
use App\Models\Comparison;
use App\Models\Version;
use App\Models\Work;
use App\Services\AdminMaintenanceMode;
use App\Services\PublicCatalogueStorage;
use App\Services\PublicComparisonContentException;
use App\Services\PublicComparisonContentLoader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class PublicReaderPreviewTest extends TestCase
{
    use RefreshDatabase;

    private string $root;
    private string $directory;
    private string $url = '/reader-preview/author/work/comparaison/opaque-pair';
    private Comparison $comparison;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = storage_path('reader-preview-'.bin2hex(random_bytes(6)));
        $this->directory = $this->root.'/author/work/opaque-pair';
        File::ensureDirectoryExists($this->directory);
        config(['public_catalogue.published_root' => $this->root]);
        $author = Author::factory()->create(['folder' => 'author', 'name' => 'Auteur <script>metadata()</script>']);
        $work = Work::factory()->for($author)->create(['folder' => 'work', 'title' => 'Titre <em>littéral</em>']);
        $source = Version::factory()->for($work)->create(['folder' => 'source-with-hyphens', 'name' => 'Édition source']);
        $target = Version::factory()->for($work)->create(['folder' => 'target-with-hyphens', 'name' => 'Édition cible']);
        $this->comparison = Comparison::factory()->create(['source_id' => $source->id, 'target_id' => $target->id,
            'folder' => 'opaque-pair', 'publication_scope' => 'prod', 'number' => 1]);
        foreach (PublicCatalogueStorage::COMPONENTS as $file) File::put($this->directory.'/'.$file, '');
        File::put($this->directory.'/source.xhtml', '<a id="ac_1" href="#bc_1" class="span_c sync" data-tags="">La promenade commence au bord du lac.</a>');
        File::put($this->directory.'/target.xhtml', '<a id="bc_1" href="#ac_1" class="span_c sync" data-tags="">Le voyage commence à la gare.</a>');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    public function test_public_preview_renders_both_texts_and_escaped_metadata_without_session_cookies(): void
    {
        DB::flushQueryLog(); DB::enableQueryLog();
        $response = $this->get($this->url);
        $queries = DB::getQueryLog(); DB::disableQueryLog();
        $response->assertOk()->assertSee('La promenade commence au bord du lac.')
            ->assertSee('Le voyage commence à la gare.')->assertSee('Édition source')->assertSee('Édition cible')
            ->assertSee('data-reader-text="source"', false)->assertSee('data-reader-text="target"', false)
            ->assertSee('href="/catalogue"', false)->assertSee('href="/reader-preview/author/work/comparaison/opaque-pair"', false)
            ->assertSee('Auteur &lt;script&gt;metadata()&lt;/script&gt;', false)
            ->assertSee('Titre &lt;em&gt;littéral&lt;/em&gt;', false)
            ->assertDontSee('<script>metadata()', false)->assertDontSee($this->root, false);
        $this->assertEmpty($response->headers->getCookies());
        $this->assertSame(10, substr_count($response->getContent(), 'data-reader-setting='));
        $response->assertSee('Taille du texte')->assertSee('Interligne')->assertSee('Sans empattement')->assertSee('Contraste')->assertSee('Les réglages d’affichage nécessitent JavaScript');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $csp = $response->headers->get('Content-Security-Policy');
        foreach (["default-src 'none'", "script-src 'self'", "base-uri 'none'", "frame-ancestors 'none'", "form-action 'none'"] as $rule) $this->assertStringContainsString($rule, $csp);
        $this->assertStringNotContainsString('unsafe-inline', $csp);
        $response->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'DENY');
        $this->assertCount(8, $queries); // Reader resolution/chapters/siblings plus catalogue metadata and qualified links.
        foreach ($queries as $query) $this->assertStringStartsWith('select ', strtolower($query['query']));
    }

    public function test_request_boundaries_reject_before_reading_the_database(): void
    {
        DB::flushQueryLog(); DB::enableQueryLog();
        $this->withHeaders(['X-Forwarded-Prefix' => '/admin'])->get($this->url)->assertNotFound();
        $this->withHeaders(['X-Forwarded-Prefix' => '/unexpected'])->get($this->url)->assertNotFound();
        $this->flushHeaders();
        foreach (['production', 'staging'] as $environment) {
            $this->app->instance('env', $environment);
            $this->get($this->url)->assertNotFound();
        }
        $this->app->instance('env', 'testing');
        $this->get('/reader-preview/%61uthor/work/comparaison/opaque-pair')->assertNotFound();
        $this->assertSame([], DB::getQueryLog()); DB::disableQueryLog();
    }

    public function test_variation_inventories_preserve_published_fragments_and_empty_lists_are_explicit(): void
    {
        $replacement = '<li><a id="lbr_00000" class="sync sync-twice" href="#ac_1,#bc_1" data-tags="o, p"><em>promenade</em> → voyage</a></li>';
        File::put($this->directory.'/r.xhtml', $replacement);
        $response = $this->get($this->url);
        $response->assertOk()->assertSee($replacement, false)
            ->assertSee('data-reader-inventory="r"', false)->assertSee('Suppressions')->assertSee('Insertions')
            ->assertSee('Remplacements')->assertSee('Déplacements')->assertSee('Aucune variante dans cet inventaire.')
            ->assertSee('data-variation-filter="o"', false)->assertSee('data-variation-filter="p"', false)
            ->assertSee('sans masquer le texte')->assertSee('nécessitent JavaScript');
        $this->assertSame($replacement, File::get($this->directory.'/r.xhtml'));
        $this->assertSame(3, substr_count($response->getContent(), 'class="reader-inventory-empty"'));
    }

    public function test_an_unsafe_inventory_withholds_all_texts_and_inventories(): void
    {
        File::put($this->directory.'/s.xhtml', '<li><a href="#ac_1">Safe inventory entry</a></li>');
        File::put($this->directory.'/r.xhtml', '<li><a href="https://external.invalid">Unsafe entry</a></li>');
        $this->get($this->url)->assertStatus(422)->assertDontSee('data-reader-inventory=', false)
            ->assertDontSee('Safe inventory entry')->assertDontSee('Unsafe entry')
            ->assertDontSee('La promenade commence')->assertDontSee('data-variation-filter=', false)
            ->assertDontSee('data-reader-setting=', false);
    }

    public function test_encoded_paths_extra_segments_and_other_methods_do_not_resolve_a_reader(): void
    {
        foreach (['%2e%2e', '%252e%252e', 'author%2fprivate', 'author%5cprivate', '%00', 'author.php'] as $author) {
            $this->get('/reader-preview/'.$author.'/work/comparaison/opaque-pair')->assertNotFound();
        }
        $this->get($this->url.'/1')->assertNotFound();
        $this->get($this->url.'/source.xhtml')->assertNotFound();
        $this->get('/reader-preview/.env')->assertNotFound();
        $this->post($this->url)->assertStatus(405);
    }

    public function test_missing_draft_and_incomplete_comparisons_return_not_found(): void
    {
        $this->get(str_replace('opaque-pair', 'missing', $this->url))->assertNotFound();
        $this->comparison->update(['publication_scope' => 'dev']);
        $this->get($this->url)->assertNotFound()->assertDontSee('La promenade commence');
        $this->comparison->update(['publication_scope' => 'prod']);
        unlink($this->directory.'/r.xhtml');
        $this->get($this->url)->assertNotFound();
    }

    public function test_invalid_content_has_an_explicit_page_and_never_displays_one_pane_only(): void
    {
        File::put($this->directory.'/target.xhtml', "<span>Damaged\xc3 text</span>");
        $this->get($this->url)->assertStatus(422)->assertSee('Comparaison non disponible dans cet aperçu')
            ->assertSee('href="/catalogue"', false)->assertDontSee('reader-legacy-link', false)
            ->assertDontSee('La promenade commence')->assertDontSee('Damaged')->assertDontSee('invalid_encoding')
            ->assertDontSee($this->root, false)->assertHeader('X-Content-Type-Options', 'nosniff');
        File::put($this->directory.'/target.xhtml', '</div><script>untrusted()</script>');
        $this->get($this->url)->assertStatus(422)->assertDontSee('untrusted()')->assertDontSee('La promenade commence');
    }

    public function test_publication_changes_return_a_retryable_page_without_internal_details(): void
    {
        $loader = \Mockery::mock(PublicComparisonContentLoader::class);
        $loader->shouldReceive('load')->once()->andThrow(new PublicComparisonContentException('publication_changed'));
        $this->app->instance(PublicComparisonContentLoader::class, $loader);
        $this->get($this->url)->assertStatus(503)->assertHeader('Retry-After', '5')
            ->assertSee('Comparaison momentanément indisponible')->assertDontSee('publication_changed')
            ->assertDontSee('La promenade commence');
    }

    public function test_preview_is_separate_from_editorial_authentication_and_maintenance(): void
    {
        $this->get('/')->assertRedirect();
        $this->get('/login')->assertOk();
        $this->get('/admin'.$this->url)->assertNotFound();
        app(AdminMaintenanceMode::class)->activate('Reader preview test');
        try {
            $this->get($this->url)->assertOk();
            $this->get('/')->assertStatus(503);
        } finally {
            app(AdminMaintenanceMode::class)->deactivate();
        }
    }
}
