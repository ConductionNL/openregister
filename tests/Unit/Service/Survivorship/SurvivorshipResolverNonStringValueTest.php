<?php

/**
 * SurvivorshipResolver over a non-string attribute value.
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
 * @spec openspec/changes/mdm-survivorship-engine/tasks.md#7.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Survivorship;

use DateTimeImmutable;
use OCA\OpenRegister\Service\Survivorship\GoldenRecordRequest;
use OCA\OpenRegister\Service\Survivorship\SurvivorshipResolver;
use OCA\OpenRegister\Service\Survivorship\SurvivorshipTrustLookup;
use OCA\OpenRegister\Service\Survivorship\TrustTierResolver;
use OCA\OpenRegister\Service\Survivorship\AttributeClaim;
use OCA\OpenRegister\Service\Survivorship\CandidateStanding;
use OCA\OpenRegister\Service\Survivorship\SourceFreshness;
use OCA\OpenRegister\Service\Survivorship\SurvivorshipDate;
use OCA\OpenRegister\Service\Survivorship\SurvivorshipRun;
use OCA\OpenRegister\Service\Survivorship\SurvivorshipSource;
use OCA\OpenRegister\Service\Survivorship\SurvivorshipTierPolicy;
use OCA\OpenRegister\Service\Survivorship\TierPosition;
use OCA\OpenRegister\Service\Survivorship\TierResolutionRun;
use OCA\OpenRegister\Service\Survivorship\TrustTuple;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A number, a boolean false and a zero are present values: they compete and can win.
 */
#[CoversClass(SurvivorshipResolver::class)]
#[UsesClass(TrustTuple::class)]
#[UsesClass(TrustTierResolver::class)]
#[UsesClass(TierResolutionRun::class)]
#[UsesClass(TierPosition::class)]
#[UsesClass(SurvivorshipTrustLookup::class)]
#[UsesClass(SurvivorshipTierPolicy::class)]
#[UsesClass(SurvivorshipSource::class)]
#[UsesClass(SurvivorshipRun::class)]
#[UsesClass(SurvivorshipDate::class)]
#[UsesClass(SourceFreshness::class)]
#[UsesClass(GoldenRecordRequest::class)]
#[UsesClass(CandidateStanding::class)]
#[UsesClass(AttributeClaim::class)]
final class SurvivorshipResolverNonStringValueTest extends TestCase {

	public function testNonStringValuesArePresent(): void {
		$sources = [
			['sourceSystem' => 'crm', 'lastUpdated' => '2026-05-01', 'values' => ['employees' => 0, 'active' => false, 'tags' => ['a']]],
		];

		$result = (new SurvivorshipResolver())->resolve(
			request: new GoldenRecordRequest(
				sourceRecords: $sources,
				config: [
					'sourceLinkField' => 'sources',
					'goldenRecordField' => 'goldenRecord',
					'provenanceField' => 'attributeProvenance',
					'tierOrder' => ['discard', 'bronze', 'silver', 'gold'],
					'defaultTier' => 'bronze',
					'discardTier' => 'discard',
					'freshnessAnchorField' => 'lastUpdated',
				],
				trust: new SurvivorshipTrustLookup('organisation', [], new TrustTierResolver(), new DateTimeImmutable('2026-06-01'))
			)
		);

		$this->assertSame(0, $result['goldenRecord']['employees']);
		$this->assertFalse($result['goldenRecord']['active']);
		$this->assertSame(['a'], $result['goldenRecord']['tags']);
	}//end testNonStringValuesArePresent()
}//end class
