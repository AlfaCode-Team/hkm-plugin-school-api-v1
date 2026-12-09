<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Domain\Stock;

/**
 * The school's own rule applied to a fingerprint verdict that the desktop
 * gateway reports.
 *
 * Mirrors `api/stock_signature_confirm.php` lines 81-115 and the failure-reason
 * expression on line 145:
 *
 *   - a match under the school's threshold is refused, whatever the gateway said
 *     (the gateway's own constant is not trusted);
 *   - in identify mode a match must name a student who is active in this school;
 *   - a refusal keeps the first reason that applies, and a refusal with no reason
 *     reads 'Empreinte non reconnue'.
 *
 * Pure. The student lookup is a fact the caller brings in (`$studentFound`), so
 * this class never touches the database.
 */
final class SignatureVerdict
{
    public const MODE_IDENTIFY = 'identify';

    /**
     * @return array{matched: bool, reason: string}
     */
    public static function decide(
        bool $matched,
        int $score,
        int $threshold,
        string $mode,
        string $matchedId,
        ?bool $studentFound,
        string $reason,
    ): array {
        if ($matched && $score < $threshold) {
            $matched = false;
            $reason  = sprintf('Score %d%% inférieur au seuil requis de %d%%.', $score, $threshold);
        }

        if ($matched && $mode === self::MODE_IDENTIFY) {
            if ($matchedId === '') {
                $matched = false;
                $reason  = 'Empreinte reconnue mais aucun élève associé.';
            } elseif ($studentFound === false) {
                $matched = false;
                $reason  = 'Élève identifié introuvable ou inactif dans cette école.';
            }
        }

        if (!$matched && $reason === '') {
            $reason = 'Empreinte non reconnue';
        }

        return ['matched' => $matched, 'reason' => $matched ? '' : $reason];
    }
}
