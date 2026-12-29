<?php

/**
 * The refusals of a set of declared actions, keyed by action, and the schema rules they are checked against.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectAction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectAction;

use OCA\OpenRegister\Service\ObjectAction\ObjectActionShape;
use PHPUnit\Framework\TestCase;

/**
 * Tests for {@see ObjectActionShape::rulesFor()} and {@see ObjectActionShape::refusalsIn()}.
 */
class ObjectActionShapeRefusalsInTest extends TestCase {

	/**
	 * Every declared action gets an entry, in declaration order; a sound one an empty list.
	 *
	 * @return void
	 */
	public function testRefusalsAreKeyedByActionInDeclarationOrder(): void {
		$rules    = ObjectActionShape::rulesFor(lifecycle: ['transitions' => ['close' => []]], authorization: null);
		$refusals = ObjectActionShape::refusalsIn(
			declarations: [
				'reopen' => ['transition' => 'reopen'],
				'close'  => ['transition' => 'close'],
				'log'    => ['steps' => []],
			],
			rules: $rules
		);

		$this->assertSame(['reopen', 'close', 'log'], array_keys($refusals));
		$this->assertSame(['Action "reopen": the lifecycle declares no transition "reopen".'], $refusals['reopen']);
		$this->assertSame([], $refusals['close']);
		$this->assertSame(['Action "log": "steps" must be a non-empty list of flow steps.'], $refusals['log']);
	}//end testRefusalsAreKeyedByActionInDeclarationOrder()

	/**
	 * The rules carry the lifecycle they were given: an empty lifecycle skips the transition check.
	 *
	 * @return void
	 */
	public function testAnEmptyLifecycleSkipsTheTransitionCheck(): void {
		$refusals = ObjectActionShape::refusalsIn(
			declarations: ['reopen' => ['transition' => 'reopen']],
			rules: ObjectActionShape::rulesFor(lifecycle: [], authorization: null)
		);

		$this->assertSame(['reopen' => []], $refusals);
	}//end testAnEmptyLifecycleSkipsTheTransitionCheck()

	/**
	 * No declarations, no entries.
	 *
	 * @return void
	 */
	public function testNoDeclarationsGiveNoRefusals(): void {
		$this->assertSame([], ObjectActionShape::refusalsIn(declarations: [], rules: ObjectActionShape::rulesFor(lifecycle: [], authorization: [])));
	}//end testNoDeclarationsGiveNoRefusals()
}//end class
