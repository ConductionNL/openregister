<?php

/**
 * Tests for ObjectEnteredGeoFenceEvent.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Event
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Event;

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectEnteredGeoFenceEvent;
use PHPUnit\Framework\TestCase;

/**
 * ObjectEnteredGeoFenceEvent hands back the object, the geo-fence name, its boundary id and the time.
 */
class ObjectEnteredGeoFenceEventTest extends TestCase {

	/**
	 * Every getter returns its own constructor value.
	 *
	 * @return void
	 */
	public function testItCarriesTheObjectTheGeoFenceItsBoundaryAndTheTime(): void {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');
		$at = new DateTimeImmutable('2026-12-30T10:00:00+00:00');

		$event = new ObjectEnteredGeoFenceEvent(object: $object, geoFence: ['name' => 'low-emission-zone-centre', 'boundaryId' => 'lez-1'], occurredAt: $at);

		$this->assertSame(expected: $object, actual: $event->getObject());
		$this->assertSame(expected: 'low-emission-zone-centre', actual: $event->getGeoFenceName());
		$this->assertSame(expected: 'lez-1', actual: $event->getBoundaryId());
		$this->assertSame(expected: $at, actual: $event->getOccurredAt());
	}//end testItCarriesTheObjectTheGeoFenceItsBoundaryAndTheTime()

	/**
	 * Without a given time the event is stamped with now.
	 *
	 * @return void
	 */
	public function testTheTimeDefaultsToNow(): void {
		$before = new DateTimeImmutable();
		$event = new ObjectEnteredGeoFenceEvent(object: new ObjectEntity(), geoFence: ['name' => 'a', 'boundaryId' => 'a']);

		$this->assertGreaterThanOrEqual(expected: $before->getTimestamp(), actual: $event->getOccurredAt()->getTimestamp());
	}//end testTheTimeDefaultsToNow()
}//end class
