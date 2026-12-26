<?php

/**
 * Scenario tests for the geo property types of geo-metadata-kaart REQ-GEO-001.
 *
 * Each test asserts the Then clauses of one spec scenario against
 * GeoJsonGeometryValidator.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Geo
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Geo;

use OCA\OpenRegister\Service\Geo\GeoJsonGeometryValidator;
use PHPUnit\Framework\TestCase;

class GeoPropertyDefinitionScenariosTest extends TestCase {

	private GeoJsonGeometryValidator $validator;

	protected function setUp(): void {
		parent::setUp();
		$this->validator = new GeoJsonGeometryValidator();
	}//end setUp()

	/**
	 * @spec openspec/specs/geo-metadata-kaart/spec.md REQ-GEO-001
	 */
	public function testAPointAcceptsWgs84LongitudeFirstAndRejectsOutOfRangeValues(): void {
		$this->assertTrue($this->validator->isGeoType('geo:point'));
		$this->assertSame([], $this->validator->validate('geo:point', ['type' => 'Point', 'coordinates' => [5.1214, 52.0907]]));
		// Swapped order puts 52.09 in the longitude slot: still in range, so the order is by position, not by guess.
		$this->assertSame([], $this->validator->validate('geo:point', ['type' => 'Point', 'coordinates' => [52.0907, 5.1214]]));
		$this->assertCount(2, $this->validator->validate('geo:point', ['type' => 'Point', 'coordinates' => [999, 999]]));
		$this->assertCount(1, $this->validator->validate('geo:point', ['type' => 'Point', 'coordinates' => [5.0, 91.0]]));
		$this->assertSame([], $this->validator->validate('geo:point', ['type' => 'Point', 'coordinates' => [-180, -90]]));
		$this->assertSame([], $this->validator->validate('geo:point', ['type' => 'Point', 'coordinates' => [180, 90]]));
	}//end testAPointAcceptsWgs84LongitudeFirstAndRejectsOutOfRangeValues()

	/**
	 * @spec openspec/specs/geo-metadata-kaart/spec.md REQ-GEO-001
	 */
	public function testAPolygonTakesAnOuterRingAndHolesAndNamesTheUnclosedRing(): void {
		$outer = [[0, 0], [10, 0], [10, 10], [0, 0]];
		$hole = [[2, 2], [4, 2], [4, 4], [2, 2]];
		$this->assertSame([], $this->validator->validate('geo:polygon', ['type' => 'Polygon', 'coordinates' => [$outer, $hole]]));

		$unclosedHole = [[2, 2], [4, 2], [4, 4], [3, 3]];
		$errors = $this->validator->validate('geo:polygon', ['type' => 'Polygon', 'coordinates' => [$outer, $unclosedHole]]);
		$this->assertCount(1, $errors);
		$this->assertStringContainsString('ring #1 is unclosed', $errors[0]);

		$short = [[0, 0], [1, 1], [0, 0]];
		$errors = $this->validator->validate('geo:polygon', ['type' => 'Polygon', 'coordinates' => [$short]]);
		$this->assertStringContainsString('at least 4', $errors[0]);
	}//end testAPolygonTakesAnOuterRingAndHolesAndNamesTheUnclosedRing()

	/**
	 * @spec openspec/specs/geo-metadata-kaart/spec.md REQ-GEO-001
	 */
	public function testAMultiPolygonIsOneValueWhoseMembersAreEachValidated(): void {
		$island = [[[0, 0], [1, 0], [1, 1], [0, 0]]];
		$other = [[[5, 5], [6, 5], [6, 6], [5, 5]]];
		$this->assertSame([], $this->validator->validate('geo:multipolygon', ['type' => 'MultiPolygon', 'coordinates' => [$island, $other]]));

		$broken = [[[5, 5], [6, 5], [6, 6], [7, 7]]];
		$errors = $this->validator->validate('geo:multipolygon', ['type' => 'MultiPolygon', 'coordinates' => [$island, $broken]]);
		$this->assertCount(1, $errors);
		$this->assertStringContainsString('polygon #1 ring #0 is unclosed', $errors[0]);

		$this->assertNotEmpty($this->validator->validate('geo:multipolygon', ['type' => 'Polygon', 'coordinates' => $island]));
		$this->assertNotEmpty($this->validator->validate('geo:multipolygon', ['type' => 'MultiPolygon', 'coordinates' => []]));
	}//end testAMultiPolygonIsOneValueWhoseMembersAreEachValidated()

	/**
	 * @spec openspec/specs/geo-metadata-kaart/spec.md REQ-GEO-001
	 */
	public function testALineStringNeedsAtLeastTwoPositions(): void {
		$this->assertSame([], $this->validator->validate('geo:linestring', ['type' => 'LineString', 'coordinates' => [[5.1, 52.0], [5.2, 52.1]]]));
		$errors = $this->validator->validate('geo:linestring', ['type' => 'LineString', 'coordinates' => [[5.1, 52.0]]]);
		$this->assertSame(['LineString MUST contain at least 2 coordinate positions'], $errors);
		$this->assertNotEmpty($this->validator->validate('geo:linestring', ['type' => 'Point', 'coordinates' => [5.1, 52.0]]));
	}//end testALineStringNeedsAtLeastTwoPositions()

	/**
	 * @spec openspec/specs/geo-metadata-kaart/spec.md REQ-GEO-001
	 */
	public function testABagReferenceIsExactlySixteenDigits(): void {
		$this->assertSame([], $this->validator->validate('geo:bag', '0363200000123456'));
		foreach (['036320000012345', '03632000001234567', '03632A0000123456', '', 363200000123456] as $bad) {
			$this->assertNotEmpty($this->validator->validate('geo:bag', $bad), 'rejected: ' . var_export($bad, true));
		}
	}//end testABagReferenceIsExactlySixteenDigits()
}//end class
