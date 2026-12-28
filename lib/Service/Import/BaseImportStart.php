<?php

/**
 * BaseImportStart: the export a queued whole-base import reads, and the pass it starts.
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
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

/**
 * Reads the staged export of a queued whole-base import and starts its pass: the proposal with the administrator's
 * changes, written as a register and its schemas.
 *
 * Split out of BaseImportRun (phpmd CouplingBetweenObjects).
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
 */
final class BaseImportStart {

	/**
	 * Constructor.
	 *
	 * @param BaseImportPlanner $planner     Reads and proposes the base.
	 * @param BaseSchemaWrite   $schemaWrite Writes the register and the schemas.
	 */
	public function __construct(
		private readonly BaseImportPlanner $planner,
		private readonly BaseSchemaWrite $schemaWrite,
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
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
	 */
	public function pass(BaseSet $set, BaseStagedImport $staged): BaseImportPass {
		$parameters = $staged->parameters();
		$proposal   = $this->proposal(set: $set, overrides: (array) ($parameters['overrides'] ?? []));
		[$registerId, $schemaIds] = $this->schemaWrite->write(proposal: $proposal);

		return new BaseImportPass(
			set: $set,
			proposal: $proposal,
			registerId: $registerId,
			schemaIds: $schemaIds,
			policy: (string) ($parameters['policy'] ?? ConflictPolicyNames::UPSERT),
			user: $staged->user
		);
	}//end pass()

	/**
	 * The proposal for the base, with the administrator's changes.
	 *
	 * @param BaseSet              $set       The base without its history tables.
	 * @param array<string, mixed> $overrides The changes.
	 *
	 * @return array<string, mixed>
	 */
	private function proposal(BaseSet $set, array $overrides): array {
		return self::withOverrides(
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
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
	 */
	public function read(array $parameters, string $path): BaseSet {
		$read = $this->planner->read(format: (string) $parameters['format'], filePath: $path);
		if (($parameters['trial'] ?? false) === true) {
			$read = $read->firstRows(limit: BaseImportRun::TRIAL_ROWS);
		}

		return $read;
	}//end read()

	/**
	 * The proposal with the administrator's changes to register and schema titles and slugs.
	 *
	 * @param array<string, mixed> $proposal  The proposal.
	 * @param array<string, mixed> $overrides The changes.
	 *
	 * @return array<string, mixed>
	 */
	private static function withOverrides(array $proposal, array $overrides): array {
		$proposal['register'] = self::withTitleAndSlug(target: $proposal['register'], changes: (array) ($overrides['register'] ?? []));

		$renamed = [];
		foreach ($proposal['schemas'] as $table => $schema) {
			$changes = (array) ($overrides['schemas'][$table] ?? []);
			$proposal['schemas'][$table] = self::withTitleAndSlug(target: $schema, changes: $changes);
			$renamed[$schema['slug']]    = $proposal['schemas'][$table]['slug'];
		}

		// A renamed schema keeps the references other schemas make to it.
		return self::withRenamedReferences(proposal: $proposal, renamed: $renamed);
	}//end withOverrides()

	/**
	 * A register or schema proposal with the non-blank title and slug changes applied, trimmed.
	 *
	 * @param array<string, mixed> $target  The register or schema proposal.
	 * @param array<string, mixed> $changes The administrator's changes to it.
	 *
	 * @return array<string, mixed>
	 */
	private static function withTitleAndSlug(array $target, array $changes): array {
		foreach (['title', 'slug'] as $key) {
			$value = trim((string) ($changes[$key] ?? ''));
			if ($value !== '') {
				$target[$key] = $value;
			}
		}

		return $target;
	}//end withTitleAndSlug()

	/**
	 * The proposal with every `$ref` and `items.$ref` to a renamed schema pointing at its new slug.
	 *
	 * @param array<string, mixed>  $proposal The proposal.
	 * @param array<string, string> $renamed  Old schema slug to new.
	 *
	 * @return array<string, mixed>
	 */
	private static function withRenamedReferences(array $proposal, array $renamed): array {
		foreach ($proposal['schemas'] as $table => $schema) {
			foreach ($schema['properties'] as $property => $definition) {
				if (isset($definition['$ref']) === true) {
					$proposal['schemas'][$table]['properties'][$property]['$ref'] = ($renamed[$definition['$ref']] ?? $definition['$ref']);
				}

				if (isset($definition['items']['$ref']) === true) {
					$target = $definition['items']['$ref'];
					$proposal['schemas'][$table]['properties'][$property]['items']['$ref'] = ($renamed[$target] ?? $target);
				}
			}
		}

		return $proposal;
	}//end withRenamedReferences()
}//end class
