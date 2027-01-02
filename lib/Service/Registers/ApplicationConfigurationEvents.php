<?php

/**
 * ApplicationConfigurationEvents: dispatches the application and configuration events.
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
use OCA\OpenRegister\Event\ConfigurationCreatedEvent;
use OCA\OpenRegister\Event\ConfigurationDeletedEvent;
use OCA\OpenRegister\Event\ConfigurationUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\ApplicationInterface;
use OCA\OpenRegister\Kernel\Contracts\ConfigurationInterface;
use OCA\OpenRegister\Kernel\Contracts\EntityEvents\ApplicationEventsInterface;
use OCA\OpenRegister\Kernel\Contracts\EntityEvents\ConfigurationEventsInterface;
use OCP\AppFramework\Db\Entity;
use OCP\EventDispatcher\IEventDispatcher;

/**
 * The application and configuration events the mappers announce.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
 */
final class ApplicationConfigurationEvents implements ApplicationEventsInterface, ConfigurationEventsInterface {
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
		$this->dispatcher->dispatchTyped(
			new ApplicationCreatedEvent(application: $this->narrowing->narrow(entity: $application, class: ApplicationInterface::class))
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
	#[\Override]
	public function applicationUpdated(Entity $newApplication, Entity $oldApplication): void {
		$this->dispatcher->dispatchTyped(
			new ApplicationUpdatedEvent(
				newApplication: $this->narrowing->narrow(entity: $newApplication, class: ApplicationInterface::class),
				oldApplication: $this->narrowing->narrow(entity: $oldApplication, class: ApplicationInterface::class)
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
	#[\Override]
	public function applicationDeleted(Entity $application): void {
		$this->dispatcher->dispatchTyped(
			new ApplicationDeletedEvent(application: $this->narrowing->narrow(entity: $application, class: ApplicationInterface::class))
		);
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
		$this->dispatcher->dispatchTyped(
			new ConfigurationCreatedEvent(configuration: $this->narrowing->narrow(entity: $configuration, class: ConfigurationInterface::class))
		);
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
		$this->dispatcher->dispatchTyped(
			new ConfigurationUpdatedEvent(
				newConfiguration: $this->narrowing->narrow(entity: $newConfiguration, class: ConfigurationInterface::class),
				oldConfiguration: $this->narrowing->narrow(entity: $oldConfiguration, class: ConfigurationInterface::class)
			)
		);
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
		$this->dispatcher->dispatchTyped(
			new ConfigurationDeletedEvent(configuration: $this->narrowing->narrow(entity: $configuration, class: ConfigurationInterface::class))
		);
	}//end configurationDeleted()
}//end class
