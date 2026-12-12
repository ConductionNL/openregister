<?php

/**
 * GeoResponseCrsFactory: the CRS a request's Accept-Crs header asks for.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Geo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Geo;

use OCA\OpenRegister\Search\Service\Geo\GeoResponseCrs;
use OCA\OpenRegister\Search\Service\Geo\GeoResponseCrsFactory;
use OCA\OpenRegister\Search\Service\Geo\RdCrsTransformer;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Search\Service\Geo\GeoResponseCrsFactory
 * @uses   \OCA\OpenRegister\Search\Service\Geo\GeoResponseCrs
 * @uses   \OCA\OpenRegister\Search\Service\Geo\RdCrsTransformer
 */
final class GeoResponseCrsFactoryTest extends TestCase {

	/**
	 * The header's CRS becomes the response CRS, normalised to upper case.
	 *
	 * @return void
	 */
	public function testTheHeaderNamesTheResponseCrs(): void {
		$crs = GeoResponseCrsFactory::fromAccept(accept: ' epsg:28992 ');

		$this->assertInstanceOf(GeoResponseCrs::class, $crs);
		$this->assertTrue($crs->isServable());
		$this->assertSame(RdCrsTransformer::CRS_RD, $crs->contentCrs());
	}//end testTheHeaderNamesTheResponseCrs()

	/**
	 * Without the header nothing is asked: servable, no Content-Crs, the collection unchanged.
	 *
	 * @return void
	 */
	public function testAnAbsentHeaderAsksForNothing(): void {
		$crs = GeoResponseCrsFactory::fromAccept(accept: '');
		$collection = ['type' => 'FeatureCollection', 'features' => []];

		$this->assertTrue($crs->isServable());
		$this->assertNull($crs->contentCrs());
		$this->assertSame($collection, $crs->applyTo(collection: $collection));
	}//end testAnAbsentHeaderAsksForNothing()

	/**
	 * A CRS that is not served is refused.
	 *
	 * @return void
	 */
	public function testAnUnservedCrsIsRefused(): void {
		$this->assertFalse(GeoResponseCrsFactory::fromAccept(accept: 'EPSG:3857')->isServable());
	}//end testAnUnservedCrsIsRefused()
}//end class
