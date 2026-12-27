<?php

/**
 * Unit tests for GeoJsonCoordinateRules: RFC 7946 positions and polygon rings.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Geo
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/geo-metadata-kaart/spec.md REQ-GEO-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Geo;

use OCA\OpenRegister\Service\Geo\GeoJsonCoordinateRules;
use PHPUnit\Framework\TestCase;

class GeoJsonCoordinateRulesTest extends TestCase {

	private GeoJsonCoordinateRules $rules;

	private const SQUARE = [[0, 0], [1, 0], [1, 1], [0, 0]];

	protected function setUp(): void {
		parent::setUp();
		$this->rules = new GeoJsonCoordinateRules();
	}//end setUp()

	public function testAPositionInRangeHasNoErrors(): void {
		$this->assertSame([], $this->rules->position([5.1214, 52.0907]));
		$this->assertSame([], $this->rules->position([-180, 90]));
	}//end testAPositionInRangeHasNoErrors()

	public function testANonNumericPositionIsRefusedOnce(): void {
		$this->assertSame(['coordinates MUST be numeric'], $this->rules->position(['a', 52]));
		$this->assertSame(['coordinates MUST be numeric'], $this->rules->position([5]));
	}//end testANonNumericPositionIsRefusedOnce()

	public function testLongitudeAndLatitudeAreCheckedSeparately(): void {
		$errors = $this->rules->position([180.5, -90.5]);
		$this->assertCount(2, $errors);
		$this->assertStringStartsWith('longitude MUST be between -180 and 180', $errors[0]);
		$this->assertStringStartsWith('latitude MUST be between -90 and 90', $errors[1]);
		$this->assertSame(1, count($this->rules->position([10, 91])));
	}//end testLongitudeAndLatitudeAreCheckedSeparately()

	public function testPositionsReportANonArrayWithTheGivenErrorAndCheckTheRest(): void {
		$errors = $this->rules->positions([[0, 0], 'x', [200, 0]], 'not a position');
		$this->assertSame('not a position', $errors[0]);
		$this->assertCount(2, $errors);
		$this->assertStringStartsWith('longitude', $errors[1]);
	}//end testPositionsReportANonArrayWithTheGivenErrorAndCheckTheRest()

	public function testAClosedRingOfFourPositionsIsValid(): void {
		$this->assertSame([], $this->rules->ring(self::SQUARE, 'Polygon ring #0'));
	}//end testAClosedRingOfFourPositionsIsValid()

	public function testARingWithFewerThanFourPositionsIsRefusedAlone(): void {
		$this->assertSame(
			['Polygon ring #0 MUST contain at least 4 coordinate positions'],
			$this->rules->ring([[0, 0], [1, 1], [0, 0]], 'Polygon ring #0')
		);
		$this->assertSame(
			['R MUST contain at least 4 coordinate positions'],
			$this->rules->ring('not a ring', 'R')
		);
	}//end testARingWithFewerThanFourPositionsIsRefusedAlone()

	public function testAnUnclosedRingIsRefusedAndItsPositionsStillChecked(): void {
		$errors = $this->rules->ring([[0, 0], [1, 0], [1, 1], [300, 0]], 'R');
		$this->assertSame('R is unclosed: first and last coordinate MUST be identical', $errors[0]);
		$this->assertCount(2, $errors);
		$this->assertStringStartsWith('longitude', $errors[1]);
	}//end testAnUnclosedRingIsRefusedAndItsPositionsStillChecked()

	public function testARingWithANonArrayPositionNamesTheRing(): void {
		$errors = $this->rules->ring([[0, 0], 'x', [1, 1], [0, 0]], 'R');
		$this->assertSame(['R has a non-array position'], $errors);
	}//end testARingWithANonArrayPositionNamesTheRing()

	public function testRingsLabelEachRingByItsIndex(): void {
		$errors = $this->rules->rings([self::SQUARE, [[0, 0]]], 'Polygon');
		$this->assertSame(['Polygon ring #1 MUST contain at least 4 coordinate positions'], $errors);
	}//end testRingsLabelEachRingByItsIndex()
}//end class
