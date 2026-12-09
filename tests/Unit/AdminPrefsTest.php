<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolApiV1\Domain\Notify\AdminPrefs;

final class AdminPrefsTest extends TestCase
{
    #[Test]
    public function there_are_sixteen_categories_in_the_legacy_order(): void
    {
        // api/services/AdminNotifier.php:30-47
        $this->assertCount(16, AdminPrefs::CATEGORIES);
        $this->assertSame(['payments', 'expenses', 'salaries'], array_slice(array_keys(AdminPrefs::CATEGORIES), 0, 3));
        $this->assertSame('stock', array_key_last(AdminPrefs::CATEGORIES));
    }

    #[Test]
    public function an_absent_json_is_the_default_preference(): void
    {
        $this->assertSame(['muted' => [], 'silent' => [], 'sound' => true], AdminPrefs::decode(null));
        $this->assertSame(['muted' => [], 'silent' => [], 'sound' => true], AdminPrefs::decode('not json'));
    }

    #[Test]
    public function unknown_categories_are_dropped_and_sound_is_a_bool(): void
    {
        $this->assertSame(
            ['muted' => ['messages'], 'silent' => [], 'sound' => false],
            AdminPrefs::decode('{"muted":["messages","nope"],"sound":0}'),
        );
    }

    #[Test]
    public function a_body_is_normalised_the_same_way_the_stored_json_is(): void
    {
        $this->assertSame(
            ['muted' => ['attendance'], 'silent' => ['payments'], 'sound' => true],
            AdminPrefs::fromBody(['attendance', 'x'], ['payments'], null),
        );
    }
}
