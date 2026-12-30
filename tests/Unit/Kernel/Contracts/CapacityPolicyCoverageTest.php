<?php

declare(strict_types=1);

/**
 * The capacity policy: per capacity in which a person appears, release or withhold, and on which ground.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts
 *
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 */

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts;

use OCA\OpenRegister\Kernel\Contracts\CapacityPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CapacityPolicy::class)]
final class CapacityPolicyCoverageTest extends TestCase {

	public function testNothingStoredGivesTheDefaultPolicy(): void {
		$this->assertSame(CapacityPolicy::DEFAULT, CapacityPolicy::fromStored(stored: null)->rules());
		$this->assertSame(CapacityPolicy::DEFAULT, CapacityPolicy::fromStored(stored: 'release everything')->rules());
		$this->assertSame(CapacityPolicy::DEFAULT, CapacityPolicy::fromStored(stored: [])->rules());
	}

	public function testAStoredRuleReplacesTheDefaultForItsCapacityOnly(): void {
		$policy = CapacityPolicy::fromStored(stored: [CapacityPolicy::PROFESSIONAL => ['decision' => 'release']]);

		$this->assertSame(['decision' => 'release', 'ground' => null], $policy->ruleFor(capacity: CapacityPolicy::PROFESSIONAL));
		$this->assertSame(CapacityPolicy::DEFAULT[CapacityPolicy::PRIVATE], $policy->ruleFor(capacity: CapacityPolicy::PRIVATE));
		$this->assertSame(CapacityPolicy::DEFAULT[CapacityPolicy::PUBLIC_OFFICE], $policy->ruleFor(capacity: CapacityPolicy::PUBLIC_OFFICE));
	}

	public function testAWithholdKeepsItsOwnGroundTrimmed(): void {
		$policy = CapacityPolicy::fromStored(stored: [CapacityPolicy::PRIVATE => ['decision' => 'withhold', 'ground' => ' 5.1.1d ']]);

		$this->assertSame(['decision' => 'withhold', 'ground' => '5.1.1d'], $policy->ruleFor(capacity: CapacityPolicy::PRIVATE));
	}

	public function testAWithholdWithoutAGroundFallsBackToTheCapacitysDefaultGround(): void {
		$policy = CapacityPolicy::fromStored(stored: [
			CapacityPolicy::PRIVATE       => ['decision' => 'withhold', 'ground' => '  '],
			CapacityPolicy::PUBLIC_OFFICE => ['decision' => 'withhold'],
		]);

		$this->assertSame(['decision' => 'withhold', 'ground' => '5.1.2e'], $policy->ruleFor(capacity: CapacityPolicy::PRIVATE));
		// Public office has no default ground, so its withhold carries none.
		$this->assertSame(['decision' => 'withhold', 'ground' => null], $policy->ruleFor(capacity: CapacityPolicy::PUBLIC_OFFICE));
	}

	public function testAReleaseMayNameAGround(): void {
		$policy = CapacityPolicy::fromStored(stored: [CapacityPolicy::UNKNOWN => ['decision' => 'release', 'ground' => 'consent']]);

		$this->assertSame(['decision' => 'release', 'ground' => 'consent'], $policy->ruleFor(capacity: CapacityPolicy::UNKNOWN));
	}

	public function testAnUnknownDecisionOrAMalformedRuleKeepsTheDefault(): void {
		$policy = CapacityPolicy::fromStored(stored: [
			CapacityPolicy::PROFESSIONAL  => ['decision' => 'publish'],
			CapacityPolicy::PRIVATE       => 'release',
			CapacityPolicy::PUBLIC_OFFICE => ['ground' => 'x'],
			'celebrity'                   => ['decision' => 'release'],
		]);

		$this->assertSame(CapacityPolicy::DEFAULT, $policy->rules());
	}

	public function testACapacityThePolicyDoesNotKnowGetsTheUnknownRule(): void {
		$policy = CapacityPolicy::fromStored(stored: [CapacityPolicy::UNKNOWN => ['decision' => 'release']]);

		$this->assertSame(['decision' => 'release', 'ground' => null], $policy->ruleFor(capacity: 'celebrity'));
	}
}
