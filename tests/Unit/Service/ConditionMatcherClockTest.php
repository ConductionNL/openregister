<?php

/**
 * ConditionMatcher clock tests: `$now` reads the injected clock.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\ConditionUserResolvers;
use OCA\OpenRegister\Service\OperatorEvaluator;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * A publication window (`{"publicatieDatum": {"$lte": "$now"}}`) must be testable on both sides
 * of its date, so `$now` comes from a clock a test can set.
 */
#[CoversClass(\OCA\OpenRegister\Service\ConditionMatcher::class)]
#[UsesClass(\OCA\OpenRegister\Service\ConditionUserResolvers::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\RecordMetadataConditions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\UndeclaredPropertyConditions::class)]
#[UsesClass(\OCA\OpenRegister\Service\ConditionUserResolvers::class)]
final class ConditionMatcherClockTest extends TestCase {

	/**
	 * A matcher whose clock reads the given time, or the system time without one.
	 *
	 * @param string|null $time The clock's time.
	 *
	 * @return ConditionMatcher The matcher.
	 */
	private function matcher(?string $time): ConditionMatcher {
		$clock = null;
		if ($time !== null) {
			$clock = $this->createMock(ITimeFactory::class);
			$clock->method('getDateTime')->willReturn(new DateTime($time));
		}

		return new ConditionMatcher(
			new ConditionUserResolvers($this->createMock(IUserSession::class)),
			$this->createMock(ContainerInterface::class),
			$this->createMock(OperatorEvaluator::class),
			$this->createMock(LoggerInterface::class),
			$clock
		);
	}

	/**
	 * `$now` resolves to the clock's time, before and after a date alike.
	 *
	 * @return void
	 */
	public function testNowReadsTheClock(): void {
		$this->assertSame(['$lte' => '2026-12-20 09:30:00'], $this->matcher('2026-12-20 09:30:00')->resolveDynamicValue(['$lte' => '$now']));
		$this->assertSame('2027-01-03 00:00:00', $this->matcher('2027-01-03 00:00:00')->resolveDynamicValue('$now'));
	}

	/**
	 * Without a clock `$now` is the system time.
	 *
	 * @return void
	 */
	public function testNowWithoutAClockIsTheSystemTime(): void {
		$before = date('Y-m-d H:i:s');
		$now    = $this->matcher(null)->resolveDynamicValue('$now');

		$this->assertGreaterThanOrEqual($before, $now);
		$this->assertLessThanOrEqual(date('Y-m-d H:i:s'), $now);
	}
}
