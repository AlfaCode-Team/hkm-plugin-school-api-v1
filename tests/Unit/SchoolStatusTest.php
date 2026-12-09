<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolApiV1\Domain\School\SchoolStatus;

final class SchoolStatusTest extends TestCase
{
    /** @return iterable<string, array{0: ?string, 1: string}> */
    public static function spellings(): iterable
    {
        yield 'canonical'            => ['Deactivated', SchoolStatus::DISCONNECTED];
        yield 'lower-case'           => ['deactivated', SchoolStatus::DISCONNECTED];
        yield 'accents folded (capital)' => ['Désactivé', SchoolStatus::DISCONNECTED];
        yield 'accents folded'       => ['désactivé', SchoolStatus::DISCONNECTED];
        // The legacy folds '-' to a space, so this is NOT the vocabulary's 'desactive':
        // it is unknown, and unknown is ACTIVE. Pinned because it is surprising.
        yield 'dash becomes a space, unknown'    => ['dés-activé', SchoolStatus::ACTIVE];
        yield 'underscore spelling'  => ['en_attente', SchoolStatus::PENDING];
        yield 'space spelling'       => ['en attente', SchoolStatus::PENDING];
        yield 'active'               => ['Actif', SchoolStatus::ACTIVE];
        yield 'suspended (FR)'       => ['suspendu', SchoolStatus::DISCONNECTED];
        yield 'blank is active'      => ['   ', SchoolStatus::ACTIVE];
        yield 'null is active'       => [null, SchoolStatus::ACTIVE];
        yield 'unknown is ACTIVE (permissive, the legacy rule)' => ['frozen-by-moon', SchoolStatus::ACTIVE];
    }

    #[Test]
    #[DataProvider('spellings')]
    public function every_spelling_folds_onto_one_of_three_states(?string $raw, string $expected): void
    {
        $this->assertSame($expected, SchoolStatus::normalise($raw));
    }

    #[Test]
    public function an_unknown_value_is_reported_as_unrecognised_not_disconnected(): void
    {
        $this->assertFalse(SchoolStatus::isRecognised('frozen-by-moon'));
        $this->assertFalse(SchoolStatus::isDisconnected('frozen-by-moon'));
        $this->assertTrue(SchoolStatus::isRecognised('suspendu'));
    }
}
