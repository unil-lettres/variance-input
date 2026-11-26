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

class PublicReaderReportTest extends TestCase
{
    use RefreshDatabase;

    private string $root;
    private string $directory;
    private string $url = '/reader-preview/author/work/comparaison/opaque-pair/signaler';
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

    private function form(): array
    {
        $response = $this->get($this->url.'?side=target&page=12');
        $response->assertOk();
        preg_match('/name="form_token" value="([a-f0-9]+)"/', $response->getContent(), $match);
        return ['form_token' => $match[1], 'side' => 'target', 'page' => '12', 'email' => 'reader@example.test',
            'description' => 'Une coquille dans ce passage.', 'passage' => 'L’été & « le texte »', 'website' => ''];
    }

    public function test_form_is_separate_scoped_and_does_not_expose_private_paths(): void
    {
        $originalPath = config('session.path');
        $response = $this->get($this->url.'?side=target&page=12');
        $response->assertOk()->assertSee('Signaler une erreur')->assertSee('aucun email n’est envoyé')
            ->assertSee('name="_token"', false)->assertSee('value="12"', false)->assertDontSee($this->root);
        $this->assertSame(1, substr_count($response->getContent(), '<form '));
        $session = collect($response->headers->getCookies())->first(fn ($c) => str_ends_with($c->getName(), '_reader_reports'));
        $this->assertNotNull($session);
        $this->assertSame('/reader-preview/', $session->getPath());
        $this->assertTrue($session->isHttpOnly());
        $this->assertStringContainsString("form-action 'self'", $response->headers->get('Content-Security-Policy'));
        $this->assertSame($originalPath, config('session.path'));
        $reader = $this->get(str_replace('/signaler', '', $this->url));
        $this->assertEmpty($reader->headers->getCookies());
        $reader->assertSee('data-reader-report="source"', false);
    }

    public function test_capture_uses_fixed_recipient_reply_to_server_metadata_and_plain_text(): void
    {
        $data = $this->form();
        config(['mail.default' => 'log']);
        $this->post($this->url, $data + ['author' => 'forged', 'recipient' => 'attacker@example.test'])->assertStatus(303)->assertRedirect($this->url);
        $captured = \Illuminate\Support\Facades\Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $captured);
        $message = $captured->first()->getOriginalMessage();
        $this->assertSame('variance@unil.ch', $message->getTo()[0]->getAddress());
        $this->assertSame('reader@example.test', $message->getReplyTo()[0]->getAddress());
        $this->assertStringContainsString('Édition cible', $message->getTextBody());
        $this->assertStringContainsString('L’été & « le texte »', $message->getTextBody());
        $this->assertStringNotContainsString('forged', $message->getTextBody());
        $this->assertStringNotContainsString($this->root, $message->getTextBody());
        $this->get($this->url)->assertOk()->assertSee('Simulation terminée')->assertSee('Aucun email n’a été envoyé');
        $this->post($this->url, $data)->assertStatus(303);
        $this->assertCount(1, $captured); // Reused form token never sends again.
    }

    public function test_invalid_fields_and_honeypot_do_not_capture_and_values_are_escaped(): void
    {
        $data = $this->form();
        $this->post($this->url, array_replace($data, ['email' => 'bad', 'description' => '<script>alert(1)</script>']))
            ->assertStatus(422)->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
        foreach ([['website'=>'spam'], ['email'=>"x@example.test\r\nBcc: y@example.test"], ['side'=>'other'], ['page'=>''], ['description'=>str_repeat('x',5001)], ['passage'=>str_repeat('x',3001)], ['email'=>['not-a-string']]] as $bad) {
            $this->post($this->url, array_replace($data, $bad))->assertStatus(422);
        }
        $this->assertCount(0, \Illuminate\Support\Facades\Mail::mailer('array')->getSymfonyTransport()->messages());
        $this->assertStringNotContainsString('reader@example.test', json_encode(session()->all()));
    }

    public function test_success_receipt_belongs_to_the_submitted_comparison(): void
    {
        $this->withSession(['reader_report_completed'=>'/reader-preview/another/work/comparaison/pair/signaler'])
            ->get($this->url)->assertOk()->assertDontSee('Simulation terminée');
    }

    public function test_missing_or_wrong_nonce_rejects_and_body_limit_is_enforced(): void
    {
        $data = $this->form();
        $this->post($this->url, array_replace($data, ['form_token'=>'not-issued']))->assertStatus(419);
        $this->call('POST', $this->url, [], [], [], ['CONTENT_TYPE'=>'text/plain'], str_repeat('x',32769))->assertStatus(413);
    }

    public function test_private_unpublished_missing_and_alias_routes_do_not_accept_reports(): void
    {
        $data = $this->form();
        $this->withHeaders(['X-Forwarded-Prefix'=>'/admin'])->get($this->url)->assertNotFound();$this->flushHeaders();
        $this->get(str_replace('/author/', '/%61uthor/', $this->url))->assertNotFound();
        $this->get('/admin'.$this->url)->assertNotFound();
        $this->comparison->update(['publication_scope'=>'dev']);
        $this->post($this->url, $data)->assertNotFound();
        $this->comparison->update(['publication_scope'=>'prod']);
        $this->app->instance('env','production');$this->get($this->url)->assertNotFound();
        $this->app->instance('env','testing');
        unlink($this->directory.'/r.xhtml');$this->post($this->url,$data)->assertNotFound();
    }

    public function test_failed_capture_retains_form_without_logging_payload_or_claiming_success(): void
    {
        $data = $this->form();
        $mock = \Mockery::mock(\App\Services\ReaderErrorReporter::class);
        $mock->shouldReceive('capture')->once()->andThrow(new \RuntimeException('private transport details'));
        $this->app->instance(\App\Services\ReaderErrorReporter::class,$mock);
        $this->post($this->url,$data)->assertStatus(503)->assertSee('réessayez plus tard')
            ->assertSee('reader@example.test')->assertDontSee('private transport details')->assertDontSee('Simulation terminée');
        $this->assertStringNotContainsString('reader@example.test',json_encode(session()->all()));
    }

    public function test_rate_limit_cannot_be_bypassed_with_forwarded_header(): void
    {
        $data = $this->form();
        $key='reader-report:'.hash('sha256','127.0.0.1');
        for($i=0;$i<5;$i++) \Illuminate\Support\Facades\RateLimiter::hit($key,3600);
        $this->withHeaders(['X-Forwarded-For'=>'192.0.2.9'])->post($this->url,$data)->assertStatus(429);
    }
}
