<?php

/**
 * OpenRegister SharedSchemaPlanner
 *
 * Plans one shared schema: its owner and, per other register, the split onto its own schema entity.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SharedSchema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\SharedSchema;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\SharedSchemaPlanRun;
use OCA\OpenRegister\Service\SharedSchemaUse;
use Throwable;

/**
 * The dry-run plan entry of one shared schema entity.
 *
 * @spec openspec/changes/archive/2026-10-30-dedupe-shared-schemas/proposal.md
 */
final class SharedSchemaPlanner {

	/**
	 * Constructor.
	 *
	 * @param SharedSchemaStore     $store     The database connection, the register and schema mappers and the table migrator
	 * @param SharedSchemaOwnership $ownership The import handler, the configuration locator and the attribution rules
	 */
	public function __construct(
		private readonly SharedSchemaStore $store,
		private readonly SharedSchemaOwnership $ownership,
	) {
	}//end __construct()

	/**
	 * Plan one shared schema: its owner verdict and the split for every other register.
	 *
	 * @param SharedSchemaPlanRun $run The registers and owner overrides of this inspection.
	 * @param SharedSchemaUse     $use The schema and the registers sharing it.
	 *
	 * @return array<string, mixed>|null The plan entry, or null when the schema id dangles.
	 *
	 * @spec openspec/changes/archive/2026-10-30-dedupe-shared-schemas/proposal.md
	 */
	public function plan(SharedSchemaPlanRun $run, SharedSchemaUse $use): ?array {
		$entity = $this->findSchema(schemaId: $use->schemaId);
		if ($entity === null) {
			return null;
		}

		$scope               = self::scopeOf(run: $run, use: $use);
		$scope['candidates'] = self::bySlug(configured: $this->configuredSchemas(run: $run, use: $use), slug: strtolower((string)$entity->getSlug()));
		$scope['content']    = $entity->jsonSerialize();

		return $this->planEntry(entity: $entity, scope: $scope);
	}//end plan()

	/**
	 * The schema id, its registers, every register and the --keep overrides a plan entry reads.
	 *
	 * @param SharedSchemaPlanRun $run The registers and the overrides.
	 * @param SharedSchemaUse     $use The shared schema id and the registers referencing it.
	 *
	 * @return array<string, mixed>
	 */
	private static function scopeOf(SharedSchemaPlanRun $run, SharedSchemaUse $use): array {
		return [
			'schemaId'    => $use->schemaId,
			'registerIds' => $use->registerIds,
			'registers'   => $run->registers,
			'keep'        => $run->keep,
		];
	}//end scopeOf()

	/**
	 * Per register, its own configured definition of the shared schema's slug, or null.
	 *
	 * @param array<int, array<string, mixed>> $configured The configured schemas per register, by slug.
	 * @param string                           $slug       The shared schema's slug, lowercased.
	 *
	 * @return array<int, mixed>
	 */
	private static function bySlug(array $configured, string $slug): array {
		return array_map(static fn (array $schemas) => ($schemas[$slug] ?? null), $configured);
	}//end bySlug()

	/**
	 * Load a schema by id, or null when it no longer exists.
	 *
	 * @param int $schemaId The schema id.
	 *
	 * @return Schema|null The schema, or null for a dangling id.
	 */
	private function findSchema(int $schemaId): ?Schema {
		try {
			return $this->store->schemaMapper->find(id: $schemaId, _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			// A dangling id is `relink-schemas` territory, not a sharing problem.
			unset($e);
			return null;
		}
	}//end findSchema()

	/**
	 * Build one plan entry from the schema and its planning scope.
	 *
	 * @param Schema               $entity The shared schema entity.
	 * @param array<string, mixed> $scope  The schema id, registers, overrides, candidates and content.
	 *
	 * @return array<string, mixed> The plan entry.
	 */
	private function planEntry(Schema $entity, array $scope): array {
		$schemaId = $scope['schemaId'];
		$verdict  = $this->ownership->attribution->classify(candidates: $scope['candidates'], entity: $scope['content']);
		$owner    = $this->ownerOf(verdict: $verdict, scope: $scope);

		$shared = ['schemaId' => $schemaId, 'owner' => $owner['owner'], 'candidates' => $scope['candidates'], 'content' => $scope['content']];

		return [
			'schemaId'    => $schemaId,
			'schemaSlug'  => (string)$entity->getSlug(),
			'registerIds' => $scope['registerIds'],
			'status'      => $verdict['status'],
			'matches'     => $verdict['matches'],
			'owner'       => $owner['owner'],
			'ownerSource' => $owner['source'],
			'splits'      => $this->planSplits(shared: $shared, registers: $scope['registers']),
		];
	}//end planEntry()

	/**
	 * The owner the attribution resolves from the verdict and the --keep overrides.
	 *
	 * @param array<string, mixed> $verdict The classification.
	 * @param array<string, mixed> $scope   The schema id, its registers and the overrides.
	 *
	 * @return array{owner: int|null, source: string}
	 */
	private function ownerOf(array $verdict, array $scope): array {
		return $this->ownership->attribution->resolveOwner(
			verdict: $verdict,
			candidates: new OwnerCandidates(schemaId: $scope['schemaId'], registerIds: $scope['registerIds'], keep: $scope['keep'])
		);
	}//end ownerOf()

	/**
	 * Each sharing register's configured schemas, keyed by slug; empty for a register that is gone.
	 *
	 * @param SharedSchemaPlanRun $run The registers of this inspection.
	 * @param SharedSchemaUse     $use The registers sharing the schema.
	 *
	 * @return array<int, array<string, mixed>> Configured schemas per register id.
	 */
	private function configuredSchemas(SharedSchemaPlanRun $run, SharedSchemaUse $use): array {
		$configured = [];
		foreach ($use->registerIds as $registerId) {
			$register = ($run->registers[$registerId] ?? null);
			$configured[$registerId] = [];
			if ($register !== null) {
				$configured[$registerId] = $this->ownership->locator->schemasFor(register: $register);
			}
		}

		return $configured;
	}//end configuredSchemas()

	/**
	 * Plan the split for every register other than the owner.
	 *
	 * @param array<string, mixed> $shared    The schema id, owner, candidates and content.
	 * @param array<int, Register> $registers Every register, keyed by id.
	 *
	 * @return array<int, array<string, mixed>> The planned splits per register id.
	 */
	private function planSplits(array $shared, array $registers): array {
		$splits = [];
		foreach (array_keys($shared['candidates']) as $registerId) {
			$register = ($registers[$registerId] ?? null);
			if ($registerId === $shared['owner'] || $register === null) {
				continue;
			}

			$splits[$registerId] = $this->planSplit(register: $register, shared: $shared);
		}

		return $splits;
	}//end planSplits()

	/**
	 * Plan the split of one register: which path, which table and what it moves.
	 *
	 * @param Register             $register The register to split off.
	 * @param array<string, mixed> $shared   The schema id, owner, candidates and content.
	 *
	 * @return array<string, mixed> The planned split.
	 */
	private function planSplit(Register $register, array $shared): array {
		$registerId = (int)$register->getId();
		$definition = $shared['candidates'][$registerId];
		$bare       = $this->store->migrator->tableNameFor(registerId: $registerId, schemaId: $shared['schemaId']);
		$columns    = new SplitTableColumns(table: $bare, definition: $definition, content: $shared['content']);

		return [
			'registerSlug' => (string)$register->getSlug(),
			'application'  => $register->getApplication(),
			'path'         => $this->splitPath(definition: $definition),
			'definition'   => $definition,
			'table'        => $bare,
			'rows'         => $this->store->migrator->countRows(table: $bare),
			'unmapped'     => $this->store->migrator->planUnmapped(split: $columns),
		];
	}//end planSplit()

	/**
	 * The create path a split takes: from the configuration, or a clone when there is none.
	 *
	 * @param mixed $definition The register's configured definition, or null.
	 *
	 * @return string `configuration` or `clone`.
	 */
	private function splitPath(mixed $definition): string {
		if ($definition === null) {
			return 'clone';
		}

		return 'configuration';
	}//end splitPath()
}//end class
