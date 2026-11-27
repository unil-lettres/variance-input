<?php

namespace Tests\Feature\Workflow;

use App\Models\Author;
use App\Models\Work;
use App\Models\Version;
use App\Models\Comparison;
use App\Services\PublicCatalogue;
use App\Services\PublicCatalogueStorage;
use App\Services\AdminMaintenanceMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class PublicCatalogueTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = storage_path('catalogue-test-'.bin2hex(random_bytes(6)));
        File::makeDirectory($this->root, 0755, true);
        config(['public_catalogue.published_root' => $this->root]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    private function work(string $title, array $attributes = [], ?Author $author = null): Work
    {
        $author ??= Author::factory()->create(['order' => 1]);
        return Work::factory()->for($author)->create(array_merge(['title' => $title, 'catalog_group' => 'main', 'is_legacy' => false], $attributes));
    }

    private function comparison(Work $work, array $attributes = [], bool $files = true): Comparison
    {
        $source = Version::factory()->for($work)->create(['name' => 'Source']);
        $target = Version::factory()->for($work)->create(['name' => 'Target']);
        $comparison = Comparison::factory()->create(array_merge([
            'source_id' => $source->id, 'target_id' => $target->id,
            'folder' => 'comparison-'.$source->id.'-'.$target->id,
            'number' => 1, 'prefix_label' => 'Auto', 'publication_scope' => 'prod',
        ], $attributes));
        if ($files) {
            $dir = $this->root.'/'.$work->author->folder.'/'.$work->folder.'/'.$comparison->folder;
            File::ensureDirectoryExists($dir);
            foreach (PublicCatalogueStorage::COMPONENTS as $file) {
                File::put($dir.'/'.$file, '<p>Synthetic text</p>');
            }
        }
        return $comparison;
    }

    public function test_public_preview_requires_complete_published_files_and_excludes_explicit_drafts(): void
    {
        $published = $this->work('Published <title>');
        $comparison = $this->comparison($published);
        $this->comparison($this->work('No mirror'), [], false);
        $this->comparison($this->work('Draft with stale mirror'), ['publication_scope' => 'dev']);
        $partial = $this->work('Incomplete');
        $incomplete = $this->comparison($partial);
        unlink($this->root.'/'.$partial->author->folder.'/'.$partial->folder.'/'.$incomplete->folder.'/target.xhtml');
        $legacy = $this->work('Imported legacy', ['is_legacy' => true]);
        $this->comparison($legacy, ['publication_scope' => null]);
        $this->get('/catalogue-preview')->assertOk()->assertSee('Published &lt;title&gt;', false)
            ->assertSee('Imported legacy')->assertDontSee('No mirror')->assertDontSee('Incomplete')
            ->assertDontSee('Draft with stale mirror')
            ->assertSee('/'.$published->author->folder.'/'.$published->folder.'/comparaison/'.$comparison->folder, false);
    }

    public function test_ordering_grouping_and_pagination_preserve_the_legacy_contract(): void
    {
        $author = Author::factory()->create(['order' => 1]);
        foreach (['Unknown 1777', 'Later (1902)', 'Earlier (1899–1901)', 'Tie (1902)'] as $title) {
            $this->comparison($this->work($title, [], $author));
        }
        for ($i = 0; $i < 38; $i++) {
            $this->comparison($this->work('Undated '.$i, [], $author));
        }
        $this->comparison($this->work('Allographic', ['catalog_group' => 'allographic'], $author));
        $service = app(PublicCatalogue::class);
        $page = $service->page();
        $this->assertCount(40, $page['main']);
        $this->assertSame(['Earlier (1899–1901)', 'Later (1902)', 'Tie (1902)', 'Unknown 1777'], array_slice(array_column($page['main'], 'w_title'), 0, 4));
        $this->assertCount(2, $service->page(2)['main']);
        $this->assertCount(1, $service->page(2)['allographic']);
        $this->get('/catalogue-preview?page=2&extra=keep')->assertOk()->assertSee('page=1&amp;extra=keep', false)
            ->assertSee('Réécritures allographiques');
        $this->get('/catalogue-preview?page=999')->assertOk()->assertSee('Aucune comparaison publiée');
        $this->get('/catalogue-preview?page=999999999999999999999999')->assertOk();
        $this->get('/catalogue-preview?page[]=2')->assertStatus(400);
        $this->get('/catalogue?page=2&extra=keep')->assertOk()
            ->assertSee('page=1&amp;extra=keep', false)->assertSee('Allographic')
            ->assertSee('catalogue-author')->assertDontSee('Earlier (1899–1901)');
    }

    public function test_labels_comparison_order_notices_and_path_boundaries(): void
    {
        $work = $this->work('Legacy', ['is_legacy' => true, 'pdf_url' => null]);
        $this->comparison($work, ['number' => 2, 'sort_order' => 2, 'prefix_label' => 'Auto']);
        $this->comparison($work, ['number' => 0.1, 'sort_order' => 1, 'prefix_label' => '« Conte »,']);
        File::ensureDirectoryExists($this->root.'/pdf');
        File::put($this->root.'/pdf/'.$work->id.'.pdf', '%PDF fixture');
        $first = app(PublicCatalogue::class)->page()['main'][0];
        $this->assertSame('0.1. « Conte », Source', $first['comparisons'][0]['label']);
        $this->assertSame('/uploads/pdf/'.$work->id.'.pdf', $first['notice']);
        $this->assertNull(app(PublicCatalogueStorage::class)->notice(['w_id' => $work->id, 'w_is_legacy' => false]));
        $this->assertFalse(app(PublicCatalogueStorage::class)->hasComparison('../outside', 'work', 'pair'));
        $this->assertFalse(app(PublicCatalogueStorage::class)->hasComparison('author\\outside', 'work', 'pair'));
        symlink(sys_get_temp_dir(), $this->root.'/escape');
        $this->assertFalse(app(PublicCatalogueStorage::class)->hasComparison('escape', 'work', 'pair'));
    }

    public function test_public_preview_does_not_change_admin_authentication_or_maintenance(): void
    {
        $this->get('/')->assertRedirect();
        $this->get('/login')->assertOk();
        $this->withHeaders(['X-Forwarded-Prefix' => '/admin'])->get('/catalogue-preview')->assertNotFound();
        $this->flushHeaders();
        app(AdminMaintenanceMode::class)->activate('Maintenance test');
        try {
            $this->get('/catalogue-preview')->assertOk();
            $this->get('/')->assertStatus(503);
        } finally {
            app(AdminMaintenanceMode::class)->deactivate();
        }
    }

    public function test_designed_landing_and_catalogue_use_the_same_publication_contract(): void
    {
        $work = $this->work('Designed public work', ['desc' => '<p>Editorial description</p>']);
        $comparison = $this->comparison($work);
        $this->comparison($this->work('Hidden draft'), ['publication_scope' => 'dev']);
        $this->get('/public-entry')->assertOk()->assertSee('href="/catalogue"', false)
            ->assertSee('ISCitadel-Regular.woff2')->assertDontSee('Designed public work');
        $this->get('/catalogue')->assertOk()->assertSee('Designed public work')
            ->assertSee('Editorial description')->assertDontSee('Hidden draft')
            ->assertSee('<details', false)->assertSee('/comparaison/'.$comparison->folder, false);
        foreach (['/public-entry', '/catalogue', '/tutoriel', '/a-propos', '/contact', '/partenaires.php', '/direction-scientifique.php'] as $path) {
            $this->withHeaders(['X-Forwarded-Prefix' => '/admin'])->get($path)->assertNotFound();
        }
        $this->flushHeaders();
        app(AdminMaintenanceMode::class)->activate('Maintenance test');
        try {
            $this->get('/public-entry')->assertOk();
            $this->get('/catalogue')->assertOk();
            $this->get('/tutoriel')->assertOk();
            $this->get('/a-propos')->assertOk();
            $this->get('/contact')->assertOk();
            $this->get('/partenaires.php')->assertOk();
            $this->get('/direction-scientifique.php')->assertOk();
            $this->get('/')->assertStatus(503);
        } finally {
            app(AdminMaintenanceMode::class)->deactivate();
        }
    }

    public function test_public_information_pages_preserve_reader_help_and_use_local_assets(): void
    {
        $this->get('/tutoriel')->assertOk()
            ->assertSee('Mode de circulation')->assertSee('Table des matières')
            ->assertSee('/variance-design/tutorial/comparaison_couleurs.jpg', false)
            ->assertSee('data-default-icon="Tutoriel"', false)
            ->assertDontSee('jquery')->assertDontSee('bootstrap.min.css');
        $this->get('/a-propos')->assertOk()
            ->assertSee('Variance critique')->assertSee('mailto:variance@unil.ch', false)
            ->assertSee('data-default-icon="A_Propos"', false)
            ->assertSee('href="/catalogue"', false);
    }

    public function test_contact_preserves_public_contacts_and_scientific_credits(): void
    {
        $this->get('/public-entry')->assertOk()->assertSee('href="/contact"', false);
        $this->get('/contact')->assertOk()->assertSee('data-default-icon="Contact"', false)
            ->assertSee('mailto:variance@unil.ch', false)->assertSee('Rudolf Mahrer')
            ->assertSee('Joël Zufferey')->assertSee('Maxime Hoffmann')
            ->assertSee('Comité scientifique')->assertSee('Anne Réach-Ngô')
            ->assertSee('href="/partenaires.php"', false);
    }

    public function test_legacy_information_urls_use_the_shared_local_layout(): void
    {
        $this->get('/partenaires.php')->assertOk()
            ->assertSee('content-page information-page', false)
            ->assertSee('Collaborateurs')->assertSee('Mécènes')
            ->assertSee('Bibliothèque interuniversitaire de la Sorbonne')
            ->assertSee('Laurent Mauron')->assertSee('La Fondation Me J.-J. van Walsem')
            ->assertSee('/variance-design/partners/BIS2_final.jpg', false)
            ->assertSee('https://www.s-a-v.org', false)
            ->assertDontSee('jquery')->assertDontSee('/dist/js/main.min.js');
        $this->get('/direction-scientifique.php')->assertOk()
            ->assertSee('content-page information-page', false)
            ->assertSee('Rudolf Mahrer')->assertSee('Joël Zufferey')
            ->assertSee('Maxime Hoffmann')->assertSee('Comité scientifique')
            ->assertSee('Anne Réach-Ngô')->assertDontSee('jquery');
    }

    public function test_preview_is_not_available_in_production(): void
    {
        $this->app->instance('env', 'production');
        $this->get('/catalogue-preview')->assertNotFound();
        $this->get('/public-entry')->assertNotFound();
        $this->get('/catalogue')->assertNotFound();
        $this->get('/tutoriel')->assertNotFound();
        $this->get('/a-propos')->assertNotFound();
        $this->get('/contact')->assertNotFound();
        $this->get('/partenaires.php')->assertNotFound();
        $this->get('/direction-scientifique.php')->assertNotFound();
    }
}
