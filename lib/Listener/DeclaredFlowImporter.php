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
use OCA\OpenRegister\Db\Flow\FlowColumns;
use OCA\OpenRegister\Db\Flow\FlowSelection;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use Throwable;

/**
 * Creates or updates the stored flow for each declaration of a schema.
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */
class DeclaredFlowImporter {
	/**
	 * Constructor.
	 *
	 * @param FlowMapperInterface $flows The flow store.
	 * @param DeclaredFlowParts   $parts The factory, publisher, rights check and logger.
	 */
	public function __construct(
		private readonly FlowMapperInterface $flows,
		private readonly DeclaredFlowParts $parts,
	) {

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
			$this->parts->logger->warning(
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
		$run = $this->runFor(declaration: $declaration, schemaSlug: $schemaSlug);
		$existing = $this->findDeclared(run: $run);
		$flow = ($existing ?? $this->parts->factory->newFlow(run: $run));
		$stored = $this->parts->rights->documentOf(flow: $existing);
		$this->parts->factory->applyDeclaration(flow: $flow, declaration: $declaration);
		$this->parts->rights->assertMayAuthor(flow: $flow, stored: $stored);
		if ($existing === null) {
			$this->insertDeclared(flow: $flow, run: $run);
			return;
		}

		$this->flows->update($flow);
		$this->parts->publisher->publishShippedUpdate(flow: $flow);

	}//end upsert()

	/**
	 * What a declaration is about: its app, flow name and declaring schema.
	 *
	 * @param array<string, mixed> $declaration The declared flow.
	 * @param string $schemaSlug The declaring schema's slug.
	 *
	 * @return DeclaredFlowRun
	 */
	private function runFor(array $declaration, string $schemaSlug): DeclaredFlowRun {
		$run = new DeclaredFlowRun();
		$run->name = $this->parts->factory->declaredName(declaration: $declaration);
		$run->app = (string)($declaration['app'] ?? 'openregister');
		$run->schemaSlug = $schemaSlug;

		return $run;
	}//end runFor()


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
		$selection = new FlowSelection(columns: new FlowColumns(app: $run->app));
		foreach ($this->flows->findAllFlows(selection: $selection, query: new ListQuery(limit: 500)) as $candidate) {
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
		$this->parts->publisher->publishVersionOne(flow: $stored);
		$this->parts->logger->info(
			message: '[SchemaFlowImport] Imported declared flow "' . $run->name . '" for schema "' . $run->schemaSlug
				. '" (disabled until adopted).'
		);
	}//end insertDeclared()
}//end class
