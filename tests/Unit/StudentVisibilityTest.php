<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolApiV1\Domain\Access\StudentVisibility;

final class StudentVisibilityTest extends TestCase
{
    private const ROW = ['family_id' => 'FAM-1', 'school_id' => 'SCH-1'];

    #[Test]
    public function a_parent_sees_only_a_child_of_their_own_family(): void
    {
        $this->assertSame(StudentVisibility::VISIBLE, StudentVisibility::forViewer('family', 'FAM-1', self::ROW));
        $this->assertSame(StudentVisibility::VISIBLE, StudentVisibility::forViewer('parent', 'FAM-1', self::ROW));
        $this->assertSame(StudentVisibility::NOT_YOURS, StudentVisibility::forViewer('family', 'FAM-2', self::ROW));
    }

    #[Test]
    public function school_staff_see_only_their_school(): void
    {
        foreach (['admin', 'accountant', 'receptionist'] as $role) {
            $this->assertSame(StudentVisibility::VISIBLE, StudentVisibility::forViewer($role, 'SCH-1', self::ROW), $role);
            $this->assertSame(StudentVisibility::NOT_YOURS, StudentVisibility::forViewer($role, 'SCH-2', self::ROW), $role);
        }
    }

    #[Test]
    public function a_super_admin_reads_any_student(): void
    {
        // The platform operator. The legacy grants this too (student_resolve_row).
        $this->assertSame(StudentVisibility::VISIBLE, StudentVisibility::forViewer('super_admin', 'SA-1', self::ROW));
    }

    #[Test]
    public function a_teacher_does_not_read_every_student(): void
    {
        // DELIBERATELY STRICTER THAN THE LEGACY: api/student/_student_repo.php:73-75
        // grants a teacher read by uniqid. A teacher's real scope is their classes, and
        // no port this module holds maps a teacher to a class (PORT.md section 4.2, D-13).
        // The premise "a teacher reads any student" is the legacy's wide-open read,
        // not a rule this port can defend, so it is replaced here.
        $this->assertSame(StudentVisibility::NOT_YOURS, StudentVisibility::forViewer('teacher', 'T-1', self::ROW));
        $this->assertSame(StudentVisibility::NOT_YOURS, StudentVisibility::forViewer('teacher', 'FAM-1', self::ROW));
    }

    #[Test]
    public function an_unrecognised_or_empty_role_is_refused(): void
    {
        // Was a fall-through to read access. An unnamed or missing role reads nothing:
        // the default is the least privileged answer.
        $this->assertSame(StudentVisibility::NOT_YOURS, StudentVisibility::forViewer('janitor', 'X', self::ROW));
        $this->assertSame(StudentVisibility::NOT_YOURS, StudentVisibility::forViewer('', 'X', self::ROW));
    }
    #[Test]
    public function an_empty_sub_or_a_null_owner_never_matches(): void
    {
        $this->assertSame(StudentVisibility::NOT_YOURS, StudentVisibility::forViewer('family', '', ['family_id' => '']));
        $this->assertSame(StudentVisibility::NOT_YOURS, StudentVisibility::forViewer('family', 'FAM-1', ['family_id' => null]));
    }
}
