<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Infrastructure\Http;

use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Response;
use Plugins\SchoolApiV1\Application\Support\LegacyReply;

/**
 * Converts a service's LegacyReply into the kernel's Response.
 *
 * The kernel encodes JSON with JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE.
 * The legacy files use three different flag sets, some of them the default
 * (which escapes "/" and non-ASCII). The bytes differ; the DECODED value does
 * not, and it is the decoded value a client reads. WireFormatTest asserts the
 * kernel's bytes, and PORT.md §4 records the difference.
 */
final class LegacyResponse
{
    public static function from(LegacyReply $reply): Response
    {
        return match ($reply->kind) {
            'html'   => Response::html((string) $reply->body, $reply->status),
            'silent' => new Response('', $reply->status, ['Content-Type' => 'application/json']),
            default  => Response::json($reply->body, $reply->status),
        };
    }
}
