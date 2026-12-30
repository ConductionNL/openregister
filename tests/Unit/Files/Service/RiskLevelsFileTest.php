<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Files\Service;

use OCA\OpenRegister\Files\Service\RiskLevelService;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityVocabulary;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The risk tables RiskLevelService reads from risk-levels.json: every entity
 * type the vocabulary names has a base tier, every tier is one of the
 * service's RISK_* levels, and the levels rank from none to very high.
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\RiskLevelService::class)]
class RiskLevelsFileTest extends TestCase {

	/**
	 * @param string $table The table's key in the JSON file
	 *
	 * @return array<string, string|int>
	 */
	private static function levels(string $table): array {
		return (new ReflectionMethod(RiskLevelService::class, 'levels'))->invoke(null, $table);
	}

	public function testTheLevelsRankFromNoneToVeryHigh(): void {
		$this->assertSame(
			[
				RiskLevelService::RISK_NONE      => 0,
				RiskLevelService::RISK_LOW       => 1,
				RiskLevelService::RISK_MEDIUM    => 2,
				RiskLevelService::RISK_HIGH      => 3,
				RiskLevelService::RISK_VERY_HIGH => 4,
			],
			self::levels('order')
		);
	}

	public function testEveryVocabularyEntityTypeHasABaseTier(): void {
		$this->assertSame(
			[
				EntityVocabulary::ENTITY_TYPE_SSN           => RiskLevelService::RISK_VERY_HIGH,
				EntityVocabulary::ENTITY_TYPE_EMAIL         => RiskLevelService::RISK_HIGH,
				EntityVocabulary::ENTITY_TYPE_IBAN          => RiskLevelService::RISK_HIGH,
				EntityVocabulary::ENTITY_TYPE_PERSON        => RiskLevelService::RISK_MEDIUM,
				EntityVocabulary::ENTITY_TYPE_PHONE         => RiskLevelService::RISK_MEDIUM,
				EntityVocabulary::ENTITY_TYPE_LICENSE_PLATE => RiskLevelService::RISK_MEDIUM,
				EntityVocabulary::ENTITY_TYPE_ADDRESS       => RiskLevelService::RISK_MEDIUM,
				EntityVocabulary::ENTITY_TYPE_LOCATION      => RiskLevelService::RISK_LOW,
				EntityVocabulary::ENTITY_TYPE_ORGANIZATION  => RiskLevelService::RISK_LOW,
				EntityVocabulary::ENTITY_TYPE_DATE          => RiskLevelService::RISK_LOW,
				EntityVocabulary::ENTITY_TYPE_IP_ADDRESS    => RiskLevelService::RISK_LOW,
			],
			self::levels('entityRisk')
		);
	}

	public function testEveryBaseTierIsARankedLevel(): void {
		foreach (self::levels('entityRisk') as $type => $tier) {
			$this->assertArrayHasKey($tier, self::levels('order'), $type);
		}
	}
}
