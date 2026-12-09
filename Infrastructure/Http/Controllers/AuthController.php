<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Infrastructure\Http\Controllers;

use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Request;
use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Response;
use Plugins\SchoolApiV1\Application\Services\AuthService;
use Plugins\SchoolApiV1\Infrastructure\Http\LegacyCallReader;
use Plugins\SchoolApiV1\Infrastructure\Http\LegacyResponse;

/** Sign-in, sign-out and refresh: api_login.php and api/auth/*.php. */
final class AuthController
{
    public function __construct(private readonly AuthService $auth) {}

    public function apiLogin(Request $request): Response
    {
        return LegacyResponse::from($this->auth->apiLogin(LegacyCallReader::from($request)));
    }

    public function login(Request $request): Response
    {
        return LegacyResponse::from($this->auth->parentLogin(LegacyCallReader::from($request)));
    }

    public function logout(Request $request): Response
    {
        return LegacyResponse::from($this->auth->logout(LegacyCallReader::from($request)));
    }

    public function refresh(Request $request): Response
    {
        return LegacyResponse::from($this->auth->refresh(LegacyCallReader::from($request)));
    }
}
