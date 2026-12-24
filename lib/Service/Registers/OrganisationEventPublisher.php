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

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Event\OrganisationCreatedEvent;
use OCA\OpenRegister\Event\OrganisationDeletedEvent;
use OCA\OpenRegister\Event\OrganisationUpdatedEvent;
use OCP\AppFramework\Db\Entity;
use OCP\EventDispatcher\IEventDispatcher;

/**
 * Turns the mapper announcements of organisation entities into the lib/Event classes.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
 */
final class OrganisationEventPublisher {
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
	 * An organisation was created.
	 *
	 * @param Entity $organisation The stored organisation.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	public function organisationCreated(Entity $organisation): void {
		$this->dispatcher->dispatchTyped(
			new OrganisationCreatedEvent(organisation: self::narrow(entity: $organisation, class: Organisation::class))
		);
	}//end organisationCreated()

	/**
	 * An organisation was updated.
	 *
	 * @param Entity $newOrganisation The organisation as stored now.
	 * @param Entity $oldOrganisation The organisation as it was before the write.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	public function organisationUpdated(Entity $newOrganisation, Entity $oldOrganisation): void {
		$this->dispatcher->dispatchTyped(
			new OrganisationUpdatedEvent(
				newOrganisation: self::narrow(entity: $newOrganisation, class: Organisation::class),
				oldOrganisation: self::narrow(entity: $oldOrganisation, class: Organisation::class)
			)
		);
	}//end organisationUpdated()

	/**
	 * An organisation was deleted.
	 *
	 * @param Entity $organisation The deleted organisation.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	public function organisationDeleted(Entity $organisation): void {
		$this->dispatcher->dispatchTyped(
			new OrganisationDeletedEvent(organisation: self::narrow(entity: $organisation, class: Organisation::class))
		);
	}//end organisationDeleted()
}//end class
