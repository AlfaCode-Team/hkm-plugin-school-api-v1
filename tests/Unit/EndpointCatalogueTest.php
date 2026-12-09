<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolApiV1\Application\Support\EndpointCatalogue;

final class EndpointCatalogueTest extends TestCase
{
    #[Test]
    public function there_are_forty_seven_entry_points_and_forty_six_are_routed(): void
    {
        // 53 .php files under public/api, of which 7 are helpers, plus api_login.php at the root.
        $this->assertCount(47, EndpointCatalogue::all());
        $this->assertCount(46, EndpointCatalogue::routed());
    }

    #[Test]
    public function every_id_and_path_is_unique(): void
    {
        $all = EndpointCatalogue::all();

        $this->assertCount(count($all), array_unique(array_column($all, 'id')));
        $this->assertCount(count($all), array_unique(array_column($all, 'path')));
    }

    #[Test]
    public function every_routed_entry_names_a_handler_with_exactly_one_at_sign(): void
    {
        foreach (EndpointCatalogue::routed() as $e) {
            $this->assertSame(1, substr_count($e['handler'], '@'), $e['path']);
            $this->assertStringStartsWith('/', $e['path']);
        }
    }

    #[Test]
    public function the_auth_classes_are_the_ones_the_guard_knows(): void
    {
        $known = ['none', 'credential', 'refresh', 'bearer', 'admin', 'parent', 'session'];
        foreach (EndpointCatalogue::all() as $e) {
            $this->assertContains($e['auth'], $known, $e['path']);
        }
    }

    #[Test]
    public function get_logs_is_the_one_entry_point_not_served(): void
    {
        $unrouted = array_values(array_filter(EndpointCatalogue::all(), static fn (array $e): bool => !$e['routed']));

        $this->assertSame(['/api/get_logs.php'], array_column($unrouted, 'path'));
    }
}
