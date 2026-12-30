<?php

/**
 * Unit tests for ExampleSetDateRefusal.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetDate;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetDateRefusal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A date field's refusal: none for a date on or after the install day, otherwise why.
 */
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetDateRefusal::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetDate::class)]
class ExampleSetDateRefusalTest extends TestCase {

	private static function installDay(): DateTimeImmutable {
		return new DateTimeImmutable('2027-03-10T09:00:00', new DateTimeZone('Europe/Amsterdam'));
	}

	/**
	 * @return array<string, array{mixed, string}>
	 */
	public static function notADate(): array {
		return [
			'null'         => [null, 'dueDate is not a date'],
			'empty'        => ['', 'dueDate is not a date'],
			'blank'        => ['   ', 'dueDate is not a date'],
			'a number'     => [20270310, 'dueDate is not a date'],
			'an array'     => [['2027-03-10'], 'dueDate is not a date'],
			'unparseable'  => ['soon', 'dueDate "soon" is not a date'],
		];
	}

	#[DataProvider('notADate')]
	public function testAValueThatHoldsNoDateIsRefused(mixed $value, string $refusal): void {
		$this->assertSame($refusal, (new ExampleSetDateRefusal())->of('dueDate', new ExampleSetDate($value, self::installDay())));
	}

	public function testADayBeforeTheInstallDayIsRefused(): void {
		$this->assertSame(
			'dueDate "2027-03-09" lies before the install day',
			(new ExampleSetDateRefusal())->of('dueDate', new ExampleSetDate('2027-03-09', self::installDay()))
		);
	}

	public function testTheInstallDayItselfAndLaterDaysAreAccepted(): void {
		$refusal = new ExampleSetDateRefusal();

		$this->assertSame('', $refusal->of('dueDate', new ExampleSetDate('2027-03-10', self::installDay())));
		$this->assertSame('', $refusal->of('dueDate', new ExampleSetDate('2027-03-10T00:30:00+01:00', self::installDay())));
		$this->assertSame('', $refusal->of('dueDate', new ExampleSetDate('2027-04-01', self::installDay())));
	}

	public function testTheDayIsComparedInTheInstallDaysTimezone(): void {
		// 23:30 UTC on the 9th is 00:30 on the 10th in Amsterdam: the install day itself.
		$this->assertSame('', (new ExampleSetDateRefusal())->of('dueDate', new ExampleSetDate('2027-03-09T23:30:00Z', self::installDay())));
		// 22:30 UTC on the 9th is 23:30 on the 9th in Amsterdam: the day before.
		$this->assertSame(
			'dueDate "2027-03-09T22:30:00Z" lies before the install day',
			(new ExampleSetDateRefusal())->of('dueDate', new ExampleSetDate('2027-03-09T22:30:00Z', self::installDay()))
		);
	}

	public function testWithoutAnInstallDayAnyDateIsAccepted(): void {
		$this->assertSame('', (new ExampleSetDateRefusal())->of('dueDate', new ExampleSetDate('1999-01-01', null)));
		$this->assertSame('', (new ExampleSetDateRefusal())->of('dueDate', new ExampleSetDate('1999-01-01', '2027-03-10')));
	}
	/**
	 * A date built without an install day is a start: only an unreadable value is refused.
	 *
	 * @return void
	 */
	public function testADateWithoutInstallDayIsAStart(): void {
		$date = new ExampleSetDate('1999-01-01');
		$this->assertNull($date->notBefore);
		$this->assertSame('', (new ExampleSetDateRefusal())->of('dueDate', $date));
		$this->assertSame('dueDate "soon" is not a date', (new ExampleSetDateRefusal())->of('dueDate', new ExampleSetDate('soon')));
	}//end testADateWithoutInstallDayIsAStart()
}//end class
