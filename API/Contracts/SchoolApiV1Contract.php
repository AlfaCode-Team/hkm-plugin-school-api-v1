<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\API\Contracts;

/**
 * Published contract for `school.api_v1`.
 *
 * FROZEN adapter for the legacy `/api/**` surface that the React Native app and
 * the ElimuGateway desktop client call. The wire format is the specification: a
 * key, a value type, a message or a status code that a deployed client parses is
 * reproduced, including where the legacy is wrong (docs/PORT.md).
 *
 * WHAT OTHER MODULES GET. This module's real surface is HTTP, declared in
 * module.json. Nothing outside it should call into it. The one method here
 * reports the inventory, so a tool can list what the port serves and how each
 * endpoint is gated. There is no pass-through to a service or a port on purpose.
 *
 * @see docs/PORT.md §1 for the inventory this reports.
 */
interface SchoolApiV1Contract
{
    /**
     * Every legacy entry point the port knows about, and how it answers.
     *
     * @return list<array{id: string, path: string, file: string, methods: list<string>, auth: string, handler: string, returnsData: bool, routed: bool}>
     */
    public function catalogue(): array;
}
