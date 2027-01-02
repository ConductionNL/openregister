<?php

/**
 * TermQuery: the question a term diagnostic answers, and the start it measures from.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Timer
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Timer;
use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Service\Flow\Timer\ResolvedWorkingCalendar;
use OCA\OpenRegister\Service\Flow\Timer\TermQuery;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarScope;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendar;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\Timer\TermQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\WorkingCalendar::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\ResolvedWorkingCalendar::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarDefinition::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarHolidays::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\ServiceHours::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\ServiceHoursDeclaration::class)]
class TermQueryTest extends TestCase {

	/**
	 * The start is an immutable copy of the anchor, the same instant and zone, unaffected by later changes to it.
	 *
	 * @return void
	 */
	public function testTheStartIsAnImmutableCopyOfTheAnchor(): void {
		$calendar = WorkingCalendar::fromArray(['slug' => 'standard', 'hoursPerWorkingDay' => 8, 'workingWeekdays' => [1, 2, 3, 4, 5]]);
		$anchor   = new DateTime('2026-11-12 09:15:00', new DateTimeZone('Europe/Amsterdam'));
		$query    = new TermQuery(calendar: $calendar, anchor: $anchor, sla: ['days' => 5]);

		$start = $query->start();
		$anchor->modify('+1 day');

		$this->assertInstanceOf(DateTimeImmutable::class, $start);
		$this->assertSame('2026-11-12 09:15:00 Europe/Amsterdam', $start->format('Y-m-d H:i:s e'));
		$this->assertSame(['days' => 5], $query->sla);
		$this->assertSame([], $query->ladder);
		$this->assertSame($calendar, $query->calendar);
		$this->assertNull($query->resolution);

	}//end testTheStartIsAnImmutableCopyOfTheAnchor()

	/**
	 * A resolved calendar given to the constructor is kept as the resolution, and its calendar is the one measured against.
	 *
	 * @return void
	 */
	public function testAResolvedCalendarGivesBothTheCalendarAndItsResolution(): void {
		$calendar = WorkingCalendar::fromArray(['slug' => 'standard', 'hoursPerWorkingDay' => 8, 'workingWeekdays' => [1, 2, 3, 4, 5]]);
		$resolved = new ResolvedWorkingCalendar(calendar: $calendar, scope: WorkingCalendarScope::SCOPE_INSTANCE, person: 'alice');
		$anchor   = new DateTimeImmutable('2026-11-12 09:15:00', new DateTimeZone('Europe/Amsterdam'));

		$direct  = new TermQuery(calendar: $resolved, anchor: $anchor, sla: ['days' => 5], ladder: [['value' => 2, 'unit' => 'days']]);
		$factory = TermQuery::resolved(resolution: $resolved, anchor: $anchor, sla: ['days' => 5]);

		$this->assertSame($calendar, $direct->calendar);
		$this->assertSame($resolved, $direct->resolution);
		$this->assertSame([['value' => 2, 'unit' => 'days']], $direct->ladder);
		$this->assertSame($calendar, $factory->calendar);
		$this->assertSame($resolved, $factory->resolution);
		$this->assertSame([], $factory->ladder);

	}//end testAResolvedCalendarGivesBothTheCalendarAndItsResolution()
}//end class
