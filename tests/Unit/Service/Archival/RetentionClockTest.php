<?php

/**
 * Unit test for RetentionClock.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/retention-management/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use DateTime;
use DateTimeImmutable;
use InvalidArgumentException;
use OCA\OpenRegister\Service\Archival\RetentionClock;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Archival\RetentionClock::class)]
class RetentionClockTest extends TestCase {

	/**
	 * The clock under test.
	 *
	 * @var RetentionClock
	 */
	private RetentionClock $clock;

	protected function setUp(): void {
		$this->clock = new RetentionClock();
	}

	public function testExpiresAtAddsTheDurationToTheStart(): void {
		$start = new DateTimeImmutable('2026-03-15T10:00:00+00:00');

		$this->assertSame(expected: '2033-03-15T10:00:00+00:00', actual: $this->clock->expiresAt(start: $start, duration: 'P7Y'));
		$this->assertSame(expected: '2026-04-14T10:00:00+00:00', actual: $this->clock->expiresAt(start: $start, duration: 'P30D'));
	}

	public function testExpiresAtAcceptsAMutableStartWithoutChangingIt(): void {
		$start = new DateTime('2026-03-15T10:00:00+00:00');

		$this->assertSame(expected: '2027-03-15T10:00:00+00:00', actual: $this->clock->expiresAt(start: $start, duration: 'P1Y'));
		$this->assertSame(expected: '2026-03-15T10:00:00+00:00', actual: $start->format(DATE_ATOM));
	}

	public function testAnUnreadableDurationIsRefusedWithItsText(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'cannot parse duration "seven years"');

		$this->clock->expiresAt(start: new DateTimeImmutable('2026-03-15'), duration: 'seven years');
	}

	public function testADeclaredExpiryDateIsReadFromTheNamedField(): void {
		$row = ['bewaartermijn' => '2030-01-31', 'other' => '2040-01-01'];

		$this->assertSame(
			expected: (new DateTimeImmutable('2030-01-31'))->format(DATE_ATOM),
			actual: $this->clock->declaredExpiry(property: ' bewaartermijn ', row: $row)
		);
		$this->assertSame(
			expected: '2030-01-31T12:30:00+02:00',
			actual: $this->clock->declaredExpiry(property: 'at', row: ['at' => '2030-01-31T12:30:00+02:00'])
		);
	}

	#[DataProvider('noDeclaredExpiryProvider')]
	public function testNoDeclaredExpiryWithoutACalendarDate(mixed $property, array $row): void {
		$this->assertNull(actual: $this->clock->declaredExpiry(property: $property, row: $row));
	}

	public static function noDeclaredExpiryProvider(): array {
		return [
			'no property name'       => [null, ['at' => '2030-01-31']],
			'empty property name'    => ['', ['at' => '2030-01-31']],
			'numeric property name'  => [5, [5 => '2030-01-31']],
			'field missing'          => ['at', []],
			'not text'               => ['at', ['at' => 20300131]],
			'relative phrase'        => ['at', ['at' => 'tomorrow']],
			'blank text'             => ['at', ['at' => '   ']],
			'date prefix, bad value' => ['at', ['at' => '2030-13-45 nonsense']],
		];
	}

	#[DataProvider('countStartProvider')]
	public function testCountStartMovesToTheStartOfTheNextPeriod(string $from, mixed $countFrom, string $expected): void {
		$start = $this->clock->countStart(from: new DateTimeImmutable($from), countFrom: $countFrom);

		$this->assertSame(expected: $expected, actual: $start->format('Y-m-d H:i'));
	}

	public static function countStartProvider(): array {
		return [
			'year end'              => ['2026-03-15 10:00', 'yearEnd', '2027-01-01 00:00'],
			'quarter end, Q1'       => ['2026-03-15 10:00', 'quarterEnd', '2026-04-01 00:00'],
			'quarter end, Q2 start' => ['2026-04-01 10:00', 'quarterEnd', '2026-07-01 00:00'],
			'quarter end, Q4'       => ['2026-11-30 10:00', 'quarterEnd', '2027-01-01 00:00'],
			'month end'             => ['2026-03-15 10:00', 'monthEnd', '2026-04-01 00:00'],
			'month end, December'   => ['2026-12-31 23:59', 'monthEnd', '2027-01-01 00:00'],
			'unknown keeps the day' => ['2026-03-15 10:00', 'weekEnd', '2026-03-15 10:00'],
			'null keeps the day'    => ['2026-03-15 10:00', null, '2026-03-15 10:00'],
		];
	}
}//end class
