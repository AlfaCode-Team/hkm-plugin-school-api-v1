<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Infrastructure\Http\Controllers;

use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Request;
use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Response;
use Plugins\SchoolApiV1\Application\Services\AdminService;
use Plugins\SchoolApiV1\Infrastructure\Http\LegacyCallReader;
use Plugins\SchoolApiV1\Infrastructure\Http\LegacyResponse;

/** The school-admin app: api/admin/*.php. */
final class AdminController
{
    public function __construct(private readonly AdminService $admin) {}

    public function dashboard(Request $request): Response
    {
        return LegacyResponse::from($this->admin->dashboard(LegacyCallReader::from($request)));
    }

    public function device(Request $request): Response
    {
        return LegacyResponse::from($this->admin->device(LegacyCallReader::from($request)));
    }

    public function events(Request $request): Response
    {
        return LegacyResponse::from($this->admin->events(LegacyCallReader::from($request)));
    }

    public function notifications(Request $request): Response
    {
        return LegacyResponse::from($this->admin->notifications(LegacyCallReader::from($request)));
    }

    public function prefs(Request $request): Response
    {
        return LegacyResponse::from($this->admin->prefs(LegacyCallReader::from($request)));
    }

    public function presenceWeek(Request $request): Response
    {
        return LegacyResponse::from($this->admin->presenceWeek(LegacyCallReader::from($request)));
    }
}
