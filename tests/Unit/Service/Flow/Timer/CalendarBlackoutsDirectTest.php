<?php

/**
 * CalendarBlackoutsDirectTest
 *
 * Direct tests of {@see \OCA\OpenRegister\Service\Flow\Timer\CalendarBlackouts}:
 * `all()` returns the validated periods with trimmed, de-duplicated kinds,
 * `refusing()` answers the first period covering the day for that kind (both
 * ends inclusive), and every malformed declaration is refused with its index.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Timer;

use DateTimeImmutable;
use OCA\OpenRegister\Exception\FlowTimerValidationException;
use OCA\OpenRegister\Service\Flow\Timer\CalendarBlackouts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Blackout periods of one working calendar.
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\Timer\CalendarBlackouts::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class CalendarBlackoutsDirectTest extends TestCase {

	private const ZOMER = ['name' => ' Zomerreces ', 'from' => '2027-07-10', 'to' => '2027-08-22', 'refuses' => [' hearing ', 'hearing', 'meeting']];

	/**
	 * No declaration means no periods and nothing refused.
	 *
	 * @return void
	 */
	public function testNullDeclaresNothing(): void {
		$blackouts = new CalendarBlackouts(slug: 'gemeente', value: null);

		$this->assertSame([], $blackouts->all());
		$this->assertNull($blackouts->refusing(new DateTimeImmutable('2027-07-15'), 'hearing'));
	}//end testNullDeclaresNothing()

	/**
	 * Periods are returned trimmed, with each kind once.
	 *
	 * @return void
	 */
	public function testAllReturnsTheNormalisedPeriods(): void {
		$blackouts = new CalendarBlackouts(slug: 'gemeente', value: [self::ZOMER]);

		$this->assertSame(
			[['name' => 'Zomerreces', 'from' => '2027-07-10', 'to' => '2027-08-22', 'refuses' => ['hearing', 'meeting']]],
			$blackouts->all()
		);
	}//end testAllReturnsTheNormalisedPeriods()

	/**
	 * Both ends of a period refuse; the day after does not.
	 *
	 * @return void
	 */
	public function testRefusingIncludesBothEnds(): void {
		$blackouts = new CalendarBlackouts(slug: 'gemeente', value: [self::ZOMER]);

		$this->assertSame('Zomerreces', $blackouts->refusing(new DateTimeImmutable('2027-07-10 00:00'), 'hearing')['name'] ?? null);
		$this->assertSame('Zomerreces', $blackouts->refusing(new DateTimeImmutable('2027-08-22 23:59'), ' meeting ')['name'] ?? null);
		$this->assertNull($blackouts->refusing(new DateTimeImmutable('2027-07-09 23:59'), 'hearing'));
		$this->assertNull($blackouts->refusing(new DateTimeImmutable('2027-08-23 00:00'), 'hearing'));
	}//end testRefusingIncludesBothEnds()

	/**
	 * A kind the period does not name is never refused.
	 *
	 * @return void
	 */
	public function testOtherKindIsNotRefused(): void {
		$blackouts = new CalendarBlackouts(slug: 'gemeente', value: [self::ZOMER]);

		$this->assertNull($blackouts->refusing(new DateTimeImmutable('2027-07-15'), 'deadline'));
	}//end testOtherKindIsNotRefused()

	/**
	 * Overlapping periods answer the first declared.
	 *
	 * @return void
	 */
	public function testFirstMatchingPeriodWins(): void {
		$kerst     = ['name' => 'Kerst', 'from' => '2027-12-20', 'to' => '2028-01-02', 'refuses' => ['hearing']];
		$feestdag  = ['name' => 'Tweede kerstdag', 'from' => '2027-12-26', 'to' => '2027-12-26', 'refuses' => ['hearing']];
		$blackouts = new CalendarBlackouts(slug: 'gemeente', value: [$kerst, $feestdag]);

		$this->assertSame('Kerst', $blackouts->refusing(new DateTimeImmutable('2027-12-26'), 'hearing')['name'] ?? null);
	}//end testFirstMatchingPeriodWins()

	/**
	 * Malformed declarations and the message each one gets.
	 *
	 * @return array<string, array{mixed, string}>
	 */
	public static function malformed(): array {
		$ok = ['name' => 'Reces', 'from' => '2027-07-10', 'to' => '2027-07-20', 'refuses' => ['hearing']];
		return [
			'not a list'          => [['a' => $ok], "Working calendar 'gemeente' declares blackouts that are not a list."],
			'a string'            => ['2027-07-10', "Working calendar 'gemeente' declares blackouts that are not a list."],
			'period not an array' => [['x'], "Working calendar 'gemeente': blackout 0 is not an object."],
			'no name'             => [[array_merge($ok, ['name' => '  '])], "Working calendar 'gemeente': blackout 0 has no name."],
			'bad from'            => [[array_merge($ok, ['from' => '2027-02-30'])], "Working calendar 'gemeente': blackout 0 has a 'from' that is not a Y-m-d date."],
			'missing to'          => [[array_diff_key($ok, ['to' => 1])], "Working calendar 'gemeente': blackout 0 has a 'to' that is not a Y-m-d date."],
			'both bad, from first' => [[array_merge($ok, ['from' => 7, 'to' => ' '])], "Working calendar 'gemeente': blackout 0 has a 'from' that is not a Y-m-d date."],
			'ends before start'   => [[array_merge($ok, ['to' => '2027-07-01'])], "Working calendar 'gemeente': blackout 0 ends (2027-07-01) before it starts (2027-07-10)."],
			'refuses nothing'     => [[array_merge($ok, ['refuses' => []])], "Working calendar 'gemeente': blackout 0 names no kind of booking it refuses; a blackout that refuses nothing is not a blackout."],
			'blank kind'          => [[$ok, array_merge($ok, ['refuses' => ['hearing', ' ']])], "Working calendar 'gemeente': blackout 1 refuses a kind that is not a non-empty string."],
			'non-string kind'     => [[array_merge($ok, ['refuses' => [7]])], "Working calendar 'gemeente': blackout 0 refuses a kind that is not a non-empty string."],
		];
	}//end malformed()

	/**
	 * Every malformed declaration is refused with the period's index.
	 *
	 * @param mixed  $value   The declared blackouts.
	 * @param string $message The expected refusal.
	 *
	 * @return void
	 */
	#[DataProvider('malformed')]
	public function testMalformedDeclarationIsRefused(mixed $value, string $message): void {
		$this->expectException(FlowTimerValidationException::class);
		$this->expectExceptionMessage($message);

		new CalendarBlackouts(slug: 'gemeente', value: $value);
	}//end testMalformedDeclarationIsRefused()
}//end class
