<?php

/**
 * OpenRegister Scope Report
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;

/**
 * Builds the scope entries the discovery endpoint answers with.
 *
 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-misc/tasks.md#task-5
 */
final class ScopeReport {
	/**
	 * The five canonical RBAC actions the spec defines.
	 *
	 * @var array<int, string>
	 */
	public const ACTIONS = ScopeActions::ACTIONS;

	/**
	 * Name the catalogue and the actions.
	 *
	 * @param ScopeCatalogue $catalogue The registers and schemas reported on.
	 * @param ScopeActions   $actions   What the caller holds on each schema.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-misc/tasks.md#task-5
	 */
	public function __construct(
		private readonly ScopeCatalogue $catalogue,
		private readonly ScopeActions $actions,
	) {
	}//end __construct()

	/**
	 * One schema by id, uuid or slug, or null when there is none.
	 *
	 * @param string $id The schema (id|uuid|slug).
	 *
	 * @return Schema|null The schema, or null.
	 *
	 * @spec openspec/changes/archive/2026-11-30-rbac-department-role-matrix/tasks.md
	 */
	public function schema(string $id): ?Schema {
		return $this->catalogue->schema(id: $id);
	}//end schema()

	/**
	 * Every (register, schema) pair the caller holds at least one action on.
	 *
	 * @param array{register: ?string, schema: ?string} $filters The register and schema filters (id|uuid|slug).
	 * @param ScopeCaller                               $caller  The caller probed.
	 *
	 * @return array<int, array<string, mixed>> The scope entries.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-misc/tasks.md#task-5
	 */
	public function scopes(array $filters, ScopeCaller $caller): array {
		$registers = $this->catalogue->registers(filter: $filters['register']);
		$schemas = $this->catalogue->schemas(
			filter: $filters['schema'],
			within: $this->catalogue->narrowedTo(filter: $filters['register'], registers: $registers)
		);

		$scopes = [];
		foreach ($registers as $register) {
			foreach ($schemas as $schema) {
				$scope = $this->scopeFor(register: $register, schema: $schema, caller: $caller);
				if ($scope !== null) {
					$scopes[] = $scope;
				}
			}
		}

		return $scopes;
	}//end scopes()

	/**
	 * The scope entry for one pair, or null when the schema is not in the register or nothing is held.
	 *
	 * `actions` keeps its shape, exactly: every feature gate in the fleet reads
	 * it as a list of strings, and provenance sits BESIDE it so none of them
	 * has to change.
	 *
	 * @param Register    $register The register.
	 * @param Schema      $schema   The schema.
	 * @param ScopeCaller $caller   The caller probed.
	 *
	 * @return array<string, mixed>|null The scope entry, or null.
	 */
	private function scopeFor(Register $register, Schema $schema, ScopeCaller $caller): ?array {
		if (in_array($schema->getId(), ($register->getSchemas() ?? []), false) === false) {
			return null;
		}

		$actions = $this->actions->forCaller(schema: $schema, caller: $caller);
		if ($actions === []) {
			return null;
		}

		return [
			'register' => $register->getSlug(),
			'schema' => $schema->getSlug(),
			'actions' => $actions,
			'provenance' => $this->actions->provenanceFor(schema: $schema, caller: $caller),
		];
	}//end scopeFor()
}//end class
