<?php

/**
 * A slot table step claims the first free slot and releases a held one.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowStateHandle;
use OCA\OpenRegister\Service\Flow\Nodes\FlowStateSlots;
use OCA\OpenRegister\Service\Flow\Nodes\FlowStateStep;
use PHPUnit\Framework\TestCase;

/**
 * Calls FlowStateSlots::claim() and ::release() by name.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
class FlowStateSlotsDirectTest extends TestCase {

	/**
	 * A step over the slot table `desks` with the given extra config.
	 *
	 * @param FlowStateHandle      $state  The flow's state.
	 * @param array<string, mixed> $config Extra step config.
	 *
	 * @return FlowStateStep
	 */
	private function step(FlowStateHandle $state, array $config=[]): FlowStateStep {
		return new FlowStateStep(state: $state, config: ($config + ['slots' => 'desks', 'capacity' => 2]));
	}//end step()

	/**
	 * The first free slot goes to the item's holder, with the fields the step records.
	 *
	 * @return void
	 */
	public function testClaimTakesTheFirstFreeSlotForTheHolder(): void {
		$state = new FlowStateHandle(values: ['desks' => ['1' => 'ann']]);
		$step  = $this->step(state: $state, config: ['record' => ['case', 'holder', 'since', '']]);

		$json = (new FlowStateSlots())->claim(step: $step, json: ['holder' => 'bob', 'case' => 'Z-1']);

		$this->assertTrue(condition: $json['claimed']);
		$this->assertSame(expected: 2, actual: $json['slot']);
		$slots = $state->get(key: 'desks');
		$this->assertSame(expected: ['holder' => 'ann', 'since' => null], actual: $slots['1']);
		$this->assertSame(expected: 'bob', actual: $slots['2']['holder']);
		$this->assertSame(expected: 'Z-1', actual: $slots['2']['case']);
		$this->assertMatchesRegularExpression(pattern: '/^\d{4}-\d{2}-\d{2}T/', string: $slots['2']['since']);
		$this->assertSame(expected: ['holder', 'since', 'case'], actual: array_keys($slots['2']));
	}//end testClaimTakesTheFirstFreeSlotForTheHolder()

	/**
	 * A full table refuses the claim and keeps every holder, also one beyond the capacity.
	 *
	 * @return void
	 */
	public function testClaimOnAFullTableClaimsNothing(): void {
		$state = new FlowStateHandle(values: ['desks' => ['1' => true, '2' => 'ann', '3' => 'cas']]);

		$json = (new FlowStateSlots())->claim(step: $this->step(state: $state), json: ['holder' => 'bob']);

		$this->assertFalse(condition: $json['claimed']);
		$this->assertNull(actual: $json['slot']);
		$this->assertSame(
			expected: [
				'1' => ['holder' => null, 'since' => null],
				'2' => ['holder' => 'ann', 'since' => null],
				'3' => ['holder' => 'cas', 'since' => null],
			],
			actual: $state->get(key: 'desks')
		);
	}//end testClaimOnAFullTableClaimsNothing()

	/**
	 * A slot held longer than the lease is free again; one within the lease is not.
	 *
	 * @return void
	 */
	public function testClaimReusesASlotWhoseLeaseRanOut(): void {
		$old   = date(DATE_ATOM, (time() - 600));
		$fresh = date(DATE_ATOM, (time() - 10));
		$state = new FlowStateHandle(
			values: ['desks' => ['1' => ['holder' => 'ann', 'since' => $fresh], '2' => ['holder' => 'cas', 'since' => $old]]]
		);

		$json = (new FlowStateSlots())->claim(
			step: $this->step(state: $state, config: ['leaseSeconds' => 300]),
			json: ['holder' => 'bob']
		);

		$this->assertSame(expected: 2, actual: $json['slot']);
		$this->assertSame(expected: 'ann', actual: $state->get(key: 'desks')['1']['holder']);
		$this->assertSame(expected: 'bob', actual: $state->get(key: 'desks')['2']['holder']);
	}//end testClaimReusesASlotWhoseLeaseRanOut()

	/**
	 * Release frees the slot the item names in the configured slot field.
	 *
	 * @return void
	 */
	public function testReleaseFreesTheNamedSlot(): void {
		$state = new FlowStateHandle(values: ['desks' => ['1' => 'ann', '2' => 'bob']]);

		$json = (new FlowStateSlots())->release(
			step: $this->step(state: $state, config: ['slot' => 'desk']),
			json: ['desk' => 2, 'holder' => 'ann']
		);

		$this->assertTrue(condition: $json['released']);
		$this->assertSame(expected: ['1' => 'ann', '2' => null], actual: $state->get(key: 'desks'));
	}//end testReleaseFreesTheNamedSlot()

	/**
	 * Without a slot on the item, release frees the slot the holder holds.
	 *
	 * @return void
	 */
	public function testReleaseFindsTheHoldersSlot(): void {
		$state = new FlowStateHandle(values: ['desks' => ['1' => ['holder' => 'ann'], '2' => 'bob']]);

		$json = (new FlowStateSlots())->release(
			step: $this->step(state: $state, config: ['holder' => 'who']),
			json: ['who' => 'bob']
		);

		$this->assertTrue(condition: $json['released']);
		$this->assertSame(expected: ['1' => ['holder' => 'ann'], '2' => null], actual: $state->get(key: 'desks'));
	}//end testReleaseFindsTheHoldersSlot()

	/**
	 * Nothing to release: the state is left untouched.
	 *
	 * @return void
	 */
	public function testReleaseWithoutAMatchWritesNothing(): void {
		$state = new FlowStateHandle(values: ['desks' => ['1' => true, '2' => 'ann']]);

		$json = (new FlowStateSlots())->release(step: $this->step(state: $state), json: ['holder' => 'bob', 'slot' => 9]);

		$this->assertFalse(condition: $json['released']);
		$this->assertFalse(condition: $state->isDirty());
		$this->assertSame(expected: ['1' => true, '2' => 'ann'], actual: $state->get(key: 'desks'));
	}//end testReleaseWithoutAMatchWritesNothing()
}//end class
