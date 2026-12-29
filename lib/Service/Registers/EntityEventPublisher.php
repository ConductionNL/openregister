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

use OCA\OpenRegister\Kernel\Contracts\EntityEventsInterface;
use OCA\OpenRegister\Kernel\Contracts\RegisterInterface;
use OCA\OpenRegister\Kernel\Contracts\FlowRunEnding;
use OCA\OpenRegister\Kernel\Contracts\RelationDecisionUpdate;
use OCA\OpenRegister\Kernel\Contracts\SchemaInterface;
use OCP\AppFramework\Db\Entity;
use OCP\EventDispatcher\IEventDispatcher;

/**
 * Turns each announcement of a mapper into the lib/Event class it dispatched itself before.
 *
 * One event per call, built with the same arguments the mapper passed, so listeners see the
 * same class, order and payload (ADR-013 Rule 4).
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
 */
final class EntityEventPublisher implements EntityEventsInterface {

	/**
	 * The application and configuration events the mappers announce.
	 *
	 * @var ApplicationConfigurationEvents
	 */
	private readonly ApplicationConfigurationEvents $appConfigEvents;

	/**
	 * The organisation and source events the mappers announce.
	 *
	 * @var OrganisationSourceEvents
	 */
	private readonly OrganisationSourceEvents $organisationSource;

	/**
	 * The register and schema events the mappers announce.
	 *
	 * @var RegisterSchemaEvents
	 */
	private readonly RegisterSchemaEvents $registerSchema;

	/**
	 * The relation-decision and terminal flow-run events.
	 *
	 * @var RelationFlowEvents
	 */
	private readonly RelationFlowEvents $relationFlow;

	/**
	 * Constructor.
	 *
	 * @param IEventDispatcher $dispatcher The dispatcher the events go to.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	public function __construct(
		IEventDispatcher $dispatcher,
	) {
		$this->appConfigEvents          = new ApplicationConfigurationEvents(dispatcher: $dispatcher);
		$this->organisationSource       = new OrganisationSourceEvents(dispatcher: $dispatcher);
		$this->registerSchema           = new RegisterSchemaEvents(dispatcher: $dispatcher);
		$this->relationFlow             = new RelationFlowEvents(dispatcher: $dispatcher);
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
		$this->appConfigEvents->applicationCreated(application: $application);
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
		$this->appConfigEvents->applicationUpdated(newApplication: $newApplication, oldApplication: $oldApplication);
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
		$this->appConfigEvents->applicationDeleted(application: $application);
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
		$this->appConfigEvents->configurationCreated(configuration: $configuration);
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
		$this->appConfigEvents->configurationUpdated(newConfiguration: $newConfiguration, oldConfiguration: $oldConfiguration);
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
		$this->appConfigEvents->configurationDeleted(configuration: $configuration);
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
		$this->organisationSource->organisationCreated(organisation: $organisation);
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
		$this->organisationSource->organisationUpdated(newOrganisation: $newOrganisation, oldOrganisation: $oldOrganisation);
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
		$this->organisationSource->organisationDeleted(organisation: $organisation);
	}//end organisationDeleted()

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
		$this->registerSchema->registerCreated(register: $register);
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
		$this->registerSchema->registerUpdated(newRegister: $newRegister, oldRegister: $oldRegister);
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
		$this->registerSchema->registerDeleted(register: $register);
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
		$this->registerSchema->schemaCreated(schema: $schema);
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
		$this->registerSchema->schemaUpdated(newSchema: $newSchema, oldSchema: $oldSchema);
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
		$this->registerSchema->schemaDeleted(schema: $schema);
	}//end schemaDeleted()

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
		$this->organisationSource->sourceCreated(source: $source);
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
		$this->organisationSource->sourceUpdated(newSource: $newSource, oldSource: $oldSource);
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
		$this->organisationSource->sourceDeleted(source: $source);
	}//end sourceDeleted()

	/**
	 * The decision metadata of an entity relation was updated.
	 *
	 * @param RelationDecisionUpdate $update The relation as stored now, only the fields that changed,
	 *                                       and the user who decided (null for a system write).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	#[\Override]
	public function entityRelationDecisionUpdated(RelationDecisionUpdate $update): void {
		$this->relationFlow->entityRelationDecisionUpdated(update: $update);
	}//end entityRelationDecisionUpdated()

	/**
	 * A flow run reached a terminal status.
	 *
	 * @param FlowRunEnding $ending The run's uuid, terminal status and failed-write count.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	#[\Override]
	public function flowRunTerminal(FlowRunEnding $ending): void {
		$this->relationFlow->flowRunTerminal(ending: $ending);
	}//end flowRunTerminal()
}//end class
