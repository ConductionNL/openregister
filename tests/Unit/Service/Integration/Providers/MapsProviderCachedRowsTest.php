<?php

/**
 * MapsProvider renders a linked location from the coordinates cached on its link row, never by geocoding.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration\Providers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/integration-maps/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration\Providers;

use OCA\OpenRegister\Db\MapLink;
use OCA\OpenRegister\Service\Integration\Providers\MapsProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;

#[UsesClass(\OCA\OpenRegister\Db\MapLink::class)]
#[CoversClass(\OCA\OpenRegister\Service\Integration\Providers\MapsProvider::class)]
final class MapsProviderCachedRowsTest extends TestCase {

	/**
	 * A row is built from the link's cached name, category and coordinates, so twenty rows cost no lookup at all.
	 *
	 * @spec openspec/specs/integration-maps/spec.md#scenario-rendering-uses-cached-fields
	 *
	 * @return void
	 */
	public function testRowsCarryTheCachedCoordinates(): void {
		$provider = (new ReflectionClass(MapsProvider::class))->newInstanceWithoutConstructor();
		$rowOf    = new ReflectionMethod(MapsProvider::class, 'rowFromLink');

		$rows = [];
		for ($i = 1; $i <= 20; $i++) {
			$link = new MapLink();
			$link->setFavoriteId($i);
			$link->setName('Place '.$i);
			$link->setCategory('office');
			$link->setLat(52.0 + ($i / 100));
			$link->setLng(4.0 + ($i / 100));
			$rows[] = $rowOf->invoke($provider, $link);
		}

		$this->assertCount(20, $rows);
		$this->assertSame('7', $rows[6]['id']);
		$this->assertSame('Place 7', $rows[6]['title']);
		$this->assertSame('office', $rows[6]['category']);
		$this->assertSame(52.07, $rows[6]['lat']);
		$this->assertSame(4.07, $rows[6]['lng']);
		$this->assertSame('/index.php/apps/maps/#/m=7', $rows[6]['url']);
	}//end testRowsCarryTheCachedCoordinates()

	/**
	 * The provider is built without any HTTP client or geocoder, so a render cannot call out.
	 *
	 * @spec openspec/specs/integration-maps/spec.md#scenario-rendering-uses-cached-fields
	 *
	 * @return void
	 */
	public function testTheProviderHasNoWayToGeocode(): void {
		$types = [];
		foreach ((new ReflectionClass(MapsProvider::class))->getConstructor()->getParameters() as $parameter) {
			$type = $parameter->getType();
			if ($type instanceof ReflectionNamedType) {
				$types[] = $type->getName();
			}
		}

		$this->assertNotEmpty($types);
		foreach ($types as $type) {
			$this->assertDoesNotMatchRegularExpression('/Client|Http|Geocod/i', $type, 'MapsProvider takes '.$type.'.');
		}
	}//end testTheProviderHasNoWayToGeocode()
}//end class
