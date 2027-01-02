<?php

/**
 * SurvivorshipTrustLookup unit tests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Survivorship
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/mdm-survivorship/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Survivorship;

use DateTimeImmutable;
use OCA\OpenRegister\Service\Survivorship\SurvivorshipTrustLookup;
use OCA\OpenRegister\Service\Survivorship\TierResolutionRun;
use OCA\OpenRegister\Service\Survivorship\TrustTierResolverInterface;
use OCA\OpenRegister\Service\Survivorship\TrustTuple;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * SurvivorshipTrustLookup::tierOf asks the resolver for a tuple at the lookup's own instant and rows.
 */
#[CoversClass(\OCA\OpenRegister\Service\Survivorship\SurvivorshipTrustLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\Survivorship\TrustTuple::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Survivorship\TierResolutionRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Survivorship\TrustTuple::class)]
final class SurvivorshipTrustLookupTest extends TestCase {

	public function testTierOfAsksTheResolverWithTheLookupsInstantAndRows(): void {
		$asOf  = new DateTimeImmutable('2026-06-01T00:00:00+00:00');
		$rows  = [['entityType' => 'organisation', 'attribute' => 'name', 'sourceSystem' => 'crm', 'trustTier' => 'gold']];
		$tuple = new TrustTuple('organisation', 'name', 'crm');

		$resolver = $this->createMock(TrustTierResolverInterface::class);
		$resolver->expects($this->once())->method('resolveTier')
			->with(
				$this->callback(static fn (TierResolutionRun $run): bool => $run->tuple === $tuple && $run->asOf === $asOf),
				$rows
			)
			->willReturn('gold');

		$lookup = new SurvivorshipTrustLookup('organisation', $rows, $resolver, $asOf);

		$this->assertSame('gold', $lookup->tierOf(tuple: $tuple));
	}

	public function testTierOfPassesOnANullWhenNoRowApplies(): void {
		$resolver = $this->createMock(TrustTierResolverInterface::class);
		$resolver->method('resolveTier')->willReturn(null);

		$lookup = new SurvivorshipTrustLookup('organisation', [], $resolver, new DateTimeImmutable());

		$this->assertNull($lookup->tierOf(tuple: new TrustTuple('organisation', 'name', 'crm')));
	}
}
