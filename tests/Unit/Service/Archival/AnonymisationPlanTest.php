<?php

/**
 * Tests for the plan that describes one anonymisation before it runs.
 *
 * Pins that the plan carries the record, profile and salt fingerprint it was
 * given, copies the payload's before, after, changed and kept properties, and
 * reports whether it would change anything at all.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/retention-management/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Service\Archival\AnonymisationPlan;
use OCA\OpenRegister\Service\Archival\AnonymisedPayload;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for AnonymisationPlan.
 */
class AnonymisationPlanTest extends TestCase {

	public function testThePlanCarriesItsIdentityAndThePayloadFields(): void {
		$payload = new AnonymisedPayload(
			['name' => 'Alice', 'city' => 'Utrecht'],
			['name' => 'pseudo-1', 'city' => 'Utrecht'],
			['name'],
			['city']
		);

		$plan = new AnonymisationPlan('uuid-1', 'standard', $payload, 'salt-abc');

		$this->assertSame('uuid-1', $plan->objectUuid);
		$this->assertSame('standard', $plan->profileName);
		$this->assertSame('salt-abc', $plan->saltFingerprint);
		$this->assertSame(['name' => 'Alice', 'city' => 'Utrecht'], $plan->before);
		$this->assertSame(['name' => 'pseudo-1', 'city' => 'Utrecht'], $plan->after);
		$this->assertSame(['name'], $plan->changedProperties);
		$this->assertSame(['city'], $plan->keptProperties);
	}

	public function testAPlanThatChangesAPropertyTouchesSomething(): void {
		$payload = new AnonymisedPayload(['a' => 1], ['a' => 2], ['a'], []);

		$this->assertTrue((new AnonymisationPlan('u', 'p', $payload, 's'))->touchesAnything());
	}

	public function testAPlanWithNoChangedPropertiesTouchesNothing(): void {
		$payload = new AnonymisedPayload(['a' => 1], ['a' => 1], [], ['a']);

		$this->assertFalse((new AnonymisationPlan('u', 'p', $payload, 's'))->touchesAnything());
	}
}
