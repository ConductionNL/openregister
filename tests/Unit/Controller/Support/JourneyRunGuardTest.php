<?php

/**
 * Unit tests for JourneyRunGuard.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\JourneyRunGuard;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The guard counts an attempt and never lets a throttler failure escape.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\JourneyRunGuard::class)]
class JourneyRunGuardTest extends TestCase {

	/**
	 * An attempt reaches the throttler with the action and address, and nothing is logged.
	 *
	 * @return void
	 */
	public function testAnAttemptReachesTheThrottler(): void {
		$throttler = $this->createMock(IThrottler::class);
		$throttler->expects($this->once())
			->method('registerAttempt')
			->with('openregister_journey_run', '203.0.113.7');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$guard = new JourneyRunGuard(throttler: $throttler, logger: $logger);
		$guard->registerAttempt(action: 'openregister_journey_run', remoteAddress: '203.0.113.7');
	}//end testAnAttemptReachesTheThrottler()

	/**
	 * A failing throttler is logged with its message and not raised.
	 *
	 * @return void
	 */
	public function testAFailingThrottlerIsLoggedNotRaised(): void {
		$throttler = $this->createMock(IThrottler::class);
		$throttler->method('registerAttempt')->willThrowException(new RuntimeException('cache down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('warning')
			->with(
				'[JourneyRunController] registerAttempt failed',
				['exception' => 'cache down']
			);

		$guard = new JourneyRunGuard(throttler: $throttler, logger: $logger);
		$guard->registerAttempt(action: 'openregister_journey_run', remoteAddress: '203.0.113.7');
	}//end testAFailingThrottlerIsLoggedNotRaised()
}//end class
