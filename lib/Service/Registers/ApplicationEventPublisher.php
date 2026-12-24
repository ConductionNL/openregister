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

use OCA\OpenRegister\Event\ApplicationCreatedEvent;
use OCA\OpenRegister\Event\ApplicationDeletedEvent;
use OCA\OpenRegister\Event\ApplicationUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\ApplicationInterface;
use OCP\AppFramework\Db\Entity;
use OCP\EventDispatcher\IEventDispatcher;

/**
 * Turns the mapper announcements of application entities into the lib/Event classes.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
 */
final class ApplicationEventPublisher {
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
	 * An application was created.
	 *
	 * @param Entity $application The stored application.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	public function applicationCreated(Entity $application): void {
		$this->dispatcher->dispatchTyped(
			new ApplicationCreatedEvent(
				application: self::narrow(entity: $application, class: ApplicationInterface::class)
			)
		);
	}//end applicationCreated()

	/**
	 * An application was updated.
	 *
	 * @param Entity $newApplication The application as stored now.
	 * @param Entity $oldApplication The application as it was before the write.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	public function applicationUpdated(Entity $newApplication, Entity $oldApplication): void {
		$this->dispatcher->dispatchTyped(
			new ApplicationUpdatedEvent(
				newApplication: self::narrow(entity: $newApplication, class: ApplicationInterface::class),
				oldApplication: self::narrow(entity: $oldApplication, class: ApplicationInterface::class)
			)
		);
	}//end applicationUpdated()

	/**
	 * An application was deleted.
	 *
	 * @param Entity $application The deleted application.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	public function applicationDeleted(Entity $application): void {
		$this->dispatcher->dispatchTyped(
			new ApplicationDeletedEvent(
				application: self::narrow(entity: $application, class: ApplicationInterface::class)
			)
		);
	}//end applicationDeleted()
}//end class
