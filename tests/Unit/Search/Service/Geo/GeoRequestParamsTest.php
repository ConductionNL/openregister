<?php

/**
 * Tests for GeoRequestParams: the query params of a GeoJSON or WFS export.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Geo
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Geo;

use OCA\OpenRegister\Search\Service\Geo\GeoRequestParams;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/geo-metadata-kaart/spec.md REQ-GEO-008
 */
final class GeoRequestParamsTest extends TestCase {

	public function testNoParamsGiveNoPropertyNoFieldsAndNoCap(): void {
		$params = new GeoRequestParams(params: []);

		$this->assertNull($params->geoProperty());
		$this->assertNull($params->fields());
		$this->assertNull($params->maxFeatures());
	}

	public function testGeoPropertyIsReadAsString(): void {
		$params = new GeoRequestParams(params: ['geo.property' => 'location']);

		$this->assertSame('location', $params->geoProperty());
	}

	public function testFieldsAreSplitTrimmedAndEmptyPartsDropped(): void {
		$params = new GeoRequestParams(params: ['_fields' => ' title , ,status,']);

		$this->assertSame(['title', 'status'], $params->fields());
	}

	public function testEmptyFieldsMeansAllFields(): void {
		$params = new GeoRequestParams(params: ['_fields' => '']);

		$this->assertNull($params->fields());
	}

	public function testFieldsGivenAsArrayAreStringsInOrder(): void {
		$params = new GeoRequestParams(params: ['_fields' => ['a' => 'title', 'b' => 7]]);

		$this->assertSame(['title', '7'], $params->fields());
	}

	public function testCountWinsOverMaxFeatures(): void {
		$params = new GeoRequestParams(params: ['count' => '5', 'maxFeatures' => '9']);

		$this->assertSame(5, $params->maxFeatures());
	}

	public function testMaxFeaturesIsTheFallbackCap(): void {
		$params = new GeoRequestParams(params: ['maxFeatures' => 9]);

		$this->assertSame(9, $params->maxFeatures());
	}

	public function testNonNumericCapIsIgnored(): void {
		$params = new GeoRequestParams(params: ['count' => 'many']);

		$this->assertNull($params->maxFeatures());
	}

	public function testFeatureShapeCarriesPropertyFieldsAndArea(): void {
		$shape = (new GeoRequestParams(params: ['geo.property' => 'loc', '_fields' => 'title']))->featureShape();

		$this->assertSame('loc', $shape->geoProperty);
		$this->assertSame(['title'], $shape->fields);
		$this->assertTrue($shape->includeArea);
	}

	public function testGetFeatureRequestCarriesPropertyAndCap(): void {
		$request = (new GeoRequestParams(params: ['geo.property' => 'loc', 'count' => '3']))->getFeatureRequest();

		$this->assertSame('loc', $request->geoProperty);
		$this->assertSame(3, $request->maxFeatures);
	}
}//end class
