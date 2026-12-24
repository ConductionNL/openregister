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
use OCA\OpenRegister\Kernel\Contracts\FlowRunEnding;
use OCA\OpenRegister\Kernel\Contracts\RegisterInterface;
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
	 * Application, configuration and organisation events.
	 *
	 * @var AppEntityEventPublisher
	 */
	private readonly AppEntityEventPublisher $app;

	/**
	 * Register and schema events.
	 *
	 * @var RegisterSchemaEventPublisher
	 */
	private readonly RegisterSchemaEventPublisher $registerSchema;

	/**
	 * Source events.
	 *
	 * @var SourceEventPublisher
	 */
	private readonly SourceEventPublisher $source;

	/**
	 * Relation decision and flow run events.
	 *
	 * @var RecordEventPublisher
	 */
	private readonly RecordEventPublisher $record;

	/**
	 * Constructor.
	 *
	 * @param IEventDispatcher $dispatcher The dispatcher the events go to.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	public function __construct(IEventDispatcher $dispatcher) {
		$this->app            = new AppEntityEventPublisher(dispatcher: $dispatcher);
		$this->registerSchema = new RegisterSchemaEventPublisher(dispatcher: $dispatcher);
		$this->source         = new SourceEventPublisher(dispatcher: $dispatcher);
		$this->record         = new RecordEventPublisher(dispatcher: $dispatcher);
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
		$this->app->applicationCreated(application: $application);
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
		$this->app->applicationUpdated(newApplication: $newApplication, oldApplication: $oldApplication);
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
		$this->app->applicationDeleted(application: $application);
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
		$this->app->configurationCreated(configuration: $configuration);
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
		$this->app->configurationUpdated(newConfiguration: $newConfiguration, oldConfiguration: $oldConfiguration);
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
		$this->app->configurationDeleted(configuration: $configuration);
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
		$this->app->organisationCreated(organisation: $organisation);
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
		$this->app->organisationUpdated(newOrganisation: $newOrganisation, oldOrganisation: $oldOrganisation);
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
		$this->app->organisationDeleted(organisation: $organisation);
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
		$this->source->sourceCreated(source: $source);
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
		$this->source->sourceUpdated(newSource: $newSource, oldSource: $oldSource);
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
		$this->source->sourceDeleted(source: $source);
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
		$this->record->entityRelationDecisionUpdated(update: $update);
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
		$this->record->flowRunTerminal(ending: $ending);
	}//end flowRunTerminal()
}//end class
