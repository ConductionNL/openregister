<?php

/**
 * A schema's create, update and delete reach listeners as their typed events.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\SchemaMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\SchemaEvents;
use OCA\OpenRegister\Event\SchemaCreatedEvent;
use OCA\OpenRegister\Event\SchemaDeletedEvent;
use OCA\OpenRegister\Event\SchemaUpdatedEvent;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SchemaEvents::class)]
class SchemaEventsTest extends TestCase {

	/**
	 * The events dispatched, in order.
	 *
	 * @var list<object>
	 */
	private array $dispatched = [];

	/**
	 * Events over a dispatcher that records what it is given.
	 *
	 * @return SchemaEvents
	 */
	private function events(): SchemaEvents {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(function (object $event): void {
			$this->dispatched[] = $event;
		});
		return new SchemaEvents(dispatcher: $dispatcher);
	}//end events()

	/**
	 * A created schema is dispatched as a SchemaCreatedEvent carrying that schema.
	 *
	 * @return void
	 */
	public function testCreatedDispatchesTheCreatedEvent(): void {
		$schema = new Schema();

		$this->events()->created(schema: $schema);

		$this->assertCount(1, $this->dispatched);
		$this->assertInstanceOf(SchemaCreatedEvent::class, $this->dispatched[0]);
		$this->assertSame($schema, $this->dispatched[0]->getSchema());
	}//end testCreatedDispatchesTheCreatedEvent()

	/**
	 * An update is dispatched with the new schema as new and the stored row as old.
	 *
	 * @return void
	 */
	public function testUpdatedDispatchesNewAndOldTheRightWayRound(): void {
		$old = new Schema();
		$new = new Schema();

		$this->events()->updated(old: $old, new: $new);

		$this->assertCount(1, $this->dispatched);
		$this->assertInstanceOf(SchemaUpdatedEvent::class, $this->dispatched[0]);
		$this->assertSame($new, $this->dispatched[0]->getNewSchema());
		$this->assertSame($old, $this->dispatched[0]->getOldSchema());
	}//end testUpdatedDispatchesNewAndOldTheRightWayRound()

	/**
	 * A deleted schema is dispatched as a SchemaDeletedEvent carrying that schema.
	 *
	 * @return void
	 */
	public function testDeletedDispatchesTheDeletedEvent(): void {
		$schema = new Schema();

		$this->events()->deleted(schema: $schema);

		$this->assertCount(1, $this->dispatched);
		$this->assertInstanceOf(SchemaDeletedEvent::class, $this->dispatched[0]);
		$this->assertSame($schema, $this->dispatched[0]->getSchema());
	}//end testDeletedDispatchesTheDeletedEvent()
}//end class
