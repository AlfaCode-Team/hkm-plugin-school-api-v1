<?php

declare(strict_types=1);

/**
 * Test bootstrap.
 *
 * The KERNEL autoloader supplies the kernel (`Request`, `Response`, `ModuleContainer`,
 * `ClockPort`), `AlfacodeTeam\Ground` (the test helpers) and PHPUnit. It is absent
 * in a checkout with no kernel beside it; the unit suite then cannot run either,
 * because {@see \Plugins\SchoolApiV1\Application\Support\LegacyReply} is plain PHP
 * but the controllers are not.
 *
 * `school.api_v1` legitimately reads the sibling `school.attendance` contract
 * (its `AttendanceScanIntake` adapter), so that namespace is registered here by
 * hand, as the reference port does for `school.classes`.
 */
$kernel = '/Users/user/Documents/HKMCODE/PHP/vendor/autoload.php';

if (is_file($kernel)) {
    require $kernel;
}

spl_autoload_register(static function (string $class): void {
    $root     = dirname(__DIR__);
    $siblings = dirname($root);

    foreach ([
        'Plugins\\SchoolApiV1\\Tests\\'  => $root . '/tests/',
        'Plugins\\SchoolApiV1\\'         => $root . '/',
        'Plugins\\SchoolAttendance\\'    => $siblings . '/hkm-plugin-school-attendance/',
    ] as $prefix => $base) {
        if (! str_starts_with($class, $prefix)) {
            continue;
        }

        $file = $base . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;

            return;
        }
    }
});
