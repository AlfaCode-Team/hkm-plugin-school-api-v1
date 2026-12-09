<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Domain\School;

/**
 * The three school states, and the folding of every spelling the `schools`
 * table has ever held onto them.
 *
 * Mirrors `school_status_vocab.php` (elimu_school_status_vocabulary and
 * elimu_school_status_normalise, lines 30-127 of the legacy). The vocabulary is
 * copied, not imported, because the legacy file is a web include.
 *
 * PERMISSIVE ON UNKNOWNS, DELIBERATELY: a value that matches nothing resolves
 * to ACTIVE. That is the legacy's own rule (school_status_vocab.php:90-95), and
 * this port keeps it. The legacy logs the unknown value; this pure class cannot
 * log, so the caller that receives a raw value it does not recognise is the
 * place to log it (see {@see self::isRecognised()}).
 */
final class SchoolStatus
{
    public const ACTIVE       = 'active';
    public const PENDING      = 'pending';
    public const DISCONNECTED = 'deactivated';

    /** @var array<string, string> */
    private const VOCABULARY = [
        'active'       => self::ACTIVE,
        'actif'        => self::ACTIVE,
        'enabled'      => self::ACTIVE,
        'approved'     => self::ACTIVE,
        'approuve'     => self::ACTIVE,

        'pending'      => self::PENDING,
        'en attente'   => self::PENDING,
        'en_attente'   => self::PENDING,
        'attente'      => self::PENDING,
        'waiting'      => self::PENDING,
        'review'       => self::PENDING,

        'deactivated'  => self::DISCONNECTED,
        'disactive'    => self::DISCONNECTED,
        'disactivated' => self::DISCONNECTED,
        'deactive'     => self::DISCONNECTED,
        'inactive'     => self::DISCONNECTED,
        'inactif'      => self::DISCONNECTED,
        'desactive'    => self::DISCONNECTED,
        'desactivee'   => self::DISCONNECTED,
        'disabled'     => self::DISCONNECTED,
        'suspended'    => self::DISCONNECTED,
        'suspendu'     => self::DISCONNECTED,
        'blocked'      => self::DISCONNECTED,
        'bloque'       => self::DISCONNECTED,
        'archived'     => self::DISCONNECTED,
        'archive'      => self::DISCONNECTED,
        'deleted'      => self::DISCONNECTED,
        'supprime'     => self::DISCONNECTED,
    ];

    /** Fold a raw `schools.status` onto one of the three states. */
    public static function normalise(?string $raw): string
    {
        $key = self::key($raw);
        if ($key === '') {
            return self::ACTIVE; // legacy rows with no status
        }

        return self::VOCABULARY[$key]
            ?? self::VOCABULARY[str_replace('_', ' ', $key)]
            ?? self::ACTIVE;
    }

    /** True when the raw value is one the vocabulary knows (or blank). */
    public static function isRecognised(?string $raw): bool
    {
        $key = self::key($raw);

        return $key === ''
            || isset(self::VOCABULARY[$key])
            || isset(self::VOCABULARY[str_replace('_', ' ', $key)]);
    }

    public static function isDisconnected(?string $raw): bool
    {
        return self::normalise($raw) === self::DISCONNECTED;
    }

    /**
     * school_status_vocab.php:96-120 — lower-case, fold the accents without
     * iconv/intl, turn '-' and '.' into spaces, collapse whitespace.
     */
    private static function key(?string $raw): string
    {
        $key = strtolower(trim((string) $raw));

        $key = strtr($key, [
            'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a',
            'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
            'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
            'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o',
            'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c', 'ñ' => 'n',
        ]);
        $key = str_replace(['-', '.'], ' ', $key);

        return preg_replace('/\s+/', ' ', $key) ?? $key;
    }
}
