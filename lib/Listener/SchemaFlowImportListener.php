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

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Event\SchemaCreatedEvent;
use OCA\OpenRegister\Event\SchemaUpdatedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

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
	 * Shapes the stored flow for a declaration.
	 *
	 * @var DeclaredFlowDraft
	 */
	private readonly DeclaredFlowDraft $draft;

	/**
	 * The node-rights guard, flow publishing and tenancy, resolved through the container.
	 *
	 * @var DeclaredFlowServices
	 */
	private readonly DeclaredFlowServices $services;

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
		private readonly FlowMapperInterface $flows,
		private readonly LoggerInterface $logger,
		?ContainerInterface $container = null,
	) {
		$this->draft = new DeclaredFlowDraft(flows: $flows);
		$this->services = new DeclaredFlowServices(container: $container, logger: $logger);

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

		$schemaSlug = (string)$schema->getSlug();
		foreach (array_filter($declared, 'is_array') as $declaration) {
			$this->importOne(declaration: $declaration, schemaSlug: $schemaSlug);
		}

	}//end importFor()

	/**
	 * Import one declaration; a failure is logged and the declaration skipped.
	 *
	 * @param array<string, mixed> $declaration The declared flow.
	 * @param string $schemaSlug The declaring schema's slug.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	private function importOne(array $declaration, string $schemaSlug): void {
		try {
			$this->upsert(declaration: $declaration, schemaSlug: $schemaSlug);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[SchemaFlowImport] Could not import a declared flow on schema "'
					. $schemaSlug . '": ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}
	}//end importOne()

	/**
	 * Create or update the stored flow for one declaration.
	 *
	 * Identity is (app, name, trigger schema). A register re-import must UPDATE
	 * the flow it shipped last time rather than adding a second copy — the
	 * declaration has no uuid to match on, because the app author does not mint
	 * one and two instances importing the same register must not collide on it.
	 *
	 * `enabled` and `owner` are NOT taken from the declaration on update, so an
	 * app upgrade cannot silently re-enable a flow an administrator switched
	 * off, nor re-point whose identity it runs as.
	 *
	 * @param array<string, mixed> $declaration The declared flow.
	 * @param string $schemaSlug The declaring schema's slug.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	private function upsert(array $declaration, string $schemaSlug): void {
		$run = $this->draft->runFor(declaration: $declaration, schemaSlug: $schemaSlug);
		$existing = $this->draft->findDeclared(run: $run);
		$flow = ($existing ?? $this->draft->newFlow(run: $run, organisation: $this->services->organisation()));
		$stored = null;
		if ($existing !== null) {
			$stored = self::documentOf(flow: $existing);
		}

		$this->draft->applyDeclaration(flow: $flow, declaration: $declaration);

		// A schema's manage groups may save its configuration, so a declared
		// graph is held to the same node rights as one saved through the flow
		// editor. An unchanged graph re-imports as before; a refusal skips this
		// declaration (importOne() logs it).
		$document = self::documentOf(flow: $flow);
		if ($stored === null || json_encode($stored) !== json_encode($document)) {
			$this->services->assertMayAuthor(document: $document, stored: $stored);
		}

		if ($existing === null) {
			$this->insertDeclared(flow: $flow);
			return;
		}

		$this->flows->update($flow);
		$this->services->publishShippedUpdate(flow: $flow);

	}//end upsert()

	/**
	 * A flow's graph as a document.
	 *
	 * @param Flow $flow The flow.
	 *
	 * @return array{nodes: array, edges: array}
	 */
	private static function documentOf(Flow $flow): array {
		return ['nodes' => ($flow->getNodes() ?? []), 'edges' => ($flow->getEdges() ?? [])];
	}//end documentOf()

	/**
	 * Store a first-imported flow, publish its version 1 and say so.
	 *
	 * @param Flow $flow The new flow.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	private function insertDeclared(Flow $flow): void {
		$stored = $this->flows->insert($flow);
		$this->services->publishVersionOne(flow: $stored);
		$this->logger->info(
			message: '[SchemaFlowImport] Imported declared flow "' . $flow->getName() . '" for schema "'
				. $flow->getTriggerSchema() . '" (disabled until adopted).'
		);
	}//end insertDeclared()
}//end class
