<?php

/**
 * LeanMinimalStackTest: the minimal boot refuses a request in the order ADR-015 checks it.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Middleware\Support
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware\Support;

use OCA\OpenRegister\Middleware\Support\LeanGate;
use OCA\OpenRegister\Middleware\Support\LeanMinimalStack;
use OCA\OpenRegister\Middleware\Support\LeanRoute;

/**
 * @covers \OCA\OpenRegister\Middleware\Support\LeanMinimalStack
 */
class LeanMinimalStackTest extends LeanStackTestCase {

	/**
	 * Without a recorded listener plan the full stack answers, whatever the flags say.
	 *
	 * @return void
	 */
	public function testNoRecordedPlanComesFirst(): void {
		$this->flags(flags: [LeanGate::FLAG_ENABLED, LeanGate::FLAG_DEFAULT, LeanGate::FLAG_CREATE]);
		$this->appManager->expects($this->never())->method('loadApp');

		$stack = new LeanMinimalStack(route: new LeanRoute(action: 'index', urlParams: []), container: $this->container());

		self::assertSame('listener plan not recorded', $stack->reason(defaultPath: false));
	}//end testNoRecordedPlanComesFirst()

	/**
	 * A flag reads on only as the string '1'.
	 *
	 * @return void
	 */
	public function testFlagIsOnOnlyWhenOne(): void {
		$this->flags(flags: [LeanGate::FLAG_CREATE]);
		$stack = new LeanMinimalStack(route: new LeanRoute(action: 'index', urlParams: []), container: $this->container());

		self::assertTrue($stack->flag(name: LeanGate::FLAG_CREATE));
		self::assertFalse($stack->flag(name: LeanGate::FLAG_ENABLED));
	}//end testFlagIsOnOnlyWhenOne()
}//end class
