<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Infrastructure\Http\Controllers;

use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Request;
use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Response;
use Plugins\SchoolApiV1\Application\Services\SessionEndpoints;
use Plugins\SchoolApiV1\Infrastructure\Http\LegacyResponse;

/**
 * The web-session endpoints, answered with their NO-SESSION branch: see
 * SessionEndpoints. The Request is accepted and not read.
 */
final class SessionController
{
    public function __construct(private readonly SessionEndpoints $session) {}

    public function classesSession(Request $request): Response
    {
        return LegacyResponse::from($this->session->getClasses());
    }

    public function archives(Request $request): Response
    {
        return LegacyResponse::from($this->session->archives());
    }

    public function staffList(Request $request): Response
    {
        return LegacyResponse::from($this->session->staffList());
    }

    public function staffDetails(Request $request): Response
    {
        return LegacyResponse::from($this->session->staffDetails());
    }

    public function reintegration(Request $request): Response
    {
        return LegacyResponse::from($this->session->reintegration());
    }

    public function otherPayment(Request $request): Response
    {
        return LegacyResponse::from($this->session->otherPayment());
    }

    public function resetStaffPassword(Request $request): Response
    {
        return LegacyResponse::from($this->session->resetStaffPassword());
    }

    public function schoolPrivacy(Request $request): Response
    {
        return LegacyResponse::from($this->session->schoolPrivacy());
    }

    public function verifyAdminPin(Request $request): Response
    {
        return LegacyResponse::from($this->session->verifyAdminPin());
    }
}
