<?php

/**
 * How a stored capacity policy is read back, rule by rule.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts;

use OCA\OpenRegister\Kernel\Contracts\CapacityPolicy;
use PHPUnit\Framework\TestCase;

/**
 * CapacityPolicy::fromStored keeps the defaults for anything it cannot read as a rule.
 */
class CapacityPolicyFromStoredTest extends TestCase {

	public function testSomethingThatIsNotAnArrayGivesTheDefaults(): void {
		$this->assertSame(CapacityPolicy::DEFAULT, CapacityPolicy::fromStored(stored: 'nonsense')->rules());
	}

	public function testARuleWithAnUnknownDecisionOrNoArrayKeepsItsDefault(): void {
		$policy = CapacityPolicy::fromStored(
			stored: [
				CapacityPolicy::PUBLIC_OFFICE => ['decision' => 'maybe', 'ground' => 'x'],
				CapacityPolicy::PRIVATE       => 'release',
			]
		);

		$this->assertSame(CapacityPolicy::DEFAULT[CapacityPolicy::PUBLIC_OFFICE], $policy->ruleFor(CapacityPolicy::PUBLIC_OFFICE));
		$this->assertSame(CapacityPolicy::DEFAULT[CapacityPolicy::PRIVATE], $policy->ruleFor(CapacityPolicy::PRIVATE));
	}

	public function testAReleaseWithABlankGroundHasNoGround(): void {
		$policy = CapacityPolicy::fromStored(stored: [CapacityPolicy::PROFESSIONAL => ['decision' => 'release', 'ground' => '  ']]);

		$this->assertSame(['decision' => 'release', 'ground' => null], $policy->ruleFor(CapacityPolicy::PROFESSIONAL));
	}

	public function testAWithholdWithoutAGroundTakesTheDefaultGround(): void {
		$policy = CapacityPolicy::fromStored(stored: [CapacityPolicy::PROFESSIONAL => ['decision' => 'withhold', 'ground' => '']]);

		$this->assertSame(['decision' => 'withhold', 'ground' => '5.1.2e'], $policy->ruleFor(CapacityPolicy::PROFESSIONAL));
	}

	public function testAGivenGroundIsTrimmedAndKept(): void {
		$policy = CapacityPolicy::fromStored(stored: [CapacityPolicy::UNKNOWN => ['decision' => 'withhold', 'ground' => ' 5.1.2d ']]);

		$this->assertSame(['decision' => 'withhold', 'ground' => '5.1.2d'], $policy->ruleFor(CapacityPolicy::UNKNOWN));
	}
}
