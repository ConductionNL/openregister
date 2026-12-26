<?php

/**
 * BaseImportPassStarter: Reads the staged base and starts the pass: proposal, written schemas, the pass state.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

/**
 * Reads the staged base and starts the pass.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */
class BaseImportPassStarter {
	/**
	 * Constructor.
	 *
	 * @param BaseImportPlanner      $planner      Reads, proposes and orders the base.
	 * @param BaseImportSchemaWriter $schemaWriter Writes the register and schemas.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly BaseImportPlanner $planner,
		private readonly BaseImportSchemaWriter $schemaWriter,
	) {
	}//end __construct()

	/**
	 * Propose the schemas with the administrator's changes, write them, and start the pass over the base.
	 *
	 * @param BaseSet          $set    The base without its history tables.
	 * @param BaseStagedImport $staged The job (its overrides and policy) and the actor.
	 *
	 * @return BaseImportPass
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public function newPass(BaseSet $set, BaseStagedImport $staged): BaseImportPass {
		$parameters = $staged->parameters();
		$proposal   = $this->proposal(set: $set, overrides: (array) ($parameters['overrides'] ?? []));
		[$registerId, $schemaIds] = $this->schemaWriter->writeSchemas(proposal: $proposal);

		return new BaseImportPass(
			set: $set,
			proposal: $proposal,
			registerId: $registerId,
			schemaIds: $schemaIds,
			policy: (string) ($parameters['policy'] ?? ConflictPolicyNames::UPSERT),
			user: $staged->user
		);
	}//end newPass()

	/**
	 * The proposal for the base, with the administrator's changes.
	 *
	 * @param BaseSet              $set       The base without its history tables.
	 * @param array<string, mixed> $overrides The changes.
	 *
	 * @return array<string, mixed>
	 */
	private function proposal(BaseSet $set, array $overrides): array {
		return (new BaseProposalOverrides())->withOverrides(
			proposal: $this->planner->proposer()->propose(set: $set),
			overrides: $overrides
		);
	}//end proposal()

	/**
	 * Read the staged export, cut to TRIAL_ROWS rows per table for a trial.
	 *
	 * @param array<string, mixed> $parameters The job parameters.
	 * @param string               $path       The staged export.
	 *
	 * @return BaseSet
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public function readExport(array $parameters, string $path): BaseSet {
		$read = $this->planner->read(format: (string) $parameters['format'], filePath: $path);
		if (($parameters['trial'] ?? false) === true) {
			$read = $read->firstRows(limit: BaseImportRun::TRIAL_ROWS);
		}

		return $read;
	}//end readExport()
}//end class
