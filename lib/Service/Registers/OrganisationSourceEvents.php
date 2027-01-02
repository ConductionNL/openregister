<?php

/**
 * OrganisationSourceEvents: dispatches the organisation and source events.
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
use OCA\OpenRegister\Event\SourceCreatedEvent;
use OCA\OpenRegister\Event\SourceDeletedEvent;
use OCA\OpenRegister\Event\SourceUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\SourceInterface;
use OCA\OpenRegister\Kernel\Contracts\EntityEvents\OrganisationEventsInterface;
use OCA\OpenRegister\Kernel\Contracts\EntityEvents\SourceEventsInterface;
use OCP\AppFramework\Db\Entity;
use OCP\EventDispatcher\IEventDispatcher;

/**
 * The organisation and source events the mappers announce.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
 */
final class OrganisationSourceEvents implements OrganisationEventsInterface, SourceEventsInterface {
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
	 * An organisation was created.
	 *
	 * @param Entity $organisation The stored organisation.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	#[\Override]
	public function organisationCreated(Entity $organisation): void {
		$this->dispatcher->dispatchTyped(
			new OrganisationCreatedEvent(organisation: $this->narrowing->narrow(entity: $organisation, class: Organisation::class))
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
	#[\Override]
	public function organisationUpdated(Entity $newOrganisation, Entity $oldOrganisation): void {
		$this->dispatcher->dispatchTyped(
			new OrganisationUpdatedEvent(
				newOrganisation: $this->narrowing->narrow(entity: $newOrganisation, class: Organisation::class),
				oldOrganisation: $this->narrowing->narrow(entity: $oldOrganisation, class: Organisation::class)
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
	#[\Override]
	public function organisationDeleted(Entity $organisation): void {
		$this->dispatcher->dispatchTyped(
			new OrganisationDeletedEvent(organisation: $this->narrowing->narrow(entity: $organisation, class: Organisation::class))
		);
	}//end organisationDeleted()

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
		$this->dispatcher->dispatchTyped(
			new SourceCreatedEvent(source: $this->narrowing->narrow(entity: $source, class: SourceInterface::class))
		);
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
				newSource: $this->narrowing->narrow(entity: $newSource, class: SourceInterface::class),
				oldSource: $this->narrowing->narrow(entity: $oldSource, class: SourceInterface::class)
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
		$this->dispatcher->dispatchTyped(
			new SourceDeletedEvent(source: $this->narrowing->narrow(entity: $source, class: SourceInterface::class))
		);
	}//end sourceDeleted()
}//end class
