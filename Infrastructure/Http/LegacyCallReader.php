<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Infrastructure\Http;

use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Request;
use Plugins\SchoolApiV1\Application\Support\LegacyCall;

/**
 * Reads a kernel Request the way PHP read it for the legacy file.
 *
 * This is the ONLY place the port touches a Request, and the only place that
 * decides what `$_POST` and `$_REQUEST` would have contained. The rules are the
 * ones LegacyCall documents:
 *   - the form is the body of a POST whose Content-Type is not JSON, and is
 *     empty otherwise (PHP fills $_POST only for a POST, and only for a form);
 *   - the raw body is kept whole, so the JSON decode ignores the Content-Type
 *     as json_body() does;
 *   - the origin is taken from the Host header, as the legacy takes it, and the
 *     scheme from the connection.
 */
final class LegacyCallReader
{
    public static function from(Request $request): LegacyCall
    {
        $method = strtoupper($request->method());

        $form = ($method === 'POST' && !$request->isJson())
            ? $request->body()
            : [];

        $host   = (string) ($request->header('Host') ?? 'localhost');
        $scheme = $request->isSecure() ? 'https' : 'http';

        return LegacyCall::of(
            method: $method,
            authorization: $request->header('Authorization'),
            query: $request->queryAll(),
            form: $form,
            raw: $request->rawBody(),
            origin: $scheme . '://' . $host,
        );
    }
}
