<?php

/**
 * RegisterSchemaEvents: dispatches the register and schema events.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Registers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Registers;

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
use OCA\OpenRegister\Kernel\Contracts\EntityEvents\RegisterSchemaEventsInterface;
use OCP\EventDispatcher\IEventDispatcher;

/**
 * The register and schema events the mappers announce.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
 */
final class RegisterSchemaEvents implements RegisterSchemaEventsInterface {
	/**
	 * Narrows an announced entity to the class its event carries.
	 *
	 * @var EntityNarrowing
	 */
	private readonly EntityNarrowing $narrowing;

	/**
	 * Constructor.
	 *
	 * @param IEventDispatcher $dispatcher The dispatcher the events go to.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	public function __construct(
		private readonly IEventDispatcher $dispatcher,
	) {
		$this->narrowing = new EntityNarrowing();
	}//end __construct()

	/**
	 * A register was created.
	 *
	 * @param RegisterInterface $register The stored register.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	#[\Override]
	public function registerCreated(RegisterInterface $register): void {
		$this->dispatcher->dispatchTyped(new RegisterCreatedEvent(register: $this->narrowing->narrow(entity: $register, class: Register::class)));
	}//end registerCreated()

	/**
	 * A register was updated.
	 *
	 * @param RegisterInterface $newRegister The register as stored now.
	 * @param RegisterInterface $oldRegister The register as it was before the write.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	#[\Override]
	public function registerUpdated(RegisterInterface $newRegister, RegisterInterface $oldRegister): void {
		$this->dispatcher->dispatchTyped(
			new RegisterUpdatedEvent(
				newRegister: $this->narrowing->narrow(entity: $newRegister, class: Register::class),
				oldRegister: $this->narrowing->narrow(entity: $oldRegister, class: Register::class)
			)
		);
	}//end registerUpdated()

	/**
	 * A register was deleted.
	 *
	 * @param RegisterInterface $register The deleted register.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	#[\Override]
	public function registerDeleted(RegisterInterface $register): void {
		$this->dispatcher->dispatchTyped(new RegisterDeletedEvent(register: $this->narrowing->narrow(entity: $register, class: Register::class)));
	}//end registerDeleted()

	/**
	 * A schema was created.
	 *
	 * @param SchemaInterface $schema The stored schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	#[\Override]
	public function schemaCreated(SchemaInterface $schema): void {
		$this->dispatcher->dispatchTyped(new SchemaCreatedEvent(schema: $this->narrowing->narrow(entity: $schema, class: Schema::class)));
	}//end schemaCreated()

	/**
	 * A schema was updated.
	 *
	 * @param SchemaInterface $newSchema The schema as stored now.
	 * @param SchemaInterface $oldSchema The schema as it was before the write.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	#[\Override]
	public function schemaUpdated(SchemaInterface $newSchema, SchemaInterface $oldSchema): void {
		$this->dispatcher->dispatchTyped(
			new SchemaUpdatedEvent(
				newSchema: $this->narrowing->narrow(entity: $newSchema, class: Schema::class),
				oldSchema: $this->narrowing->narrow(entity: $oldSchema, class: Schema::class)
			)
		);
	}//end schemaUpdated()

	/**
	 * A schema was deleted.
	 *
	 * @param SchemaInterface $schema The deleted schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	#[\Override]
	public function schemaDeleted(SchemaInterface $schema): void {
		$this->dispatcher->dispatchTyped(new SchemaDeletedEvent(schema: $this->narrowing->narrow(entity: $schema, class: Schema::class)));
	}//end schemaDeleted()
}//end class
