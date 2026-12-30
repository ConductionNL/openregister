<?php

/**
 * Direct tests for RateSchedule::rateAt(): the rate of the band a unit falls in.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Calculation\RateSchedule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Calculation\RateSchedule::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\BandPosition::class)]
final class RateScheduleRateAtTest extends TestCase {

	/**
	 * A three-band schedule with an open last band.
	 *
	 * @return array<int, array<string, int|float|string>>
	 */
	private static function bands(): array {
		return [
			['upTo' => 10, 'rate' => 5],
			['upTo' => '20.5', 'rate' => '4.5'],
			['rate' => 3],
		];
	}//end bands()

	/**
	 * Units and the rate of the band they fall in.
	 *
	 * @return array<string, array{0: int|float, 1: int|float|null}>
	 */
	public static function units(): array {
		return [
			'first unit'              => [1, 5],
			'first band bound'        => [10, 5],
			'just past the bound'     => [10.01, 4.5],
			'second bound as text'    => [20.5, 4.5],
			'open last band'          => [1000, 3],
			'zero has no rate'        => [0, null],
			'negative has no rate'    => [-3, null],
		];
	}//end units()

	/**
	 * A unit takes the rate of the first band whose bound it does not pass; numeric text becomes a number.
	 *
	 * @param int|float      $unit     The unit.
	 * @param int|float|null $expected The rate.
	 *
	 * @return void
	 */
	#[DataProvider('units')]
	public function testTheRateOfTheBandTheUnitFallsIn(int|float $unit, int|float|null $expected): void {
		$this->assertSame($expected, (new RateSchedule())->rateAt($unit, self::bands()));
	}//end testTheRateOfTheBandTheUnitFallsIn()

	/**
	 * Past the last closed bound there is no rate.
	 *
	 * @return void
	 */
	public function testPastAClosedLastBandThereIsNoRate(): void {
		$bands = [['upTo' => 10, 'rate' => 5], ['upTo' => 20, 'rate' => 4]];

		$this->assertSame(4, (new RateSchedule())->rateAt(20, $bands));
		$this->assertNull((new RateSchedule())->rateAt(21, $bands));
	}//end testPastAClosedLastBandThereIsNoRate()

	/**
	 * Malformed schedules and their refusal.
	 *
	 * @return array<string, array{0: array<mixed>, 1: string}>
	 */
	public static function malformed(): array {
		$rising = 'The upTo bounds of a rate schedule must rise from band to band.';

		return [
			'empty'               => [[], 'A rate schedule must be a non-empty list of bands.'],
			'not a list'          => [['a' => ['rate' => 1]], 'A rate schedule must be a non-empty list of bands.'],
			'band not an array'   => [[5], 'Band 1 of a rate schedule needs a numeric rate.'],
			'rate not numeric'    => [[['upTo' => 5, 'rate' => 1], ['rate' => 'veel']], 'Band 2 of a rate schedule needs a numeric rate.'],
			'open band not last'  => [[['rate' => 1], ['upTo' => 5, 'rate' => 2]], 'Only the last band of a rate schedule may leave out upTo.'],
			'equal bounds'        => [[['upTo' => 5, 'rate' => 1], ['upTo' => 5, 'rate' => 2]], $rising],
			'falling bounds'      => [[['upTo' => 5, 'rate' => 1], ['upTo' => 4, 'rate' => 2]], $rising],
			'zero bound'          => [[['upTo' => 0, 'rate' => 1]], $rising],
			'bound not numeric'   => [[['upTo' => 'tien', 'rate' => 1]], $rising],
		];
	}//end malformed()

	/**
	 * A malformed schedule is refused whatever the unit, even one that has no rate.
	 *
	 * @param array<mixed> $bands   The schedule.
	 * @param string       $message The refusal.
	 *
	 * @return void
	 */
	#[DataProvider('malformed')]
	public function testAMalformedScheduleIsRefusedEvenForAUnitWithoutRate(array $bands, string $message): void {
		$this->expectExceptionMessage($message);

		(new RateSchedule())->rateAt(0, $bands);
	}//end testAMalformedScheduleIsRefusedEvenForAUnitWithoutRate()
}//end class
