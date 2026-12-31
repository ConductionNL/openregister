<?php

/**
 * Unit tests for LifecycleGraphCheck
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Service\Lifecycle\LifecycleGraphCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins what one lifecycle graph validation keeps: the declared state names,
 * the guard catalogue, the states transitions touch, and the errors in order.
 */
#[CoversClass(LifecycleGraphCheck::class)]
final class LifecycleGraphCheckTest extends TestCase {

	/**
	 * Plain names and `{name}` objects both count; empty, nameless and non-string entries do not.
	 *
	 * @return void
	 */
	public function testStateNamesCollectStringsAndNamedObjects(): void {
		$check = new LifecycleGraphCheck(
			states: ['draft', ['name' => 'published'], '', ['label' => 'no name'], ['name' => ''], 42, null, ['name' => 7]],
			knownGuards: null
		);

		$this->assertSame(['draft' => true, 'published' => true], $check->stateNames);
	}//end testStateNamesCollectStringsAndNamedObjects()

	/**
	 * A state declared twice is one name.
	 *
	 * @return void
	 */
	public function testDuplicateStatesCollapse(): void {
		$check = new LifecycleGraphCheck(states: ['draft', ['name' => 'draft']], knownGuards: []);

		$this->assertSame(['draft' => true], $check->stateNames);
	}//end testDuplicateStatesCollapse()

	/**
	 * The guard catalogue is kept as given, including null for a shape-only check.
	 *
	 * @return void
	 */
	public function testKnownGuardsAreKeptAsGiven(): void {
		$this->assertSame(['isOwner', 'hasFile'], (new LifecycleGraphCheck(states: [], knownGuards: ['isOwner', 'hasFile']))->knownGuards);
		$this->assertNull((new LifecycleGraphCheck(states: [], knownGuards: null))->knownGuards);
	}//end testKnownGuardsAreKeptAsGiven()

	/**
	 * A state is touched only once a transition was recorded on it.
	 *
	 * @return void
	 */
	public function testOnlyTouchedStatesAreTouched(): void {
		$check = new LifecycleGraphCheck(states: ['draft', 'published', 'archived'], knownGuards: null);

		$check->touch(state: 'draft');
		$check->touch(state: 'published');
		$check->touch(state: 'draft');

		$this->assertTrue($check->isTouched(state: 'draft'));
		$this->assertTrue($check->isTouched(state: 'published'));
		$this->assertFalse($check->isTouched(state: 'archived'));
		$this->assertFalse($check->isTouched(state: 'unknown'));
	}//end testOnlyTouchedStatesAreTouched()

	/**
	 * A fresh check has no errors; recorded errors come back in the order they were added.
	 *
	 * @return void
	 */
	public function testErrorsAreKeptInOrder(): void {
		$check = new LifecycleGraphCheck(states: ['draft'], knownGuards: null);
		$this->assertSame([], $check->errors());

		$check->addError(code: 'unknown_state', message: 'Transition "publish" ends in unknown state "live".');
		$check->addError(code: 'unreachable_state', message: 'State "draft" is not reachable.');
		$check->addError(code: 'unknown_state', message: 'Transition "publish" ends in unknown state "live".');

		$this->assertSame(
			[
				['code' => 'unknown_state', 'message' => 'Transition "publish" ends in unknown state "live".'],
				['code' => 'unreachable_state', 'message' => 'State "draft" is not reachable.'],
				['code' => 'unknown_state', 'message' => 'Transition "publish" ends in unknown state "live".'],
			],
			$check->errors()
		);
	}//end testErrorsAreKeptInOrder()
}//end class
