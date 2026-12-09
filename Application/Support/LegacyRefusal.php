<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Application\Support;

/**
 * A sibling contract refused the request with a reason the caller can show.
 *
 * Adapters translate a sibling's own refusal exception into this, so no
 * Plugins\SchoolAttendance\… exception class escapes the adapter that threw it
 * (the same rule the kernel applies to vendor exceptions).
 */
final class LegacyRefusal extends \RuntimeException {}
