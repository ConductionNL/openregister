<?php

/**
 * GeoResponseCrsFactory builds the CRS negotiation for a request's Accept-Crs header.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Geo;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Search\Service\Geo\GeoResponseCrsFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * GeoResponseCrsFactory.
 */
#[CoversClass(\OCA\OpenRegister\Search\Service\Geo\GeoResponseCrsFactory::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Geo\GeoResponseCrs::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Geo\RdCrsTransformer::class)]
final class GeoResponseCrsFactoryTest extends TestCase {

	public function testTheNegotiationCarriesTheRequestedCrs(): void {
		$crs = GeoResponseCrsFactory::fromAccept(' epsg:28992 ');

		$this->assertTrue($crs->isServable());
		$this->assertSame('EPSG:28992', $crs->contentCrs());
	}

	public function testNoHeaderAsksForNoCrs(): void {
		$crs = GeoResponseCrsFactory::fromAccept('');

		$this->assertTrue($crs->isServable());
		$this->assertNull($crs->contentCrs());
	}

	public function testAnUnknownCrsIsNotServable(): void {
		$this->assertFalse(GeoResponseCrsFactory::fromAccept('EPSG:9999')->isServable());
	}
}
