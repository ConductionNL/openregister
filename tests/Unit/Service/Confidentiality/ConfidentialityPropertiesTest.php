<?php

/**
 * Tests for ConfidentialityProperties: the property names a confidentiality rule reads.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Confidentiality
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Confidentiality;

use OCA\OpenRegister\Service\Confidentiality\ConfidentialityProperties;
use OCA\OpenRegister\Service\Confidentiality\ConfidentialityRule;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/confidentiality-classification/spec.md#requirement-read-access-to-a-classified-object-must-require-tier-clearance-or-a-met-release-condition
 */
final class ConfidentialityPropertiesTest extends TestCase {

	public function testItCarriesTheThreeNames(): void {
		$names = new ConfidentialityProperties(tier: 'level', ground: 'grond', releaseAt: 'openbaarOp');

		$this->assertSame('level', $names->tier);
		$this->assertSame('grond', $names->ground);
		$this->assertSame('openbaarOp', $names->releaseAt);
	}

	public function testOnlyATierLeavesTheOthersUnset(): void {
		$names = new ConfidentialityProperties(tier: 'level');

		$this->assertSame('level', $names->tier);
		$this->assertNull($names->ground);
		$this->assertNull($names->releaseAt);
	}

	public function testARuleReadsTheGroundAndReleaseFromTheirOwnProperties(): void {
		$rule = ConfidentialityRule::fromBlock(
			block: [
				'tierProperty' => 'level',
				'tiers' => ['public', 'secret'],
				'clearance' => ['secret' => 'cleared'],
				'groundProperty' => 'grond',
				'releaseAtProperty' => 'openbaarOp',
			],
			properties: ['level' => ['type' => 'string'], 'grond' => ['type' => 'string'], 'openbaarOp' => ['type' => 'string', 'format' => 'date-time']]
		);

		$described = $rule->describe(
			object: ['level' => 'secret', 'grond' => 'art. 5.1', 'openbaarOp' => '2030-01-01T00:00:00+00:00'],
			now: new \DateTimeImmutable('2026-01-01T00:00:00+00:00')
		);

		$this->assertSame('art. 5.1', $described['ground']);
		$this->assertSame('2030-01-01T00:00:00+00:00', $described['releaseAt']);
		$this->assertContains(
			['group' => ConfidentialityRule::EVERYONE, 'match' => ['openbaarOp' => ['$lte' => '$now']]],
			$rule->readRules()
		);
	}
}//end class
