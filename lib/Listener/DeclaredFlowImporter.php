<?php

/**
 * Imports the declared flows of one schema.
 *
 * A declaration that fails is logged and skipped.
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
use OCA\OpenRegister\Db\Flow\FlowSelection;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Flow\FlowNodeRightsGuardInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Creates or updates the stored flow for each declaration of a schema.
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */
class DeclaredFlowImporter {
	/**
	 * Builds the flow entity.
	 *
	 * @var DeclaredFlowFactory
	 */
	private readonly DeclaredFlowFactory $factory;

	/**
	 * Publishes the flow versions.
	 *
	 * @var DeclaredFlowPublisher
	 */
	private readonly DeclaredFlowPublisher $publisher;

	/**
	 * Constructor.
	 *
	 * @param FlowMapperInterface     $flows     The flow store.
	 * @param LoggerInterface         $logger    Records what was imported, and what could not be.
	 * @param ContainerInterface|null $container Resolves the organisation, version service and rights guard.
	 */
	public function __construct(
		private readonly FlowMapperInterface $flows,
		private readonly LoggerInterface $logger,
		private readonly ?ContainerInterface $container = null,
	) {
		$this->factory = new DeclaredFlowFactory(logger: $logger, container: $container);
		$this->publisher = new DeclaredFlowPublisher(logger: $logger, container: $container);

	}//end __construct()

	/**
	 * Import every declaration; a failing one is logged and skipped, never aborting its siblings.
	 *
	 * @param array<int|string, mixed> $declared   The declared flows.
	 * @param string                   $schemaSlug The declaring schema's slug.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	public function importAll(array $declared, string $schemaSlug): void {
		foreach (array_filter($declared, 'is_array') as $declaration) {
			$this->importOne(declaration: $declaration, schemaSlug: $schemaSlug);
		}

	}//end importAll()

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
		$run = new DeclaredFlowRun();
		$run->name = $this->factory->declaredName(declaration: $declaration);
		$run->app = (string)($declaration['app'] ?? 'openregister');
		$run->schemaSlug = $schemaSlug;
		$existing = $this->findDeclared(run: $run);
		$flow = ($existing ?? $this->factory->newFlow(run: $run));
		$stored = null;
		if ($existing !== null) {
			$stored = self::documentOf(flow: $existing);
		}

		$this->factory->applyDeclaration(flow: $flow, declaration: $declaration);

		// A schema's manage groups may save its configuration, so a declared
		// graph is held to the same node rights as one saved through the flow
		// editor. An unchanged graph re-imports as before; a refusal skips this
		// declaration (importOne() logs it).
		$document = self::documentOf(flow: $flow);
		if ($stored === null || json_encode($stored) !== json_encode($document)) {
			$this->assertMayAuthor(document: $document, stored: $stored);
		}

		if ($existing === null) {
			$this->insertDeclared(flow: $flow, run: $run);
			return;
		}

		$this->flows->update($flow);
		$this->publisher->publishShippedUpdate(flow: $flow);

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
	 * Refuse unless whoever saved the schema may author every step of the new and the stored graph.
	 *
	 * Install, `occ` and cron imports run without a user and count as the app
	 * itself (see FlowNodeRightsGuard::assertCallerMayAuthor()). Without a guard
	 * to ask, only that command-line work passes.
	 *
	 * @param array<string, mixed>      $document The declared graph.
	 * @param array<string, mixed>|null $stored   The stored graph, or null on a first import.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the graph may not be stored.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-with-a-restricted-step-is-saved-only-by-someone-who-holds-its-right
	 */
	private function assertMayAuthor(array $document, ?array $stored): void {
		$guard = null;
		if ($this->container !== null) {
			try {
				$guard = $this->container->get(FlowNodeRightsGuardInterface::class);
			} catch (Throwable $e) {
				$guard = null;
			}
		}

		if ($guard instanceof FlowNodeRightsGuardInterface) {
			$guard->assertCallerMayAuthor(document: $document, stored: $stored);
			return;
		}

		if (PHP_SAPI !== 'cli') {
			throw new RuntimeException('the steps of this flow cannot be checked against the node rights');
		}
	}//end assertMayAuthor()

	/**
	 * The stored flow this declaration shipped last time: same app, name and trigger schema.
	 *
	 * @param DeclaredFlowRun $run The declaring app, flow name and declaring schema's slug.
	 *
	 * @return Flow|null The flow, or null on a first import.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	private function findDeclared(DeclaredFlowRun $run): ?Flow {
		foreach ($this->flows->findAllFlows(selection: new FlowSelection(app: $run->app), query: new ListQuery(limit: 500)) as $candidate) {
			if ($candidate->getName() === $run->name && (string)$candidate->getTriggerSchema() === $run->schemaSlug) {
				return $candidate;
			}
		}

		return null;
	}//end findDeclared()

	/**
	 * Store a first-imported flow, publish its version 1 and say so.
	 *
	 * @param Flow            $flow The new flow.
	 * @param DeclaredFlowRun $run  The flow name and declaring schema's slug.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	private function insertDeclared(Flow $flow, DeclaredFlowRun $run): void {
		$stored = $this->flows->insert($flow);
		$this->publisher->publishVersionOne(flow: $stored);
		$this->logger->info(
			message: '[SchemaFlowImport] Imported declared flow "' . $run->name . '" for schema "' . $run->schemaSlug
				. '" (disabled until adopted).'
		);
	}//end insertDeclared()
}//end class
