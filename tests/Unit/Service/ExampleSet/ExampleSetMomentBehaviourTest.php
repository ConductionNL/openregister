<?php

/**
 * Behaviour tests for ExampleSetMoment: how relative day and moment tokens
 * resolve against a fixed today.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;


use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetMoment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Behaviour of relative day and moment tokens ({{date:..}} / {{datetime:..}}).
 */
class ExampleSetMomentBehaviourTest extends TestCase {

	private static function today(): DateTimeImmutable {
		// Tuesday 13 October 2026, fixed and zoned so no test depends on the clock.
		return new DateTimeImmutable('2026-10-13 12:00', new DateTimeZone('Europe/Amsterdam'));
	}//end today()

	public function testWithoutATodayThereIsNoMoment(): void {
		$this->assertNull((new ExampleSetMoment())->dayOrMoment(['kind' => 'date', 'rest' => '0'], null));
		$this->assertNull((new ExampleSetMoment())->dayOrMoment(['kind' => 'date', 'rest' => '0'], '2026-10-13'));
	}

	/**
	 * @return array<string, array{string, string, string}>
	 */
	public static function moments(): array {
		return [
			'today' => ['date', '0', '2026-10-13'],
			'plus days' => ['date', '+3', '2026-10-16'],
			'minus days' => ['date', '-13', '2026-09-30'],
			'next friday' => ['date', '0@fri', '2026-10-16'],
			'same weekday stays' => ['date', '0@tue', '2026-10-13'],
			'monday after a week' => ['date', '7@mon', '2026-10-26'],
			'sunday wraps' => ['date', '1@sun', '2026-10-18'],
			'local time to utc' => ['datetime', '1 09:30', '2026-10-14T07:30:00+00:00'],
			'weekday and time' => ['datetime', '0@thu 23:59', '2026-10-15T21:59:00+00:00'],
			'last full quarter, first day' => ['date', 'q-1+0', '2026-07-01'],
			'last full quarter, a day in it' => ['date', 'q-1+14', '2026-07-15'],
			'the quarter before that' => ['date', 'q-2+90', '2026-06-30'],
			'this quarter' => ['date', 'q+0+3', '2026-10-04'],
			'next quarter crosses the year' => ['date', 'q+1+0', '2027-01-01'],
			'quarter, weekday and time' => ['datetime', 'q-1+0@mon 09:00', '2026-07-06T07:00:00+00:00'],
			'last full month, first day' => ['date', 'm-1+0', '2026-09-01'],
			'last full month, a day in it' => ['date', 'm-1+14', '2026-09-15'],
			'a year back crosses the year' => ['date', 'm-12+27', '2025-10-28'],
			'thirteen months back' => ['date', 'm-13+0', '2025-09-01'],
			'this month' => ['date', 'm+0+4', '2026-10-05'],
			'next month crosses into the next year' => ['date', 'm+3+0', '2027-01-01'],
			'month, weekday and time' => ['datetime', 'm-1+0@mon 09:00', '2026-09-07T07:00:00+00:00'],
		];
	}//end moments()

	#[DataProvider('moments')]
	public function testResolvesRelativeToToday(string $kind, string $rest, string $expected): void {
		$this->assertSame($expected, (new ExampleSetMoment())->dayOrMoment(['kind' => $kind, 'rest' => $rest], self::today()));
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function malformed(): array {
		return [
			'date with a time' => ['date', '1 09:30'],
			'datetime without a time' => ['datetime', '1'],
			'bad hour' => ['datetime', '1 24:00'],
			'unknown weekday' => ['date', '0@xyz'],
			'too many digits' => ['date', '12345'],
			'quarter without a day' => ['date', 'q-1'],
			'quarter day without a sign' => ['date', 'q-114'],
			'month without a day' => ['date', 'm-1'],
			'month day without a sign' => ['date', 'm-114'],
			'month too far' => ['date', 'm-123+0'],
		];
	}//end malformed()

	public function testAQuarterIsCountedFromTheInstallDaysOwn(): void {
		$moment = new ExampleSetMoment();
		$lastDay = new DateTimeImmutable('2026-12-31 23:00', new DateTimeZone('Europe/Amsterdam'));
		$firstDay = new DateTimeImmutable('2026-01-01 00:30', new DateTimeZone('Europe/Amsterdam'));

		$this->assertSame('2026-07-01', $moment->dayOrMoment(['kind' => 'date', 'rest' => 'q-1+0'], $lastDay));
		$this->assertSame('2025-10-01', $moment->dayOrMoment(['kind' => 'date', 'rest' => 'q-1+0'], $firstDay));
		$this->assertSame('2025-07-01', $moment->dayOrMoment(['kind' => 'date', 'rest' => 'q-2+0'], $firstDay));
	}

	#[DataProvider('malformed')]
	public function testAMalformedTokenIsNoMoment(string $kind, string $rest): void {
		$this->assertNull((new ExampleSetMoment())->dayOrMoment(['kind' => $kind, 'rest' => $rest], self::today()));
	}
	/**
	 * @return array<string, array{string, string|null}>
	 */
	public static function months(): array {
		return [
			'last month' => ['m-1', '2026-09'],
			'this month' => ['m+0', '2026-10'],
			'a year back' => ['m-12', '2025-10'],
			'across the year' => ['m-10', '2025-12'],
			'next year' => ['m+3', '2027-01'],
			'no sign' => ['m1', null],
			'no m' => ['-1', null],
			'a day in it' => ['m-1+3', null],
		];
	}//end months()

	#[DataProvider('months')]
	public function testAMonthPlaceholderNamesItsYearAndMonth(string $rest, ?string $expected): void {
		$this->assertSame($expected, (new ExampleSetMoment())->month($rest, self::today()));
	}

	public function testWithoutATodayThereIsNoMonth(): void {
		$this->assertNull((new ExampleSetMoment())->month('m-1', null));
	}

	public function testTheLastDayOfAMonthDoesNotSkipTheNextMonth(): void {
		// 31 January: one month on must be February, not March.
		$jan31 = new DateTimeImmutable('2027-01-31 12:00', new DateTimeZone('Europe/Amsterdam'));
		$this->assertSame('2027-02', (new ExampleSetMoment())->month('m+1', $jan31));
		$this->assertSame('2027-02-01', (new ExampleSetMoment())->dayOrMoment(['kind' => 'date', 'rest' => 'm+1+0'], $jan31));
	}
}//end class
