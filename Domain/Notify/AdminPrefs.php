<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Domain\Notify;

/**
 * The school-admin's notification categories and the per-phone preferences.
 *
 * Mirrors `AdminNotifier::CATEGORIES` (api/services/AdminNotifier.php:30-47,
 * sixteen entries, in the legacy's order) and `AdminNotifier::decodePrefs()`
 * (lines 151-164). The decode is reproduced by the same steps: JSON in, the
 * known categories kept in the order given, `sound` cast to bool.
 */
final class AdminPrefs
{
    /** @var array<string, string> */
    public const CATEGORIES = [
        'payments'      => 'Paiements',
        'expenses'      => 'Dépenses & réquisitions',
        'salaries'      => 'Salaires',
        'delays'        => 'Délais de paiement',
        'exemptions'    => 'Exonérations & frais individuels',
        'rate'          => 'Taux du jour',
        'settings'      => 'Paramètres comptables',
        'trash'         => 'Corbeille',
        'registrations' => 'Inscriptions (élèves, enseignants, personnel)',
        'attendance'    => 'Présences (chaque pointage)',
        'messages'      => 'Messages',
        'publications'  => 'Publications à approuver',
        'discipline'    => 'Discipline & comptes',
        'documents'     => 'Courrier',
        'visitors'      => 'Visiteurs & récupérations',
        'stock'         => 'Intendance',
    ];

    /**
     * @return array{muted: list<string>, silent: list<string>, sound: bool}
     */
    public static function decode(?string $json): array
    {
        $p = $json ? json_decode($json, true) : null;
        $p = is_array($p) ? $p : [];

        $clean = static fn (mixed $v): array => array_values(array_intersect(
            is_array($v) ? array_map('strval', $v) : [],
            array_keys(self::CATEGORIES),
        ));

        return [
            'muted'  => $clean($p['muted'] ?? []),
            'silent' => $clean($p['silent'] ?? []),
            'sound'  => array_key_exists('sound', $p) ? (bool) $p['sound'] : true,
        ];
    }

    /** `decodePrefs(json_encode([...]))` as api/admin/prefs.php:31-35 calls it. */
    public static function fromBody(mixed $muted, mixed $silent, mixed $sound): array
    {
        return self::decode(json_encode([
            'muted'  => $muted ?? [],
            'silent' => $silent ?? [],
            'sound'  => $sound ?? true,
        ]) ?: null);
    }
}
