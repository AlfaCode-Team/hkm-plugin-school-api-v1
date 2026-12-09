<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolApiV1\Domain\Access\DeviceReadAccess;

final class DeviceReadAccessTest extends TestCase
{
    #[Test]
    public function a_staff_token_of_the_school_asked_for_is_admitted_when_its_role_is_listed(): void
    {
        $this->assertSame(DeviceReadAccess::ALLOWED, DeviceReadAccess::forStaff('admin', 'SCH-1', 'SCH-1', ['admin']));
        $this->assertSame(DeviceReadAccess::ALLOWED, DeviceReadAccess::forStaff('Receptionist', 'SCH-1', 'SCH-1', ['admin', 'receptionist']));
    }

    #[Test]
    public function a_valid_token_of_another_school_is_refused(): void
    {
        $this->assertSame(DeviceReadAccess::DENIED, DeviceReadAccess::forStaff('admin', 'SCH-1', 'SCH-2', ['admin']));
    }

    #[Test]
    public function a_role_not_listed_is_refused_even_within_the_school(): void
    {
        $this->assertSame(DeviceReadAccess::DENIED, DeviceReadAccess::forStaff('teacher', 'SCH-1', 'SCH-1', ['admin']));
        $this->assertSame(DeviceReadAccess::DENIED, DeviceReadAccess::forStaff('receptionist', 'SCH-1', 'SCH-1', ['admin']));
        $this->assertSame(DeviceReadAccess::DENIED, DeviceReadAccess::forStaff('parent', 'SCH-1', 'SCH-1', ['admin']));
    }

    #[Test]
    public function an_empty_role_sub_or_school_is_refused(): void
    {
        $this->assertSame(DeviceReadAccess::DENIED, DeviceReadAccess::forStaff('', 'SCH-1', 'SCH-1', ['admin']));
        $this->assertSame(DeviceReadAccess::DENIED, DeviceReadAccess::forStaff('admin', '', '', ['admin']));
        $this->assertSame(DeviceReadAccess::DENIED, DeviceReadAccess::forStaff('admin', 'SCH-1', '', ['admin']));
    }
}
