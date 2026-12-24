<?php

/**
 * EntityEventPublisher: dispatches the entity events the mappers announce.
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

use OCA\OpenRegister\Event\SourceCreatedEvent;
use OCA\OpenRegister\Event\SourceDeletedEvent;
use OCA\OpenRegister\Event\SourceUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\EntityEvents\SourceEventsInterface;
use OCA\OpenRegister\Kernel\Contracts\SourceInterface;
use OCP\AppFramework\Db\Entity;
use OCP\EventDispatcher\IEventDispatcher;

/**
 * Turns the mapper announcements of source entities into the lib/Event classes.
 *
 * One event per call, built with the arguments the mapper passed (ADR-013 Rule 4).
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
 */
final class SourceEventPublisher implements SourceEventsInterface {
	use NarrowsEventEntity;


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
	}//end __construct()

	/**
	 * A source was created.
	 *
	 * @param Entity $source The stored source.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	#[\Override]
	public function sourceCreated(Entity $source): void {
		$this->dispatcher->dispatchTyped(new SourceCreatedEvent(source: self::narrow(entity: $source, class: SourceInterface::class)));
	}//end sourceCreated()

	/**
	 * A source was updated.
	 *
	 * @param Entity $newSource The source as stored now.
	 * @param Entity $oldSource The source as it was before the write.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	#[\Override]
	public function sourceUpdated(Entity $newSource, Entity $oldSource): void {
		$this->dispatcher->dispatchTyped(
			new SourceUpdatedEvent(
				newSource: self::narrow(entity: $newSource, class: SourceInterface::class),
				oldSource: self::narrow(entity: $oldSource, class: SourceInterface::class)
			)
		);
	}//end sourceUpdated()

	/**
	 * A source was deleted.
	 *
	 * @param Entity $source The deleted source.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	#[\Override]
	public function sourceDeleted(Entity $source): void {
		$this->dispatcher->dispatchTyped(new SourceDeletedEvent(source: self::narrow(entity: $source, class: SourceInterface::class)));
	}//end sourceDeleted()
}//end class
