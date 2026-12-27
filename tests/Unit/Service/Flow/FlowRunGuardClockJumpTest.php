<?php

/**
 * The run guard measures runtime on a monotonic clock, so a wall-clock jump
 * does not expire a run.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow {

	/**
	 * Wall clock for the guard's namespace, shifted by the jump a test sets.
	 *
	 * Defined before any guard code runs, so an unqualified `microtime()` in
	 * this namespace resolves here; with no jump set it is the real clock.
	 *
	 * @param boolean $asFloat Return a float, like the real microtime().
	 *
	 * @return float|string The shifted wall-clock time.
	 */
	function microtime(bool $asFloat = false): float|string {
		$now = (\microtime(true) + ($GLOBALS['openregisterTestWallClockJump'] ?? 0.0));
		if ($asFloat === true) {
			return $now;
		}

		return sprintf('%.8F %d', ($now - floor($now)), (int)floor($now));
	}//end microtime()
}

namespace OCA\OpenRegister\Tests\Unit\Service\Flow {

	use OCA\OpenRegister\Db\FlowRunMapper;
	use OCA\OpenRegister\Service\Flow\FlowRunGuard;
	use OCA\OpenRegister\Service\Flow\FlowRunGuardClock;
	use PHPUnit\Framework\TestCase;
	use Psr\Log\LoggerInterface;

	/**
	 * A system clock that jumps mid-run (an NTP or WSL resync) must not count.
	 *
	 * Found on a Tempo settle batch: "exceeded its maximum runtime of 3600
	 * seconds (8,307.5 elapsed)" after the clock jumped about 2 h 17 min.
	 */
	class FlowRunGuardClockJumpTest extends TestCase {

		/**
		 * Undo the simulated jump.
		 *
		 * @return void
		 */
		protected function tearDown(): void {
			unset($GLOBALS['openregisterTestWallClockJump']);
			parent::tearDown();
		}//end tearDown()

		/**
		 * A forward jump of 2 h 17 min leaves a fresh run within its hour.
		 *
		 * @return void
		 */
		public function testAWallClockJumpDoesNotExpireARun(): void {
			$guard = $this->guard(budget: 3600);

			$GLOBALS['openregisterTestWallClockJump'] = 8220.0;

			self::assertFalse($guard->expired());
			self::assertLessThan(60.0, $guard->elapsed());
		}//end testAWallClockJumpDoesNotExpireARun()

		/**
		 * A backward jump does not make the elapsed time negative.
		 *
		 * @return void
		 */
		public function testABackwardJumpKeepsElapsedTimeAtOrAboveZero(): void {
			$guard = $this->guard(budget: 3600);

			$GLOBALS['openregisterTestWallClockJump'] = -8220.0;

			self::assertGreaterThanOrEqual(0.0, $guard->elapsed());
		}//end testABackwardJumpKeepsElapsedTimeAtOrAboveZero()

		/**
		 * The monotonic reading never goes backwards.
		 *
		 * @return void
		 */
		public function testTheClockOnlyMovesForward(): void {
			$first = FlowRunGuardClock::now();

			self::assertGreaterThanOrEqual($first, FlowRunGuardClock::now());
		}//end testTheClockOnlyMovesForward()

		/**
		 * A guard whose walk starts now.
		 *
		 * @param integer $budget Seconds the run may take.
		 *
		 * @return FlowRunGuard The guard.
		 */
		private function guard(int $budget): FlowRunGuard {
			return new FlowRunGuard(
				mapper: $this->createMock(FlowRunMapper::class),
				logger: $this->createMock(LoggerInterface::class),
				clock: new FlowRunGuardClock(runUuid: 'run-1', startedAt: FlowRunGuardClock::now(), budget: $budget)
			);
		}//end guard()
	}//end class
}
