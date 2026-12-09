<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Infrastructure\Http\Controllers;

use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Request;
use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Response;
use Plugins\SchoolApiV1\Application\Services\DeviceService;
use Plugins\SchoolApiV1\Infrastructure\Http\LegacyCallReader;
use Plugins\SchoolApiV1\Infrastructure\Http\LegacyResponse;

/**
 * The endpoints with NO authentication in the legacy: the desktop gateway and the
 * school PCs, and the open class and student listings. See DeviceService.
 */
final class DeviceController
{
    public function __construct(private readonly DeviceService $device) {}

    public function dispatch(Request $request): Response
    {
        return LegacyResponse::from($this->device->dispatch(LegacyCallReader::from($request)));
    }

    public function classesOpen(Request $request): Response
    {
        return LegacyResponse::from($this->device->classesWithTimes(LegacyCallReader::from($request)));
    }

    public function scanLog(Request $request): Response
    {
        return LegacyResponse::from($this->device->scanLog(LegacyCallReader::from($request)));
    }

    public function saveArrival(Request $request): Response
    {
        return LegacyResponse::from($this->device->saveArrival(LegacyCallReader::from($request)));
    }

    public function saveAttendance(Request $request): Response
    {
        return LegacyResponse::from($this->device->saveAttendance(LegacyCallReader::from($request)));
    }

    public function saveFingerprint(Request $request): Response
    {
        return LegacyResponse::from($this->device->saveFingerprint(LegacyCallReader::from($request)));
    }

    public function saveUser(Request $request): Response
    {
        return LegacyResponse::from($this->device->saveUser(LegacyCallReader::from($request)));
    }

    public function updateSyncStatus(Request $request): Response
    {
        return LegacyResponse::from($this->device->updateSyncStatus(LegacyCallReader::from($request)));
    }

    public function stockPending(Request $request): Response
    {
        return LegacyResponse::from($this->device->stockPending(LegacyCallReader::from($request)));
    }

    public function stockConfirm(Request $request): Response
    {
        return LegacyResponse::from($this->device->stockConfirm(LegacyCallReader::from($request)));
    }
}
