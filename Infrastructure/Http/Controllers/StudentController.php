<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Infrastructure\Http\Controllers;

use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Request;
use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Response;
use Plugins\SchoolApiV1\Application\Services\StudentService;
use Plugins\SchoolApiV1\Infrastructure\Http\LegacyCallReader;
use Plugins\SchoolApiV1\Infrastructure\Http\LegacyResponse;

/** A child's file, the parent's children and delays, chat, and the bus: api/student/*.php and api/bus_scan.php. */
final class StudentController
{
    public function __construct(private readonly StudentService $students) {}

    public function profile(Request $request): Response
    {
        return LegacyResponse::from($this->students->profile(LegacyCallReader::from($request)));
    }

    public function attendance(Request $request): Response
    {
        return LegacyResponse::from($this->students->attendance(LegacyCallReader::from($request)));
    }

    public function performance(Request $request): Response
    {
        return LegacyResponse::from($this->students->performance(LegacyCallReader::from($request)));
    }

    public function feedSlice(Request $request): Response
    {
        return LegacyResponse::from($this->students->feedSlice(LegacyCallReader::from($request)));
    }

    public function bulletins(Request $request): Response
    {
        return LegacyResponse::from($this->students->bulletins(LegacyCallReader::from($request)));
    }

    public function receipts(Request $request): Response
    {
        return LegacyResponse::from($this->students->receipts(LegacyCallReader::from($request)));
    }

    public function children(Request $request): Response
    {
        return LegacyResponse::from($this->students->children(LegacyCallReader::from($request)));
    }

    public function delays(Request $request): Response
    {
        return LegacyResponse::from($this->students->delays(LegacyCallReader::from($request)));
    }

    public function requestDelay(Request $request): Response
    {
        return LegacyResponse::from($this->students->requestDelay(LegacyCallReader::from($request)));
    }

    public function chatContacts(Request $request): Response
    {
        return LegacyResponse::from($this->students->chatContacts(LegacyCallReader::from($request)));
    }

    public function chatNotify(Request $request): Response
    {
        return LegacyResponse::from($this->students->chatNotify(LegacyCallReader::from($request)));
    }

    public function busScan(Request $request): Response
    {
        return LegacyResponse::from($this->students->busScan(LegacyCallReader::from($request)));
    }
}
