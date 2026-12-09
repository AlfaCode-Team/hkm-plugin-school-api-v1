<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Application\Services;

use Plugins\SchoolApiV1\API\Contracts\SchoolApiV1Contract;
use Plugins\SchoolApiV1\Application\Support\EndpointCatalogue;

/** The published contract's implementation: the inventory, read-only. */
final class CatalogueService implements SchoolApiV1Contract
{
    public function catalogue(): array
    {
        return EndpointCatalogue::all();
    }
}
