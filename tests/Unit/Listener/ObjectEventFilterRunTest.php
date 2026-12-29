<?php

/**
 * Unit tests for ObjectEventFilterRun::targetOf.
 *
 * Pins which register and schema an object event's filter checks: the written
 * object of an event with getObject() or only getNewObject(), as strings, and
 * no target for an event without an object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Listener\ObjectEventFilterRun;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * Pins the target an object event filter reads.
 */
final class ObjectEventFilterRunTest extends TestCase {

	/**
	 * An object in the given register and schema.
	 *
	 * @param string|null $register The register id.
	 * @param string|null $schema   The schema id.
	 *
	 * @return ObjectEntity
	 */
	private static function object(?string $register, ?string $schema): ObjectEntity {
		$object = new ObjectEntity();
		$object->setRegister($register);
		$object->setSchema($schema);

		return $object;
	}//end object()

	/**
	 * A created object's register and schema are the target.
	 *
	 * @return void
	 */
	public function testACreatedObjectIsTheTarget(): void {
		$event = new ObjectCreatedEvent(object: self::object(register: '3', schema: '7'));

		$this->assertSame(expected: ['3', '7', true], actual: ObjectEventFilterRun::targetOf(event: $event));
	}//end testACreatedObjectIsTheTarget()

	/**
	 * An updated event targets the new object.
	 *
	 * @return void
	 */
	public function testAnUpdateTargetsTheNewObject(): void {
		$event = new ObjectUpdatedEvent(newObject: self::object(register: '3', schema: '8'), oldObject: self::object(register: '2', schema: '7'));

		$this->assertSame(expected: ['3', '8', true], actual: ObjectEventFilterRun::targetOf(event: $event));
	}//end testAnUpdateTargetsTheNewObject()

	/**
	 * An object without register or schema is still a target, with nulls.
	 *
	 * @return void
	 */
	public function testMissingIdsStayNull(): void {
		$event = new ObjectCreatedEvent(object: self::object(register: null, schema: null));

		$this->assertSame(expected: [null, null, true], actual: ObjectEventFilterRun::targetOf(event: $event));
	}//end testMissingIdsStayNull()

	/**
	 * An event with only getNewObject() is read through it.
	 *
	 * @return void
	 */
	public function testAnEventWithOnlyANewObjectIsRead(): void {
		$object = self::object(register: '5', schema: '6');
		$event  = new class ($object) extends Event {

			/**
			 * Hold the object.
			 *
			 * @param ObjectEntity $object The new object.
			 */
			public function __construct(private readonly ObjectEntity $object) {
				parent::__construct();
			}//end __construct()

			/**
			 * The new object.
			 *
			 * @return ObjectEntity
			 */
			public function getNewObject(): ObjectEntity {
				return $this->object;
			}//end getNewObject()
		};

		$this->assertSame(expected: ['5', '6', true], actual: ObjectEventFilterRun::targetOf(event: $event));
	}//end testAnEventWithOnlyANewObjectIsRead()

	/**
	 * An event without an object, or with something else as object, has no target.
	 *
	 * @return void
	 */
	public function testAnEventWithoutAnObjectHasNoTarget(): void {
		$this->assertSame(expected: [null, null, false], actual: ObjectEventFilterRun::targetOf(event: new Event()));

		$other = new class extends Event {

			/**
			 * Something that is not an object entity.
			 *
			 * @return stdClass
			 */
			public function getObject(): stdClass {
				return new stdClass();
			}//end getObject()
		};
		$this->assertSame(expected: [null, null, false], actual: ObjectEventFilterRun::targetOf(event: $other));
	}//end testAnEventWithoutAnObjectHasNoTarget()

	/**
	 * A fresh filter run has no id and is not about a schema.
	 *
	 * @return void
	 */
	public function testAFreshRunIsEmpty(): void {
		$run = new ObjectEventFilterRun();

		$this->assertNull(actual: $run->id);
		$this->assertFalse(condition: $run->isSchema);
	}//end testAFreshRunIsEmpty()
}//end class
