<?php

/**
 * Tests for CapacityPolicy: which stored rules replace the shipped default.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/specs
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts;

use OCA\OpenRegister\Kernel\Contracts\CapacityPolicy;
use PHPUnit\Framework\TestCase;

/**
 * A stored policy replaces only the capacities it states with a release or withhold.
 */
final class CapacityPolicyTest extends TestCase {

	/**
	 * A stored value that is not a map keeps the whole shipped default.
	 *
	 * @return void
	 */
	public function testAnythingButAMapKeepsTheDefault(): void {
		self::assertSame(expected: CapacityPolicy::DEFAULT, actual: CapacityPolicy::fromStored(stored: null)->rules());
		self::assertSame(expected: CapacityPolicy::DEFAULT, actual: CapacityPolicy::fromStored(stored: 'release')->rules());
	}//end testAnythingButAMapKeepsTheDefault()

	/**
	 * A missing capacity, a non-array rule and an unknown decision keep that capacity's default.
	 *
	 * @return void
	 */
	public function testAMissingOrUnknownRuleKeepsItsDefault(): void {
		$rules = CapacityPolicy::fromStored(stored: [
			CapacityPolicy::PROFESSIONAL => 'release',
			CapacityPolicy::PRIVATE      => ['decision' => 'publish'],
		])->rules();

		self::assertSame(expected: CapacityPolicy::DEFAULT, actual: $rules);
	}//end testAMissingOrUnknownRuleKeepsItsDefault()

	/**
	 * A release replaces the default and keeps its own ground, or none.
	 *
	 * @return void
	 */
	public function testAReleaseReplacesTheDefault(): void {
		$policy = CapacityPolicy::fromStored(stored: [
			CapacityPolicy::PROFESSIONAL => ['decision' => 'release'],
			CapacityPolicy::PRIVATE      => ['decision' => 'release', 'ground' => ' note '],
		]);

		self::assertSame(expected: ['decision' => 'release', 'ground' => null], actual: $policy->ruleFor(capacity: CapacityPolicy::PROFESSIONAL));
		self::assertSame(expected: ['decision' => 'release', 'ground' => 'note'], actual: $policy->ruleFor(capacity: CapacityPolicy::PRIVATE));
	}//end testAReleaseReplacesTheDefault()

	/**
	 * A withhold keeps its own trimmed ground, and one without a ground takes the default ground.
	 *
	 * @return void
	 */
	public function testAWithholdWithoutAGroundTakesTheDefaultGround(): void {
		$policy = CapacityPolicy::fromStored(stored: [
			CapacityPolicy::PUBLIC_OFFICE => ['decision' => 'withhold', 'ground' => '  '],
			CapacityPolicy::PROFESSIONAL  => ['decision' => 'withhold'],
			CapacityPolicy::PRIVATE       => ['decision' => 'withhold', 'ground' => ' 5.1.1d '],
		]);

		self::assertSame(expected: ['decision' => 'withhold', 'ground' => null], actual: $policy->ruleFor(capacity: CapacityPolicy::PUBLIC_OFFICE));
		self::assertSame(expected: ['decision' => 'withhold', 'ground' => '5.1.2e'], actual: $policy->ruleFor(capacity: CapacityPolicy::PROFESSIONAL));
		self::assertSame(expected: ['decision' => 'withhold', 'ground' => '5.1.1d'], actual: $policy->ruleFor(capacity: CapacityPolicy::PRIVATE));
	}//end testAWithholdWithoutAGroundTakesTheDefaultGround()

	/**
	 * An unknown capacity reads as `unknown`.
	 *
	 * @return void
	 */
	public function testAnUnknownCapacityReadsAsUnknown(): void {
		$policy = CapacityPolicy::fromStored(stored: [CapacityPolicy::UNKNOWN => ['decision' => 'release']]);

		self::assertSame(expected: ['decision' => 'release', 'ground' => null], actual: $policy->ruleFor(capacity: 'elsewhere'));
	}//end testAnUnknownCapacityReadsAsUnknown()
}//end class
