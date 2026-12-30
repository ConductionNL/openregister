<?php

/**
 * The payload a webhook or flow reads when an object is created inside a geo-fence.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Event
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

namespace OCA\OpenRegister\Tests\Unit\Event;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedInGeoFenceEvent;
use PHPUnit\Framework\TestCase;

/**
 * ObjectCreatedInGeoFenceEvent hands back the object, the geo-fence name and its boundary id.
 */
class ObjectCreatedInGeoFenceEventTest extends TestCase {

	/**
	 * Every getter returns its own constructor value.
	 *
	 * @return void
	 */
	public function testItCarriesTheObjectTheGeoFenceAndItsBoundary(): void {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');

		$event = new ObjectCreatedInGeoFenceEvent(object: $object, geoFence: ['name' => 'district-north', 'boundaryId' => 'north-1']);

		$this->assertSame(expected: $object, actual: $event->getObject());
		$this->assertSame(expected: 'district-north', actual: $event->getGeoFenceName());
		$this->assertSame(expected: 'north-1', actual: $event->getBoundaryId());
	}//end testItCarriesTheObjectTheGeoFenceAndItsBoundary()
}//end class
