<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolApiV1\Application\Support\LegacyCall;

/**
 * The legacy's own quirks, pinned one at a time: PHP's `empty()`, the `(string)`
 * cast, and the bearer grammar of api/_bootstrap.php:200.
 */
final class LegacyCallTest extends TestCase
{
    /** @return iterable<string, array{0: mixed, 1: bool}> */
    public static function emptiness(): iterable
    {
        yield 'null'    => [null, true];
        yield 'empty string' => ['', true];
        yield 'zero string (PHP: empty)' => ['0', true];
        yield 'zero int' => [0, true];
        yield 'false' => [false, true];
        yield 'empty array' => [[], true];
        yield 'zero-point-zero string is NOT empty' => ['0.0', false];
        yield 'a space is not empty' => [' ', false];
        yield 'a non-zero number' => [7, false];
    }

    #[Test]
    #[DataProvider('emptiness')]
    public function empty_matches_php_not_a_strict_comparison(mixed $value, bool $expected): void
    {
        $this->assertSame($expected, LegacyCall::empty($value));
    }

    /** @return iterable<string, array{0: ?string, 1: ?string}> */
    public static function bearers(): iterable
    {
        yield 'plain'          => ['Bearer abc.def.ghi', 'abc.def.ghi'];
        yield 'case-insensitive' => ['bearer abc', 'abc'];
        yield 'many spaces'    => ['Bearer    abc', 'abc'];
        yield 'surrounding ws' => ["  Bearer abc  ", 'abc'];
        yield 'a tab is whitespace too' => ["Bearer\tabc", 'abc'];
        yield 'basic auth'     => ['Basic xyz', null];
        yield 'no token'       => ['Bearer ', null];
        yield 'absent'         => [null, null];
    }

    #[Test]
    #[DataProvider('bearers')]
    public function the_bearer_grammar_is_the_legacy_regex(?string $header, ?string $expected): void
    {
        $call = LegacyCall::of('GET', $header);

        $this->assertSame($expected, $call->bearerToken());
    }

    #[Test]
    public function request_lets_the_form_override_the_query(): void
    {
        $call = LegacyCall::of('POST', null, ['school_id' => 'from-get'], ['school_id' => 'from-post']);

        $this->assertSame('from-post', $call->request('school_id'));
        $this->assertSame('from-get', $call->get('school_id'));
    }

    #[Test]
    public function json_is_decoded_whatever_the_method_and_an_array_scalar_is_refused(): void
    {
        $this->assertSame(['a' => 1], LegacyCall::of('GET', null, [], [], '{"a":1}')->json);
        $this->assertSame([], LegacyCall::of('GET', null, [], [], '"scalar"')->json);
        $this->assertSame([], LegacyCall::of('GET', null, [], [], 'not json')->json);
    }

    #[Test]
    public function an_array_value_casts_to_the_literal_text_array(): void
    {
        $this->assertSame('Array', LegacyCall::str(['x']));
        $this->assertSame('1', LegacyCall::str(true));
        $this->assertSame('', LegacyCall::str(null));
    }

    #[Test]
    public function the_asset_url_is_built_from_the_origin_the_client_sent(): void
    {
        $call = LegacyCall::of('GET', null, [], [], '', 'https://school.example.test');

        $this->assertSame('https://school.example.test/assets/uploads/logo/Mini/a.png', $call->assetUrl('/uploads/logo/Mini/a.png'));
        $this->assertSame('https://school.example.test/uploads/bulletins/b.pdf', $call->originUrl('uploads/bulletins/b.pdf'));
    }
}
