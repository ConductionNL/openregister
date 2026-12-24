<?php

/**
 * Materialises a schema's declared flows into the flow store.
 *
 * `x-openregister-flows` is how an app SHIPS a flow in its register file, the
 * same way it ships a lifecycle or a notification (ADR-031). Every other
 * `x-openregister-*` extension is read from the schema at runtime, so declaring
 * it is enough. Flows are different: they live in their own table, because that
 * is what gives them run history, retention, oversight and a builder. So a
 * declaration has to be IMPORTED rather than merely read.
 *
 * Importing on schema save — rather than only on register import — means a flow
 * declared by an app and a flow authored in the builder end up in exactly the
 * same place, and a register re-import updates rather than duplicates.
 *
 * A declared flow arrives DISABLED and OWNERLESS. A schema save is not a person
 * volunteering to run a graph as themselves: the acting user may be an admin
 * doing an upgrade, and a flow's owner is the identity its runs execute as.
 * Adopting a flow is a deliberate act, so it is stored, visible and inert until
 * somebody makes it theirs.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Event\SchemaCreatedEvent;
use OCA\OpenRegister\Event\SchemaUpdatedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Imports `x-openregister-flows` declarations into the flow store.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */
class SchemaFlowImportListener implements IEventListener, SchemaFlowImportListenerInterface {
	/**
	 * The configuration key carrying declared flows.
	 *
	 * @var string
	 */
	public const ANNOTATION_KEY = 'x-openregister-flows';

	/**
	 * Imports each declaration.
	 *
	 * @var DeclaredFlowImporter
	 */
	private readonly DeclaredFlowImporter $importer;

	/**
	 * Constructor.
	 *
	 * @param FlowMapperInterface $flows The flow store.
	 * @param LoggerInterface $logger Records what was imported, and what could not be.
	 * @param ContainerInterface|null $container Resolves the organisation a declared flow
	 *                                           belongs to. Nullable and LAST so adding it
	 *                                           shifts no positional caller; absent, the
	 *                                           flow still imports but stays unlisted,
	 *                                           which is logged rather than silent.
	 */
	public function __construct(
		FlowMapperInterface $flows,
		LoggerInterface $logger,
		?ContainerInterface $container = null,
	) {
		$this->importer = new DeclaredFlowImporter(
			flows: $flows,
			parts: new DeclaredFlowParts(logger: $logger, container: $container)
		);

	}//end __construct()

	/**
	 * Import on schema create and update.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	#[\Override]
	public function handle(Event $event): void {
		$schema = null;
		if ($event instanceof SchemaCreatedEvent) {
			$schema = $event->getSchema();
		}

		if ($event instanceof SchemaUpdatedEvent) {
			$schema = $event->getNewSchema();
		}

		if ($schema === null) {
			return;
		}

		$this->importFor(schema: $schema);

	}//end handle()

	/**
	 * Import every flow this schema declares.
	 *
	 * A declaration that fails is logged and SKIPPED rather than aborting the
	 * rest: a schema save must not fail because one of its flows is malformed,
	 * and one bad flow must not stop its siblings from arriving.
	 *
	 * @param Schema $schema The schema that was saved.
	 *
	 * @return void
	 *
	 * Public so the configuration import can run it for a schema whose save
	 * changed nothing, and so fired no SchemaUpdatedEvent: a shipped flow an
	 * administrator deleted, or one declared before this importer existed,
	 * still arrives on the next import.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-an-import-of-an-unchanged-schema-still-installs-what-it-declares
	 */
	#[\Override]
	public function importFor(Schema $schema): void {
		$declared = (($schema->getConfiguration() ?? [])[self::ANNOTATION_KEY] ?? null);
		if (is_array($declared) === false || $declared === []) {
			return;
		}

		$this->importer->importAll(declared: $declared, schemaSlug: (string)$schema->getSlug());

	}//end importFor()
}//end class
