<?php

declare(strict_types=1);

namespace Plugins\SchoolApiV1\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolApiV1\Domain\Stock\SignatureVerdict;

final class SignatureVerdictTest extends TestCase
{
    #[Test]
    public function a_match_above_the_threshold_stands(): void
    {
        $this->assertSame(['matched' => true, 'reason' => ''], SignatureVerdict::decide(true, 80, 60, 'verify', '', null, ''));
    }

    #[Test]
    public function a_match_below_the_school_threshold_is_refused_whatever_the_gateway_said(): void
    {
        $d = SignatureVerdict::decide(true, 59, 60, 'verify', '', null, '');

        $this->assertFalse($d['matched']);
        $this->assertSame('Score 59% inférieur au seuil requis de 60%.', $d['reason']);
    }

    #[Test]
    public function identify_mode_needs_a_named_student(): void
    {
        $d = SignatureVerdict::decide(true, 90, 60, 'identify', '', null, '');

        $this->assertFalse($d['matched']);
        $this->assertSame('Empreinte reconnue mais aucun élève associé.', $d['reason']);
    }

    #[Test]
    public function identify_mode_refuses_a_student_who_is_not_active_here(): void
    {
        $d = SignatureVerdict::decide(true, 90, 60, 'identify', 'ST-9', false, '');

        $this->assertFalse($d['matched']);
        $this->assertSame('Élève identifié introuvable ou inactif dans cette école.', $d['reason']);
    }

    #[Test]
    public function a_refusal_without_a_reason_reads_empreinte_non_reconnue(): void
    {
        $this->assertSame('Empreinte non reconnue', SignatureVerdict::decide(false, 10, 60, 'verify', '', null, '')['reason']);
    }

    #[Test]
    public function a_refusal_keeps_the_gateway_reason_when_no_rule_applies(): void
    {
        $this->assertSame('capteur sale', SignatureVerdict::decide(false, 10, 60, 'verify', '', null, 'capteur sale')['reason']);
    }

    #[Test]
    public function a_match_clears_any_reason(): void
    {
        $this->assertSame('', SignatureVerdict::decide(true, 99, 60, 'verify', '', null, 'stale')['reason']);
    }
}
