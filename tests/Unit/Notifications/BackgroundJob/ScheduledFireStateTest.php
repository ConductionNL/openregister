<?php

/**
 * Unit tests for ScheduledFireState: when a scheduled rule is due, and how its fire time is kept.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\BackgroundJob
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

namespace OCA\OpenRegister\Tests\Unit\Notifications\BackgroundJob;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Notifications\Db\NotificationDedupeStateMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Notifications\BackgroundJob\ScheduledFire;
use OCA\OpenRegister\Notifications\BackgroundJob\ScheduledFireState;
use OCA\OpenRegister\Notifications\BackgroundJob\ScheduledNotificationDelivery;
use OCA\OpenRegister\Notifications\Service\Notification\AnnotationNotificationDispatcher;
use OCP\IAppConfig;
use OCP\ICache;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Notifications\BackgroundJob\ScheduledFireState::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\BackgroundJob\ScheduledFire::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\BackgroundJob\ScheduledNotificationDelivery::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\FilterValueComparison::class)]
final class ScheduledFireStateTest extends TestCase {

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	protected function setUp(): void {
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	private function delivery(): ScheduledNotificationDelivery {
		return new ScheduledNotificationDelivery(
			$this->createMock(AnnotationNotificationDispatcher::class),
			$this->createMock(NotificationDedupeStateMapper::class),
			$this->createMock(IAppConfig::class),
			$this->logger
		);
	}

	/**
	 * A rule with a one hour interval on schema 7, scanned at 2026-06-01 12:00:00 UTC.
	 *
	 * @return ScheduledFire The rule.
	 */
	private function fire(): ScheduledFire {
		$schema = new Schema();
		$schema->setId(7);

		return new ScheduledFire(
			$schema,
			'overdue',
			['intervalSec' => 3600],
			new DateTimeImmutable('2026-06-01 12:00:00', new DateTimeZone('UTC'))
		);
	}

	private function now(): int {
		return (new DateTimeImmutable('2026-06-01 12:00:00', new DateTimeZone('UTC')))->getTimestamp();
	}

	public function testWithoutACacheNoRuleIsDueAndNothingIsMarked(): void {
		$this->logger->expects($this->never())->method('debug');
		$state = new ScheduledFireState(null, $this->delivery());

		$this->assertFalse($state->isDue($this->fire()));
		$state->markFired($this->fire());
	}

	public function testARuleThatNeverFiredIsDue(): void {
		$cache = $this->createMock(ICache::class);
		$cache->expects($this->once())->method('get')->with('sched:7:overdue')->willReturn(null);

		$this->assertTrue((new ScheduledFireState($cache, $this->delivery()))->isDue($this->fire()));
	}

	public function testARuleIsDueExactlyWhenItsIntervalHasElapsed(): void {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnOnConsecutiveCalls(
			$this->now() - 3599,
			$this->now() - 3600,
			(string) ($this->now() - 7200)
		);
		$state = new ScheduledFireState($cache, $this->delivery());

		$this->assertFalse($state->isDue($this->fire()), 'one second short of the interval');
		$this->assertTrue($state->isDue($this->fire()), 'exactly the interval');
		$this->assertTrue($state->isDue($this->fire()), 'a stored string timestamp is read too');
	}

	public function testMarkingStoresTheScanTimeForThirtyDays(): void {
		$cache = $this->createMock(ICache::class);
		$cache->expects($this->once())->method('set')->with('sched:7:overdue', $this->now(), 2592000);

		(new ScheduledFireState($cache, $this->delivery()))->markFired($this->fire());
	}

	public function testAFailedCacheWriteIsLoggedAndNotThrown(): void {
		$cache = $this->createMock(ICache::class);
		$cache->method('set')->willThrowException(new RuntimeException('cache down'));
		$this->logger->expects($this->once())->method('debug')->with(
			'[ScheduledNotificationJob] Could not mark the fire in the state cache',
			['exception' => 'cache down']
		);

		(new ScheduledFireState($cache, $this->delivery()))->markFired($this->fire());
	}
}//end class
