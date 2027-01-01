<?php

/**
 * Unit tests for the RungTimeline value object.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Timer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Timer;

use DateTimeImmutable;
use OCA\OpenRegister\Service\Flow\Timer\RungTimeline;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendar;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The rungs, fire moment, fired keys and calendar of one escalation ladder. Every constructor argument is carried unchanged.
 */
#[CoversClass(RungTimeline::class)]
final class RungTimelineValueTest extends TestCase {

	/**
	 * Each argument comes back on its own public property, by identity.
	 *
	 * @return void
	 */
	public function testCarriesEveryArgumentUnchanged(): void {
		$rungs = [['key' => 'r1']];
		$fireAt = new DateTimeImmutable('2026-09-01T09:00:00+00:00');
		$firedKeys = ['r0'];
		$calendar = (new ReflectionClass(WorkingCalendar::class))->newInstanceWithoutConstructor();

		$value = new RungTimeline(rungs: $rungs, fireAt: $fireAt, firedKeys: $firedKeys, calendar: $calendar);

		$this->assertSame($rungs, $value->rungs);
		$this->assertSame($fireAt, $value->fireAt);
		$this->assertSame($firedKeys, $value->firedKeys);
		$this->assertSame($calendar, $value->calendar);

	}//end testCarriesEveryArgumentUnchanged()
}//end class
