<?php

/**
 * Tests for GeoListingParams: the spatial filter is no property filter.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geo-004-spatial-queries-in-the-api
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\GeoListingParams;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The spatial filter's keys leave the listing parameters; everything else stays.
 */
#[CoversClass(GeoListingParams::class)]
class GeoListingParamsTest extends TestCase {

	/**
	 * A nested geo array of filter keys leaves the parameters.
	 *
	 * @return void
	 */
	public function testTheNestedFormNextcloudParsesIsRemoved(): void {
		$params = (new GeoListingParams())->withoutFilter(params: ['geo' => ['near' => '5.12,52.09', 'radius' => '1000'], 'status' => 'open']);

		$this->assertSame(expected: ['status' => 'open'], actual: $params);
	}//end testTheNestedFormNextcloudParsesIsRemoved()

	/**
	 * Dotted filter keys leave the parameters.
	 *
	 * @return void
	 */
	public function testTheDottedFormIsRemoved(): void {
		$params = (new GeoListingParams())->withoutFilter(
			params: ['geo.bbox' => '5.10,52.05,5.15,52.10', 'geo.property' => 'locatie', 'geo.near' => '5.12,52.09', 'geo.radius' => '1000', '_limit' => '20']
		);

		$this->assertSame(expected: ['_limit' => '20'], actual: $params);
	}//end testTheDottedFormIsRemoved()

	/**
	 * Underscored filter keys leave the parameters.
	 *
	 * @return void
	 */
	public function testTheUnderscoredFormPhpMakesOfADotIsRemoved(): void {
		$params = (new GeoListingParams())->withoutFilter(params: ['geo_near' => '5.12,52.09', 'geo_radius' => '1000', 'status' => 'open']);

		$this->assertSame(expected: ['status' => 'open'], actual: $params);
	}//end testTheUnderscoredFormPhpMakesOfADotIsRemoved()

	/**
	 * Nested and underscored keys are hoisted to the dotted name, which wins.
	 *
	 * @return void
	 */
	public function testEverySpellingIsHoistedToTheDottedName(): void {
		$params = (new GeoListingParams())->withDottedKeys(
			params: ['geo_near' => '5.12,52.09', 'geo' => ['radius' => '1000'], 'geo.property' => 'locatie', 'geo_property' => 'other']
		);

		$this->assertSame(expected: '5.12,52.09', actual: $params['geo.near']);
		$this->assertSame(expected: '1000', actual: $params['geo.radius']);
		$this->assertSame(expected: 'locatie', actual: $params['geo.property']);
	}//end testEverySpellingIsHoistedToTheDottedName()

	/**
	 * A geo value that is not a spatial filter stays a property filter.
	 *
	 * @return void
	 */
	public function testAPropertyCalledGeoStillFilters(): void {
		$scalar = ['geo' => 'utrecht', 'status' => 'open'];
		$nested = ['geo' => ['near' => '5.12,52.09', 'city' => 'utrecht']];

		$this->assertSame(expected: $scalar, actual: (new GeoListingParams())->withoutFilter(params: $scalar));
		$this->assertSame(expected: $nested, actual: (new GeoListingParams())->withoutFilter(params: $nested));
	}//end testAPropertyCalledGeoStillFilters()
}//end class
