<?php

/**
 * CircuitBreaker: a probe claim the store cannot make, and a counter stored as digits.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Resilience;

use OCA\OpenRegister\Service\Resilience\BreakerThresholds;
use OCA\OpenRegister\Service\Resilience\CircuitBreaker;
use OCA\OpenRegister\Service\Resilience\BreakerStore;
use OCA\OpenRegister\Service\Resilience\BreakerReporting;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IMemcache;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Resilience\CircuitBreaker::class)]
#[UsesClass(\OCA\OpenRegister\Service\Resilience\BreakerThresholds::class)]
#[UsesClass(\OCA\OpenRegister\Service\Resilience\BreakerTrip::class)]
#[UsesClass(\OCA\OpenRegister\Service\Resilience\BreakerBackoff::class)]
#[UsesClass(\OCA\OpenRegister\Service\Resilience\BreakerWindow::class)]
#[UsesClass(\OCA\OpenRegister\Service\Resilience\BreakerReporting::class)]
#[UsesClass(\OCA\OpenRegister\Service\Resilience\BreakerStore::class)]
final class CircuitBreakerStoreEdgeTest extends TestCase {

	/**
	 * A breaker over the given store and logger.
	 *
	 * @param IMemcache       $cache  The store
	 * @param LoggerInterface $logger The logger
	 *
	 * @return CircuitBreaker
	 */
	private function breaker(IMemcache $cache, LoggerInterface $logger): CircuitBreaker {
		return new CircuitBreaker(
			store: new BreakerStore(cache: $cache, shared: true),
			thresholds: new BreakerThresholds(),
			clock: $this->createMock(ITimeFactory::class),
			reporting: new BreakerReporting(logger: $logger)
		);
	}//end breaker()

	/**
	 * When the store cannot take the probe claim, the call is let through and the failure logged.
	 *
	 * @return void
	 */
	public function testAFailedProbeClaimLetsTheCallThrough(): void {
		$cache = $this->createMock(IMemcache::class);
		$cache->expects($this->once())->method('add')->willThrowException(new RuntimeException('redis gone'));

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('[CircuitBreaker] llm: probe claim failed, letting the call through: redis gone');

		$claimed = (new \ReflectionMethod(CircuitBreaker::class, 'claimProbe'))
			->invoke($this->breaker($cache, $logger), 'llm');

		$this->assertTrue($claimed);
	}//end testAFailedProbeClaimLetsTheCallThrough()

	/**
	 * A counter the store hands back as a digit string reads as that integer.
	 *
	 * @return void
	 */
	public function testADigitStringReadsAsAnInteger(): void {
		$cache = $this->createMock(IMemcache::class);
		$cache->method('get')->willReturn('12');

		$value = (new \ReflectionMethod(CircuitBreaker::class, 'read'))
			->invoke($this->breaker($cache, $this->createMock(LoggerInterface::class)), 'llm', 'failures');

		$this->assertSame(12, $value);
	}//end testADigitStringReadsAsAnInteger()
}//end class
