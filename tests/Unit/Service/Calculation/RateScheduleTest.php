<?php

/**
 * A graduated rate schedule: the amount a quantity accrues and the rate of the band a unit falls in.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calculation
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

use OCA\OpenRegister\Service\Calculation\EvaluationException;
use OCA\OpenRegister\Service\Calculation\RateOperands;
use OCA\OpenRegister\Service\Calculation\RateSchedule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Calculation\RateSchedule
 * @covers \OCA\OpenRegister\Service\Calculation\RateOperands
 * @covers \OCA\OpenRegister\Service\Calculation\BandPosition
 *
 * @spec openspec/specs/computed-fields/spec.md
 */
final class RateScheduleTest extends TestCase {

	/**
	 * A penalty that steps up: 23 a day for days 1-14, 35 for days 15-28, 45 after that.
	 *
	 * @var array<int, array<string, int>>
	 */
	private const PENALTY = [['upTo' => 14, 'rate' => 23], ['upTo' => 28, 'rate' => 35], ['rate' => 45]];

	private function graduated(mixed $quantity, mixed $bands, mixed $cap=null): int|float|null {
		return (new RateSchedule())->graduated(operands: new RateOperands(quantity: $quantity, bands: $bands), cap: $cap);
	}//end graduated()

	private function bandRate(mixed $unit, mixed $bands): int|float|null {
		return (new RateSchedule())->bandRate(operands: new RateOperands(quantity: $unit, bands: $bands));
	}//end bandRate()

	public function testAQuantityInsideTheFirstBandAccruesAtItsRate(): void {
		$this->assertEquals(230, $this->graduated(quantity: 10, bands: self::PENALTY));
	}//end testAQuantityInsideTheFirstBandAccruesAtItsRate()

	public function testAQuantityAcrossBandsAccruesEachBandAtItsOwnRate(): void {
		// 14 x 23 + 14 x 35 + 2 x 45.
		$this->assertEquals(902, $this->graduated(quantity: 30, bands: self::PENALTY));
	}//end testAQuantityAcrossBandsAccruesEachBandAtItsOwnRate()

	public function testANumericStringQuantityIsAccepted(): void {
		$this->assertEquals(902, $this->graduated(quantity: '30', bands: self::PENALTY));
	}//end testANumericStringQuantityIsAccepted()

	public function testAQuantityOfZeroOrLessChargesNothing(): void {
		$this->assertEquals(0, $this->graduated(quantity: 0, bands: self::PENALTY));
		$this->assertEquals(0, $this->graduated(quantity: -5, bands: self::PENALTY));
	}//end testAQuantityOfZeroOrLessChargesNothing()

	public function testUnitsPastTheLastClosedBandAreNotCharged(): void {
		$closed = [['upTo' => 14, 'rate' => 23], ['upTo' => 28, 'rate' => 35]];

		$this->assertEquals(812, $this->graduated(quantity: 40, bands: $closed));
	}//end testUnitsPastTheLastClosedBandAreNotCharged()

	public function testTheAmountIsHeldToTheCap(): void {
		$this->assertEquals(500, $this->graduated(quantity: 30, bands: self::PENALTY, cap: 500));
		$this->assertEquals(230, $this->graduated(quantity: 10, bands: self::PENALTY, cap: '500'));
	}//end testTheAmountIsHeldToTheCap()

	public function testANullOperandYieldsNullNotZero(): void {
		$this->assertNull($this->graduated(quantity: null, bands: self::PENALTY));
		$this->assertNull($this->graduated(quantity: 10, bands: null));
		$this->assertNull($this->bandRate(unit: null, bands: self::PENALTY));
		$this->assertNull($this->bandRate(unit: 3, bands: null));
	}//end testANullOperandYieldsNullNotZero()

	public function testANonNumericCapIsRefused(): void {
		$this->expectException(EvaluationException::class);
		$this->expectExceptionMessage('The cap of graduated must be numeric.');
		$this->graduated(quantity: 10, bands: self::PENALTY, cap: 'lots');
	}//end testANonNumericCapIsRefused()

	public function testTheBandRateIsTheRateOfTheBandTheUnitFallsIn(): void {
		$this->assertEquals(23, $this->bandRate(unit: 1, bands: self::PENALTY));
		$this->assertEquals(23, $this->bandRate(unit: 14, bands: self::PENALTY));
		$this->assertEquals(35, $this->bandRate(unit: 15, bands: self::PENALTY));
		$this->assertEquals(45, $this->bandRate(unit: 29, bands: self::PENALTY));
		$this->assertEquals(45, $this->bandRate(unit: 1000, bands: self::PENALTY));
	}//end testTheBandRateIsTheRateOfTheBandTheUnitFallsIn()

	public function testNoBandCoversAUnitBelowOneOrPastAClosedSchedule(): void {
		$closed = [['upTo' => 14, 'rate' => 23]];

		$this->assertNull($this->bandRate(unit: 0, bands: self::PENALTY));
		$this->assertNull($this->bandRate(unit: 15, bands: $closed));
	}//end testNoBandCoversAUnitBelowOneOrPastAClosedSchedule()

	public function testAMalformedScheduleIsRefusedEvenForAUnitBelowOne(): void {
		$this->expectException(EvaluationException::class);
		(new RateSchedule())->rateAt(unit: 0, bands: [['rate' => 1], ['upTo' => 5, 'rate' => 2]]);
	}//end testAMalformedScheduleIsRefusedEvenForAUnitBelowOne()

	/**
	 * Malformed operands and schedules, each with the refusal it raises.
	 *
	 * @return array<string, array{0: mixed, 1: mixed, 2: string}>
	 */
	public static function refusals(): array {
		$rising = 'The upTo bounds of a rate schedule must rise from band to band.';

		return [
			'non-numeric quantity'    => ['ten', self::PENALTY, 'graduated/bandRate needs a numeric quantity and a list of bands.'],
			'schedule not an array'   => [10, 'bands', 'graduated/bandRate needs a numeric quantity and a list of bands.'],
			'empty schedule'          => [10, [], 'A rate schedule must be a non-empty list of bands.'],
			'schedule not a list'     => [10, ['a' => ['rate' => 1]], 'A rate schedule must be a non-empty list of bands.'],
			'band not an object'      => [10, [5], 'Band 1 of a rate schedule needs a numeric rate.'],
			'second band no rate'     => [10, [['upTo' => 5, 'rate' => 1], ['upTo' => 9]], 'Band 2 of a rate schedule needs a numeric rate.'],
			'non-numeric rate'        => [10, [['rate' => 'high']], 'Band 1 of a rate schedule needs a numeric rate.'],
			'open band not last'      => [10, [['rate' => 1], ['upTo' => 5, 'rate' => 2]], 'Only the last band of a rate schedule may leave out upTo.'],
			'bound does not rise'     => [10, [['upTo' => 5, 'rate' => 1], ['upTo' => 5, 'rate' => 2]], $rising],
			'bound falls'             => [10, [['upTo' => 9, 'rate' => 1], ['upTo' => 4, 'rate' => 2]], $rising],
			'first bound not above 0' => [10, [['upTo' => 0, 'rate' => 1]], $rising],
			'non-numeric bound'       => [10, [['upTo' => 'soon', 'rate' => 1]], $rising],
		];
	}//end refusals()

	#[DataProvider('refusals')]
	public function testGraduatedRefusesAMalformedOperand(mixed $quantity, mixed $bands, string $message): void {
		$this->expectException(EvaluationException::class);
		$this->expectExceptionMessage($message);
		$this->graduated(quantity: $quantity, bands: $bands);
	}//end testGraduatedRefusesAMalformedOperand()

	#[DataProvider('refusals')]
	public function testBandRateRefusesAMalformedOperand(mixed $quantity, mixed $bands, string $message): void {
		$this->expectException(EvaluationException::class);
		$this->expectExceptionMessage($message);
		$this->bandRate(unit: $quantity, bands: $bands);
	}//end testBandRateRefusesAMalformedOperand()
}//end class
