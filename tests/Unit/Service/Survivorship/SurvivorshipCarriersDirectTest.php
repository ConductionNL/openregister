<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for the six survivorship carriers that were only reached
 * through the survivorship service building them: the tier policy, the run,
 * the tier resolution run, a candidate's standing, a source and an attribute
 * claim. Each keeps exactly what it is given (the same instances and values,
 * a null date or anchor where one is allowed) and none can be changed after
 * it is built.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Survivorship;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use Error;
use OCA\OpenRegister\Service\Survivorship\AttributeClaim;
use OCA\OpenRegister\Service\Survivorship\CandidateStanding;
use OCA\OpenRegister\Service\Survivorship\SurvivorshipRun;
use OCA\OpenRegister\Service\Survivorship\SurvivorshipSource;
use OCA\OpenRegister\Service\Survivorship\SurvivorshipTierPolicy;
use OCA\OpenRegister\Service\Survivorship\SurvivorshipTrustLookup;
use OCA\OpenRegister\Service\Survivorship\TierResolutionRun;
use OCA\OpenRegister\Service\Survivorship\TrustTierResolverInterface;
use OCA\OpenRegister\Service\Survivorship\TrustTuple;
use PHPUnit\Framework\TestCase;

class SurvivorshipCarriersDirectTest extends TestCase
{
    private function policy(): SurvivorshipTierPolicy
    {
        return new SurvivorshipTierPolicy(['authentic', 'verified', 'self-reported'], 'self-reported', 'discard', 'peildatum');
    }

    public function testATierPolicyKeepsItsOrderDefaultDiscardAndAnchorField(): void
    {
        $policy = $this->policy();

        self::assertSame(['authentic', 'verified', 'self-reported'], $policy->tierOrder);
        self::assertSame(['self-reported', 'discard', 'peildatum'], [$policy->defaultTier, $policy->discardTier, $policy->anchorField]);
    }

    public function testASurvivorshipRunKeepsItsPolicyAndTrustLookup(): void
    {
        $asOf     = new DateTimeImmutable('2026-12-06T10:00:00Z');
        $resolver = $this->createStub(TrustTierResolverInterface::class);
        $trust    = new SurvivorshipTrustLookup('person', [['sourceSystem' => 'brp', 'tier' => 'authentic']], $resolver, $asOf);
        $policy   = $this->policy();
        $run      = new SurvivorshipRun($policy, $trust);

        self::assertSame($policy, $run->policy);
        self::assertSame($trust, $run->trust);
        self::assertSame(['person', $resolver, $asOf], [$run->trust->entityType, $run->trust->trustResolver, $run->trust->asOf]);
    }

    public function testATierResolutionRunKeepsTheTupleAndTheMomentItResolvesAt(): void
    {
        $tuple = new TrustTuple('person', 'adres', 'brp');
        $asOf  = new DateTimeImmutable('2026-01-01T00:00:00Z');
        $run   = new TierResolutionRun($tuple, $asOf);

        self::assertSame($tuple, $run->tuple);
        self::assertSame($asOf, $run->asOf);
        self::assertSame(['person', 'adres', 'brp'], [$run->tuple->entityType, $run->tuple->attribute, $run->tuple->sourceSystem]);
    }

    public function testACandidateStandingKeepsItsRankAndDateOrNoDate(): void
    {
        $date    = new DateTimeImmutable('2026-11-30T09:15:00Z');
        $dated   = new CandidateStanding(2, $date);
        $undated = new CandidateStanding(0, null);

        self::assertSame([2, $date], [$dated->rank, $dated->date]);
        self::assertSame(0, $undated->rank);
        self::assertNull($undated->date);
    }

    public function testAnAttributeClaimKeepsItsAttributeAndItsSourceWithOrWithoutAnAnchor(): void
    {
        $anchor   = new DateTimeImmutable('2026-10-01T00:00:00Z');
        $anchored = new SurvivorshipSource('brp', $anchor);
        $loose    = new SurvivorshipSource('portaal', null);

        $claim = new AttributeClaim('telefoonnummer', $anchored);

        self::assertSame('telefoonnummer', $claim->attribute);
        self::assertSame($anchored, $claim->source);
        self::assertSame(['brp', $anchor], [$claim->source->sourceSystem, $claim->source->anchor]);
        self::assertSame('portaal', $loose->sourceSystem);
        self::assertNull($loose->anchor);
    }

    public function testACarrierCannotBeChangedAfterItIsBuilt(): void
    {
        $standing = new CandidateStanding(1, null);

        $this->expectException(Error::class);

        // @phpstan-ignore-next-line -- the write is the assertion: a readonly carrier refuses it.
        $standing->rank = 5;
    }
}
