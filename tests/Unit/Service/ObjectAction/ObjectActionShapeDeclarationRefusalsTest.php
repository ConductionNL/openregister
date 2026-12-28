<?php

/**
 * The refusals of one raw declared entry, checked against the lifecycle and the
 * authorization block it is passed with.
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
 * Tests for {@see ObjectActionShape::declarationRefusals()}.
 */
class ObjectActionShapeDeclarationRefusalsTest extends TestCase {

	/**
	 * A sound entry draws no refusal.
	 *
	 * @return void
	 */
	public function testASoundEntryDrawsNone(): void {
		$refusals = ObjectActionShape::declarationRefusals(
			entry: ['key' => 'close', 'definition' => ['transition' => 'close']],
			rules: ['lifecycle' => ['transitions' => ['close' => []]], 'authorization' => null]
		);

		$this->assertSame(expected: [], actual: $refusals);
	}//end testASoundEntryDrawsNone()

	/**
	 * The key names the action in the refusal, and the lifecycle passed in is the one checked.
	 *
	 * @return void
	 */
	public function testTheLifecycleGivenIsChecked(): void {
		$closeOnly = ObjectActionShape::declarationRefusals(
			entry: ['key' => 'reopen', 'definition' => ['transition' => 'reopen']],
			rules: ['lifecycle' => ['transitions' => ['close' => []]], 'authorization' => null]
		);
		$unchecked = ObjectActionShape::declarationRefusals(
			entry: ['key' => 'reopen', 'definition' => ['transition' => 'reopen']],
			rules: ['lifecycle' => [], 'authorization' => null]
		);

		$this->assertSame(expected: ['Action "reopen": the lifecycle declares no transition "reopen".'], actual: $closeOnly);
		$this->assertSame(expected: [], actual: $unchecked);
	}//end testTheLifecycleGivenIsChecked()

	/**
	 * The authorization block passed in decides an elevation; null skips that check.
	 *
	 * @return void
	 */
	public function testTheAuthorizationGivenDecidesAnElevation(): void {
		$entry = ['elevate' => [['register' => 'cases', 'schema' => 'case', 'verbs' => ['update']]]];
		$grant = 'Action "act": "elevate" needs an authorization rule granting "act"; an elevated action open to everyone is a privilege escalation.';

		$unknown = ObjectActionShape::declarationRefusals(
			entry: ['key' => 'act', 'definition' => $entry],
			rules: ['lifecycle' => [], 'authorization' => null]
		);
		$noRule  = ObjectActionShape::declarationRefusals(
			entry: ['key' => 'act', 'definition' => $entry],
			rules: ['lifecycle' => [], 'authorization' => ['other' => ['admin']]]
		);
		$granted = ObjectActionShape::declarationRefusals(
			entry: ['key' => 'act', 'definition' => $entry],
			rules: ['lifecycle' => [], 'authorization' => ['act' => [['group' => 'clerks']]]]
		);

		$this->assertSame(expected: [], actual: $unknown);
		$this->assertSame(expected: [$grant], actual: $noRule);
		$this->assertSame(expected: [], actual: $granted);
	}//end testTheAuthorizationGivenDecidesAnElevation()
}//end class
