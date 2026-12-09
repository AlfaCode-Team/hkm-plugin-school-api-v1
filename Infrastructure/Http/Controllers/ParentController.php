<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Infrastructure\Http\Controllers;

use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Request;
use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Response;
use Plugins\SchoolApiV1\Application\Services\ParentService;
use Plugins\SchoolApiV1\Infrastructure\Http\LegacyCallReader;
use Plugins\SchoolApiV1\Infrastructure\Http\LegacyResponse;

/** The parent's alert history, notification token, and presence identity. */
final class ParentController
{
    public function __construct(private readonly ParentService $parent) {}

    public function list(Request $request): Response
    {
        return LegacyResponse::from($this->parent->list(LegacyCallReader::from($request)));
    }

    public function register(Request $request): Response
    {
        return LegacyResponse::from($this->parent->register(LegacyCallReader::from($request)));
    }

    public function seen(Request $request): Response
    {
        return LegacyResponse::from($this->parent->seen(LegacyCallReader::from($request)));
    }

    public function presence(Request $request): Response
    {
        return LegacyResponse::from($this->parent->presence(LegacyCallReader::from($request)));
    }
}
