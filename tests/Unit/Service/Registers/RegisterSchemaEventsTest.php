<?php

/**
 * RegisterSchemaEvents: each register and schema change is announced as its typed event, carrying the entity class.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Registers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Registers;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Event\RegisterCreatedEvent;
use OCA\OpenRegister\Event\RegisterDeletedEvent;
use OCA\OpenRegister\Event\RegisterUpdatedEvent;
use OCA\OpenRegister\Event\SchemaCreatedEvent;
use OCA\OpenRegister\Event\SchemaDeletedEvent;
use OCA\OpenRegister\Event\SchemaUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\RegisterInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaInterface;
use OCA\OpenRegister\Service\Registers\RegisterSchemaEvents;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
 */
class RegisterSchemaEventsTest extends TestCase {

	/**
	 * The events dispatched so far.
	 *
	 * @var Event[]
	 */
	private array $dispatched = [];

	private function events(): RegisterSchemaEvents {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(function (Event $event): void {
			$this->dispatched[] = $event;
		});
		return new RegisterSchemaEvents(dispatcher: $dispatcher);
	}

	public function testRegisterCreatedAndDeletedCarryTheRegister(): void {
		$register = new Register();
		$events = $this->events();

		$events->registerCreated($register);
		$events->registerDeleted($register);

		$this->assertCount(2, $this->dispatched);
		$this->assertInstanceOf(RegisterCreatedEvent::class, $this->dispatched[0]);
		$this->assertSame($register, $this->dispatched[0]->getRegister());
		$this->assertInstanceOf(RegisterDeletedEvent::class, $this->dispatched[1]);
		$this->assertSame($register, $this->dispatched[1]->getRegister());
	}

	public function testRegisterUpdatedCarriesTheNewAndTheOldRegister(): void {
		$new = new Register();
		$old = new Register();

		$this->events()->registerUpdated($new, $old);

		$this->assertCount(1, $this->dispatched);
		$this->assertInstanceOf(RegisterUpdatedEvent::class, $this->dispatched[0]);
		$this->assertSame($new, $this->dispatched[0]->getNewRegister());
		$this->assertSame($old, $this->dispatched[0]->getOldRegister());
	}

	public function testSchemaCreatedAndDeletedCarryTheSchema(): void {
		$schema = new Schema();
		$events = $this->events();

		$events->schemaCreated($schema);
		$events->schemaDeleted($schema);

		$this->assertCount(2, $this->dispatched);
		$this->assertInstanceOf(SchemaCreatedEvent::class, $this->dispatched[0]);
		$this->assertSame($schema, $this->dispatched[0]->getSchema());
		$this->assertInstanceOf(SchemaDeletedEvent::class, $this->dispatched[1]);
		$this->assertSame($schema, $this->dispatched[1]->getSchema());
	}

	public function testSchemaUpdatedCarriesTheNewAndTheOldSchema(): void {
		$new = new Schema();
		$old = new Schema();

		$this->events()->schemaUpdated($new, $old);

		$this->assertCount(1, $this->dispatched);
		$this->assertInstanceOf(SchemaUpdatedEvent::class, $this->dispatched[0]);
		$this->assertSame($new, $this->dispatched[0]->getNewSchema());
		$this->assertSame($old, $this->dispatched[0]->getOldSchema());
	}

	public function testARegisterOfAnotherClassIsRefusedBeforeAnythingIsDispatched(): void {
		$events = $this->events();

		try {
			$events->registerUpdated(new Register(), $this->createMock(RegisterInterface::class));
			$this->fail('Expected the foreign register to be refused.');
		} catch (InvalidArgumentException $e) {
			$this->assertStringContainsString(Register::class, $e->getMessage());
		}

		$this->assertSame([], $this->dispatched);
	}

	public function testASchemaOfAnotherClassIsRefusedBeforeAnythingIsDispatched(): void {
		$this->expectException(InvalidArgumentException::class);

		try {
			$this->events()->schemaCreated($this->createMock(SchemaInterface::class));
		} finally {
			$this->assertSame([], $this->dispatched);
		}
	}
}
