<?php

/**
 * Direct tests of the open-timer pager of RecomputeTimersForCalendarJob.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/flow-business-timers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\OpenTimerPages;
use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Db\FlowTimerMapperInterface;
use PHPUnit\Framework\TestCase;

/**
 * The pager yields the timers of a state and hands back a read failure.
 */
class OpenTimerPagesTest extends TestCase {

	/**
	 * One short page is yielded whole and the walk returns null.
	 *
	 * @return void
	 */
	public function testShortPageIsYieldedAndWalkReturnsNull(): void {
		$timer = new FlowTimer();
		$timer->setId(7);
		$mapper = $this->createMock(FlowTimerMapperInterface::class);
		$mapper->expects($this->once())->method('findByStatePaged')->willReturn([$timer]);

		$walk  = (new OpenTimerPages(timers: $mapper))->inState(state: FlowTimer::STATE_ARMED);
		$timers = iterator_to_array($walk, false);

		$this->assertSame([$timer], $timers);
		$this->assertNull($walk->getReturn());
	}//end testShortPageIsYieldedAndWalkReturnsNull()

	/**
	 * A page that cannot be read ends the walk and is returned as the failure.
	 *
	 * @return void
	 */
	public function testUnreadablePageIsReturnedAsFailure(): void {
		$failure = new \RuntimeException('db down');
		$mapper  = $this->createMock(FlowTimerMapperInterface::class);
		$mapper->method('findByStatePaged')->willThrowException($failure);

		$walk = (new OpenTimerPages(timers: $mapper))->inState(state: FlowTimer::STATE_ARMED);

		$this->assertSame([], iterator_to_array($walk, false));
		$this->assertSame($failure, $walk->getReturn());
	}//end testUnreadablePageIsReturnedAsFailure()
}//end class
