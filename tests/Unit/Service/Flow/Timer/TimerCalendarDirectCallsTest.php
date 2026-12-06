<?php

/**
 * Public timer and working-calendar methods called directly, without the job or service that usually reaches them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Timer
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Timer;

use DateTimeImmutable;
use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Exception\FlowTimerValidationException;
use OCA\OpenRegister\Kernel\Contracts\Notifications\TimerUnits;
use OCA\OpenRegister\Service\Flow\Timer\CalendarDependency;
use OCA\OpenRegister\Service\Flow\Timer\CalendarRecompute;
use OCA\OpenRegister\Service\Flow\Timer\CalendarRecomputeSources;
use OCA\OpenRegister\Service\Flow\Timer\CalendarWeekNumbering;
use OCA\OpenRegister\Service\Flow\Timer\SlaCalculator;
use OCA\OpenRegister\Service\Flow\Timer\TimerCalendarSwitch;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendar;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarDefinition;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarScope;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * TimerCalendarSwitch::applyTo, CalendarRecompute::alreadyRan, SlaCalculator::validateUnit,
 * WorkingCalendar::withPersonalDays and WorkingCalendarDefinition::getRules / getWeekNumbering.
 *
 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-working-calendar-resolves-per-record-type-unit-and-instance-req-wca-005
 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
 */
class TimerCalendarDirectCallsTest extends TestCase {
	private const OFFICE = [
		'slug'               => 'office',
		'workingWeekdays'    => [1, 2, 3, 4, 5],
		'hoursPerWorkingDay' => 8,
		'rules'              => [['kind' => 'fixed', 'month' => 1, 'day' => 1, 'name' => 'Nieuwjaarsdag']],
	];

	private function recordTypeTimer(?string $slug, array $metadata = []): FlowTimer {
		$timer = new FlowTimer();
		$timer->setCalendarSlug($slug);
		$timer->setMetadata($metadata + [WorkingCalendarScope::METADATA_KEY => ['scope' => WorkingCalendarScope::SCOPE_RECORD_TYPE, 'recordType' => 'zaak']]);
		return $timer;
	}

	public function testApplyToNamesTheNewCalendarAndRecordsTheRecordTypeThatNamedIt(): void {
		$timer = $this->recordTypeTimer('nl-national', ['other' => 'kept']);
		$timer->setMetadata(
			['other' => 'kept', WorkingCalendarScope::METADATA_KEY => ['scope' => WorkingCalendarScope::SCOPE_RECORD_TYPE, 'recordType' => 'zaak', 'person' => 'anna']]
		);

		$switch = TimerCalendarSwitch::forTimer($timer, 'gemeente', 'vergunning');
		$this->assertNotNull($switch);
		$switch->applyTo($timer);

		$this->assertSame('gemeente', $timer->getCalendarSlug());
		$this->assertSame(
			['other' => 'kept', WorkingCalendarScope::METADATA_KEY => ['person' => 'anna', 'scope' => WorkingCalendarScope::SCOPE_RECORD_TYPE, 'recordType' => 'vergunning']],
			$timer->getMetadata()
		);
	}

	public function testApplyToWithoutACalendarDropsTheRecordTypeScopeAndAnEmptyBlock(): void {
		$timer = $this->recordTypeTimer('nl-national', ['other' => 'kept']);

		$switch = TimerCalendarSwitch::forTimer($timer, '  ', 'vergunning');
		$this->assertNotNull($switch);
		$this->assertNull($switch->calendarSlug);
		$switch->applyTo($timer);

		$this->assertNull($timer->getCalendarSlug());
		$this->assertSame(['other' => 'kept'], $timer->getMetadata());
	}

	public function testApplyToWithoutACalendarKeepsTheRestOfTheBlock(): void {
		$timer = $this->recordTypeTimer('nl-national');
		$timer->setMetadata([WorkingCalendarScope::METADATA_KEY => ['scope' => WorkingCalendarScope::SCOPE_RECORD_TYPE, 'recordType' => 'zaak', 'person' => 'anna']]);

		TimerCalendarSwitch::forTimer($timer, null, 'vergunning')?->applyTo($timer);

		$this->assertSame([WorkingCalendarScope::METADATA_KEY => ['person' => 'anna']], $timer->getMetadata());
	}

	public function testApplyToReplacesABlockThatIsNoList(): void {
		$target = new FlowTimer();
		$target->setMetadata([WorkingCalendarScope::METADATA_KEY => 'broken']);
		$switch = TimerCalendarSwitch::forTimer($this->recordTypeTimer(null), 'gemeente', 'vergunning');
		$this->assertNotNull($switch);

		$switch->applyTo($target);

		$this->assertSame('gemeente', $target->getCalendarSlug());
		$this->assertSame(
			[WorkingCalendarScope::METADATA_KEY => ['scope' => WorkingCalendarScope::SCOPE_RECORD_TYPE, 'recordType' => 'vergunning']],
			$target->getMetadata()
		);
	}

	public function testApplyToATimerWithoutMetadata(): void {
		$target = new FlowTimer();
		$switch = TimerCalendarSwitch::forTimer($this->recordTypeTimer(null), 'gemeente', 'vergunning');
		$this->assertNotNull($switch);

		$switch->applyTo($target);

		$this->assertSame(
			[WorkingCalendarScope::METADATA_KEY => ['scope' => WorkingCalendarScope::SCOPE_RECORD_TYPE, 'recordType' => 'vergunning']],
			$target->getMetadata()
		);
	}

	public function testAlreadyRanComparesTheStoredVersionUnderTheSlugsKey(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default): string => match ([$app, $key]) {
				['openregister', CalendarRecompute::DONE_KEY_PREFIX.'office'] => '3',
				default => $default,
			}
		);
		$calendars = $this->createMock(WorkingCalendarService::class);
		$recompute = new CalendarRecompute(
			new CalendarRecomputeSources(new CalendarDependency($calendars), $calendars, new SlaCalculator()),
			$appConfig,
			new NullLogger()
		);

		$this->assertTrue($recompute->alreadyRan('office', '3'));
		$this->assertFalse($recompute->alreadyRan('office', '4'));
		$this->assertFalse($recompute->alreadyRan('nl-national', '3'));
		$this->assertFalse($recompute->alreadyRan('never', 'x'));
	}

	public function testValidateUnitAnswersEveryKnownUnit(): void {
		$calculator = new SlaCalculator();
		foreach (TimerUnits::UNITS as $unit) {
			$this->assertSame($unit, $calculator->validateUnit($unit));
		}
	}

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public static function unknownUnits(): array {
		return [
			'unknown name' => ['weeks'],
			'wrong case'   => [strtoupper(TimerUnits::UNIT_HOURS)],
			'empty'        => [''],
			'not a string' => [8],
			'null'         => [null],
		];
	}

	#[DataProvider('unknownUnits')]
	public function testValidateUnitRefusesAnythingElse(mixed $unit): void {
		$this->expectException(FlowTimerValidationException::class);
		$this->expectExceptionMessage('is refused: use one of '.implode(', ', TimerUnits::UNITS));

		(new SlaCalculator())->validateUnit($unit);
	}

	public function testWithPersonalDaysLaysAPersonsWeekAndAbsencesOverTheCalendar(): void {
		$calendar = WorkingCalendar::fromArray(self::OFFICE);

		$personal = $calendar->withPersonalDays([1, 2, 3], 6.0, [['date' => '2027-03-03', 'name' => 'Verlof']]);

		$this->assertSame([1, 2, 3], $personal->getWorkingWeekdays());
		$this->assertSame(6.0, $personal->getHoursPerWorkingDay());
		$this->assertFalse($personal->isWorkingDay(new DateTimeImmutable('2027-03-03 10:00:00')));
		$this->assertFalse($personal->isWorkingDay(new DateTimeImmutable('2027-03-04 10:00:00')));
		$this->assertTrue($personal->isWorkingDay(new DateTimeImmutable('2027-03-02 10:00:00')));
		$this->assertFalse($personal->isWorkingDay(new DateTimeImmutable('2027-01-01 10:00:00')));
		$this->assertSame('office', $personal->getSlug());

		$this->assertSame([1, 2, 3, 4, 5], $calendar->getWorkingWeekdays());
		$this->assertSame(8.0, $calendar->getHoursPerWorkingDay());
		$this->assertTrue($calendar->isWorkingDay(new DateTimeImmutable('2027-03-03 10:00:00')));
	}

	public function testWithPersonalDaysWithoutOverridesKeepsTheCalendarsWeekAndHours(): void {
		$personal = WorkingCalendar::fromArray(self::OFFICE)->withPersonalDays(null, null, []);

		$this->assertSame([1, 2, 3, 4, 5], $personal->getWorkingWeekdays());
		$this->assertSame(8.0, $personal->getHoursPerWorkingDay());
		$this->assertTrue($personal->isWorkingDay(new DateTimeImmutable('2027-03-03 10:00:00')));
	}

	public function testWithPersonalDaysValidatesTheReplacedWeek(): void {
		$this->expectException(FlowTimerValidationException::class);

		WorkingCalendar::fromArray(self::OFFICE)->withPersonalDays([9], null, []);
	}

	public function testAnAbsenceOnACalendarHolidayKeepsTheHolidaysName(): void {
		$definition = new WorkingCalendarDefinition(self::OFFICE + ['exceptions' => [['date' => '2027-04-27', 'name' => 'Koningsdag']]]);

		$personal = $definition->withPersonalDays(null, null, [
			['date' => '2027-04-27', 'name' => 'Verlof'],
			['date' => '2027-02-01', 'name' => 'Ziek'],
		]);

		$this->assertSame(['2027-02-01' => 'Ziek', '2027-04-27' => 'Koningsdag'], $personal->getExceptions());
	}

	public function testGetRulesAnswersTheNormalisedRules(): void {
		$definition = new WorkingCalendarDefinition(
			['rules' => [['kind' => 'fixed', 'month' => 12, 'day' => 25], ['kind' => 'easter', 'offset' => 1, 'name' => 'Tweede paasdag']]] + self::OFFICE
		);

		$rules = $definition->getRules();

		$this->assertSame(['kind' => 'fixed', 'month' => 12, 'day' => 25, 'name' => 'fixed'], $rules[0]);
		$this->assertSame('easter', $rules[1]['kind']);
		$this->assertSame('Tweede paasdag', $rules[1]['name']);
		$this->assertSame(array_keys($rules), [0, 1]);
	}

	public function testGetWeekNumberingIsIsoUnlessDeclared(): void {
		$this->assertSame(CalendarWeekNumbering::ISO, (new WorkingCalendarDefinition(self::OFFICE))->getWeekNumbering()->firstWeek);
		$this->assertSame(
			CalendarWeekNumbering::FIRST_FULL_WEEK,
			(new WorkingCalendarDefinition(self::OFFICE + ['firstWeekOfYear' => CalendarWeekNumbering::FIRST_FULL_WEEK]))->getWeekNumbering()->firstWeek
		);
	}
}
