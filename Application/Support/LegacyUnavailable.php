<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Application\Support;

/**
 * A port has no adapter bound in this deployment, so the write it was asked to
 * make did not happen.
 *
 * Reads answer the legacy's own "nothing found" value instead (see each port's
 * Unwired default). A WRITE must not do that: a 200 {"success":true} for a
 * token that was never stored is the one answer a client cannot recover from,
 * because it believes the thing happened. So a write throws this, and the
 * service renders the endpoint's OWN legacy failure envelope — which is what the
 * legacy itself returned on a database error — so the device or the app keeps
 * its copy and tries again.
 */
final class LegacyUnavailable extends \RuntimeException
{
    public static function for(string $port, string $operation): self
    {
        return new self("{$port}::{$operation} has no adapter bound in this deployment.");
    }
}
