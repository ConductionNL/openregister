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

use OCA\OpenRegister\Kernel\Contracts\EntityEvents\AppEntityEventsInterface;
use OCP\AppFramework\Db\Entity;
use OCP\EventDispatcher\IEventDispatcher;

/**
 * Turns the mapper announcements of application, configuration and organisation entities into the lib/Event classes.
 *
 * One event per call, built with the arguments the mapper passed (ADR-013 Rule 4).
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
 */
final class AppEntityEventPublisher implements AppEntityEventsInterface {
	/**
	 * Application events.
	 *
	 * @var ApplicationEventPublisher
	 */
	private readonly ApplicationEventPublisher $application;

	/**
	 * Configuration events.
	 *
	 * @var ConfigurationEventPublisher
	 */
	private readonly ConfigurationEventPublisher $configuration;

	/**
	 * Organisation events.
	 *
	 * @var OrganisationEventPublisher
	 */
	private readonly OrganisationEventPublisher $organisation;

	/**
	 * Constructor.
	 *
	 * @param IEventDispatcher $dispatcher The dispatcher the events go to.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	public function __construct(IEventDispatcher $dispatcher) {
		$this->application = new ApplicationEventPublisher(dispatcher: $dispatcher);
		$this->configuration = new ConfigurationEventPublisher(dispatcher: $dispatcher);
		$this->organisation = new OrganisationEventPublisher(dispatcher: $dispatcher);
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
	#[\Override]
	public function applicationCreated(Entity $application): void {
		$this->application->applicationCreated(application: $application);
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
	#[\Override]
	public function applicationUpdated(Entity $newApplication, Entity $oldApplication): void {
		$this->application->applicationUpdated(newApplication: $newApplication, oldApplication: $oldApplication);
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
	#[\Override]
	public function applicationDeleted(Entity $application): void {
		$this->application->applicationDeleted(application: $application);
	}//end applicationDeleted()

	/**
	 * A configuration was created.
	 *
	 * @param Entity $configuration The stored configuration.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	#[\Override]
	public function configurationCreated(Entity $configuration): void {
		$this->configuration->configurationCreated(configuration: $configuration);
	}//end configurationCreated()

	/**
	 * A configuration was updated.
	 *
	 * @param Entity $newConfiguration The configuration as stored now.
	 * @param Entity $oldConfiguration The configuration as it was before the write.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	#[\Override]
	public function configurationUpdated(Entity $newConfiguration, Entity $oldConfiguration): void {
		$this->configuration->configurationUpdated(newConfiguration: $newConfiguration, oldConfiguration: $oldConfiguration);
	}//end configurationUpdated()

	/**
	 * A configuration was deleted.
	 *
	 * @param Entity $configuration The deleted configuration.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	#[\Override]
	public function configurationDeleted(Entity $configuration): void {
		$this->configuration->configurationDeleted(configuration: $configuration);
	}//end configurationDeleted()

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
		$this->organisation->organisationCreated(organisation: $organisation);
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
		$this->organisation->organisationUpdated(newOrganisation: $newOrganisation, oldOrganisation: $oldOrganisation);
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
		$this->organisation->organisationDeleted(organisation: $organisation);
	}//end organisationDeleted()
}//end class
