<?php

/**
 * A geo-fence fires only the event types it declares.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Geo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/geo-fence-create-events/specs/geo-metadata-kaart/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Geo;

use OCA\OpenRegister\Search\Service\Geo\GeoFence;
use PHPUnit\Framework\TestCase;

/**
 * GeoFence keeps its values and answers fires() from its own event types.
 */
class GeoFenceTest extends TestCase {

	/**
	 * Build a geo-fence with the given event types.
	 *
	 * @param list<string> $eventTypes The event types.
	 *
	 * @return GeoFence
	 */
	private function fence(array $eventTypes): GeoFence {
		return new GeoFence(
			name: 'district-north',
			declaration: [
				'property'   => 'location',
				'polygon'    => ['type' => 'Polygon', 'coordinates' => []],
				'eventTypes' => $eventTypes,
				'boundaryId' => 'north-1',
			],
		);
	}//end fence()

	/**
	 * A declared type fires, an undeclared one does not.
	 *
	 * @return void
	 */
	public function testItFiresOnlyTheDeclaredEventTypes(): void {
		$fence = $this->fence(eventTypes: ['create', 'exit']);

		$this->assertTrue(condition: $fence->fires('create'));
		$this->assertTrue(condition: $fence->fires('exit'));
		$this->assertFalse(condition: $fence->fires('enter'));
		$this->assertFalse(condition: $fence->fires('CREATE'));
	}//end testItFiresOnlyTheDeclaredEventTypes()

	/**
	 * The values given are kept as given.
	 *
	 * @return void
	 */
	public function testItKeepsItsValues(): void {
		$fence = $this->fence(eventTypes: ['create']);

		$this->assertSame(expected: 'district-north', actual: $fence->name);
		$this->assertSame(expected: 'location', actual: $fence->property);
		$this->assertSame(expected: 'north-1', actual: $fence->boundaryId);
		$this->assertSame(expected: ['create'], actual: $fence->eventTypes);
	}//end testItKeepsItsValues()
}//end class
