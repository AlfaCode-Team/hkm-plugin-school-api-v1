<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Domain\School;

/**
 * The payload a phone gets when its school is suspended: who to call, and the
 * reference to quote.
 *
 * Mirrors `school_disconnected_payload()` and `elimu_school_reference()` in the
 * legacy (api/_bootstrap.php:319-336, school_status_vocab.php:129-161), and the
 * support channels verbatim (school_status_vocab.php:134-145). The message
 * strings are the legacy's; the frozen-strings test reads them out of the
 * legacy file.
 */
final class DisconnectionNotice
{
    public const MESSAGE_SESSION = "L'accès de votre école à Elimu a été suspendu. Contactez l'administration Elimu.";
    public const MESSAGE_STUDENT = "L'accès de cette école à Elimu a été suspendu. Vos autres enfants restent accessibles.";

    /**
     * @param array<string, mixed> $school
     * @return array{school: array<string, string>, reference: string, support: array<string, string>}
     */
    public static function payload(array $school): array
    {
        $name = (string) ($school['school_name'] ?? '');
        $code = (string) ($school['school_id'] ?? '');

        return [
            'school' => [
                'name'    => $name,
                'code'    => $code,
                'logo'    => (string) ($school['school_logo'] ?? ''),
                'city'    => (string) ($school['city'] ?? ''),
                'country' => (string) ($school['country'] ?? ''),
                'email'   => (string) ($school['school_email'] ?? ''),
            ],
            'reference' => self::reference($code, $name),
            'support'   => self::supportChannels(),
        ];
    }

    /** school_status_vocab.php:153-161 */
    public static function reference(string $schoolCode, string $fallbackSeed = ''): string
    {
        if ($schoolCode !== '') {
            $clean = preg_replace('/[^A-Za-z0-9]/', '', $schoolCode) ?: 'XXXXXX';

            return 'ELM-' . strtoupper(substr($clean, -6));
        }

        return 'ELM-' . strtoupper(substr(md5($fallbackSeed), 0, 6));
    }

    /** school_status_vocab.php:134-145 */
    public static function supportChannels(): array
    {
        return [
            'email'     => 'support@elimudrc.com',
            'email_alt' => 'elimudrc@gmail.com',
            'phone_cd'  => '+243997179108',
            'phone_ug'  => '+256703035070',
            'site'      => 'https://elimudrc.com',
            'address'   => 'Boulevard du 30 Juin, Kinshasa — République Démocratique du Congo',
            'hours'     => 'Lundi – Vendredi, 08h00 – 17h00 (GMT+1)',
        ];
    }
}
