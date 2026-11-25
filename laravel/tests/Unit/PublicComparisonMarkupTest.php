<?php

namespace Tests\Unit;

use App\Services\PublicComparisonContentException;
use App\Services\PublicComparisonMarkup;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PublicComparisonMarkupTest extends TestCase
{
    public function test_preserves_scholarly_text_and_both_generations_of_marker_attributes(): void
    {
        $input = '<a class="span_c sync sync-single" href="#bc_v2_0_10" id="ac_v1_0_10" data-tags="o, p" corresp="bc_v2_0_10">Été &amp; hiver <i>italique</i><sup>2</sup></a>'
            .'<span class="page-marker" data-image-name="A &amp; B"><span class="page-number">12 bis</span><img src="/img/settings/page_right.svg" /></span>'
            .'<pb facs="img_v1_012.jpg" pagination="12 bis"/>'
            .'<li><a class="sync sync-twice" href="#ar_v1_10_20,#ar_v2_12_21" id="lbr_v1_10_20" data-tags="">Avant → <em>Après</em></a></li>';
        $html = (new PublicComparisonMarkup)->present($input);
        $this->assertStringContainsString('Été &amp; hiver <i>italique</i><sup>2</sup>', $html);
        foreach (['href="#bc_v2_0_10"', 'id="ac_v1_0_10"', 'data-tags="o, p"', 'corresp="bc_v2_0_10"',
            'data-image-name="A &amp; B"', 'pagination="12 bis"', 'href="#ar_v1_10_20,#ar_v2_12_21"', 'Avant → <em>Après</em>'] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }
        $this->assertSame($html, (new PublicComparisonMarkup)->present($html));
    }

    public function test_escaped_code_remains_text_and_empty_inventories_are_valid(): void
    {
        $presenter = new PublicComparisonMarkup;
        $this->assertSame('&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;', $presenter->present('&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;'));
        $this->assertSame('', $presenter->present(''));
    }

    public function test_preserves_crossing_italics_and_quoted_inert_metadata_byte_for_byte(): void
    {
        $input = '<a id="ac_1" href="#bc_1" class="span_c sync" class="sync sync-single"><em>Début</a><a id="ac_2" href="#bc_2">fin</em></a>'
            .'<span data-image-name="&quot; onmouseover=&quot;alert(1)">Page &amp; suite</span>'
            ."<span data-image-name='un <em>texte</em> cité'>Page</span>";
        $this->assertSame($input, (new PublicComparisonMarkup)->present($input));
    }

    #[DataProvider('unsupported')]
    public function test_rejects_active_or_unqualified_markup(string $input): void
    {
        $this->expectException(PublicComparisonContentException::class);
        (new PublicComparisonMarkup)->present($input);
    }

    public static function unsupported(): array
    {
        return array_map(fn ($s) => [$s], [
            '<script>alert(1)</script>', '<img src="/img/settings/page_left.svg" onerror="alert(1)">',
            '<a href="javascript:alert(1)">x</a>', '<a href="jav&#97;script:alert(1)">x</a>',
            '<a href="https://example.invalid">x</a>', '<img src="//example.invalid/x">',
            '<img src="data:image/svg+xml,x">', '<img src="/uploads/private.jpg">',
            '<span style="background:url(https://example.invalid)">x</span>',
            '<span class="unexpected-overlay">x</span>', '<span data-image-name="x" onclick="x()">x</span>',
            '<svg><a xlink:href="javascript:alert(1)">x</a></svg>', '<math><mtext>x</mtext></math>',
            '<form id="reader"><input name="action"></form>', '<iframe srcdoc="x"></iframe>',
            '<object data="x"></object>', '<template><script>x()</script></template>',
            '<!DOCTYPE x [<!ENTITY external SYSTEM "file:///etc/passwd">]><p>&external;</p>',
            '<?php echo "executed"; ?>', '<!-- unqualified comment -->', '<meta http-equiv="refresh" content="0;url=/admin">',
            '</body><script>x()</script>', '<pb facs="../private.xml">',
            '<span id="duplicate">one</span><span id="duplicate">two</span>',
            '<a href=#safe>x</a>', '<a href="#safe"href="javascript:alert(1)">x</a>',
            '<a href="#safe"/onclick="alert(1)">x</a>', '<a href="#safe" HREF="#other">x</a>',
            '</a onload="alert(1)">', '<span CLASS="sync" OnMouseOver="alert(1)">x</span>',
            '<a xmlns="http://www.w3.org/2000/svg" href="#safe">x</a>',
            '<a href="&#106avascript:alert(1)">x</a>', '<span class="sync" unknown>x</span>',
            '<a class="sync" class="unknown">x</a>', '</span><span>x', '<span>unclosed',
            '<span/>', '<pb facs="page.jpg">', '</div><div>x</div>',
            "<p>Bad\xc3 text</p>", "<p>Null\0byte</p>", str_repeat('<span>', 66).'deep'.str_repeat('</span>', 66),
        ]);
    }
}
