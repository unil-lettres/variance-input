<?php

namespace Tests\Unit;

use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mime\Header\ParameterizedHeader;

class FrameworkSecurityTest extends TestCase
{
    public function test_nested_json_key_expansion_is_bounded(): void
    {
        // A reduced budget exercises the guard without an expensive attack payload.
        $middleware = new class extends TrimStrings {
            protected $maxKeyBytes = 64;
        };
        $request = Request::create('/login', 'POST', [], [], [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode(['long_parent_key' => array_fill_keys(range(1, 8), ' value ')]));

        $this->expectException(PostTooLargeException::class);
        $middleware->handle($request, fn () => $this->fail('Oversized key expansion reached the controller.'));
    }

    public function test_ordinary_nested_json_is_trimmed_and_empty_values_are_preserved(): void
    {
        $request = Request::create('/login', 'POST', [], [], [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode(['profile' => ['name' => ' Alice ', 'empty' => '', 'number' => 3]]));
        (new TrimStrings)->handle($request, fn () => null);
        $this->assertSame(['profile' => ['name' => 'Alice', 'empty' => '', 'number' => 3]], $request->json()->all());
    }

    public function test_numeric_validation_rejects_exponents_outside_the_supported_range(): void
    {
        $factory = new Factory(new Translator(new ArrayLoader, 'en'));
        $this->assertTrue($factory->make(['value' => '12'], ['value' => 'numeric|multiple_of:2'])->passes());
        // 1001 is just outside the supported range; no unbounded exponent is used.
        $this->assertFalse($factory->make(['value' => '1e1001'], ['value' => 'numeric|multiple_of:2'])->passes());
        $this->assertFalse($factory->make(['value' => '1e1001', 'other' => '1'],
            ['value' => 'numeric|gt:other', 'other' => 'numeric'])->passes());
    }

    public function test_mime_parameter_names_cannot_inject_headers(): void
    {
        $header = new ParameterizedHeader('Content-Disposition', 'attachment', ['filename' => 'example.txt']);
        $this->assertStringContainsString('example.txt', $header->toString());
        $this->expectException(\InvalidArgumentException::class);
        $header->setParameter("filename\r\nX-Injected", 'value');
    }
}
