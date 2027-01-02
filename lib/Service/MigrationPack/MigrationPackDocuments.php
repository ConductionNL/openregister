<?php

/**
 * OpenRegister Migration Pack Documents
 *
 * Validates, previews and imports a migration pack document.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\MigrationPack
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/migration-mapping-packs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\MigrationPack;

use OCA\OpenRegister\Db\MigrationPack;
use OCA\OpenRegister\Exception\InvalidPackDefinitionException;
use OCA\OpenRegister\Service\MigrationPackServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * What is done with a pack document as a whole rather than with a stored pack:
 * validate it, map sample rows through it, or import it over the stored packs.
 *
 * @spec openspec/specs/migration-mapping-packs/spec.md
 */
final class MigrationPackDocuments implements MigrationPackImportInterface {

	/**
	 * Constructor.
	 *
	 * @param MigrationPackServiceInterface $packs         The stored packs an import creates or updates.
	 * @param PackDefinitionValidator       $validator     Pack definition validator.
	 * @param MappingEngine                 $mappingEngine Applies a pack to source rows (preview).
	 */
	public function __construct(
		private readonly MigrationPackServiceInterface $packs,
		private readonly PackDefinitionValidator $validator,
		private readonly MappingEngine $mappingEngine,
	) {
	}//end __construct()

	/**
	 * Validate a pack definition without storing it.
	 *
	 * @param array<string, mixed> $definition The pack definition document.
	 *
	 * @return string[] The validation errors; empty when the definition is valid.
	 *
	 * @spec openspec/specs/migration-mapping-packs/spec.md#the-system-must-validate-migration-pack-definitions-structurally-before-storing-them
	 */
	public function validateDefinition(array $definition): array {
		return $this->validator->validate(definition: $definition);
	}//end validateDefinition()

	/**
	 * Map sample source rows through an unsaved pack definition.
	 *
	 * Runs the same MappingEngine::mapRow() an import runs, so an editor can
	 * show what a definition does before it is saved. Rows are numbered from 1
	 * in the order given. `skipRows` is not applied: those numbers refer to
	 * rows of a source file, not to positions in the sample.
	 *
	 * @param array<string, mixed> $definition The pack definition document.
	 * @param array<int, array<string, mixed>> $rows Sample source rows, column (or key) => value.
	 *
	 * @return list<array{rowNumber: int, data: array<string, mixed>, errors: list<array<string, mixed>>}>
	 *
	 * @throws InvalidPackDefinitionException When the definition is structurally invalid.
	 *
	 * @spec openspec/specs/migration-mapping-packs/spec.md#the-mapping-engine-must-apply-pack-transforms-per-row-and-never-leak-unresolved-references
	 */
	#[\Override]
	public function previewRows(array $definition, array $rows): array {
		$this->validator->assertValid(definition: $definition);

		$results = [];
		foreach (array_values($rows) as $index => $row) {
			$rowNumber = ($index + 1);
			$mapped = $this->mappingEngine->mapRow(pack: $definition, sourceRow: $row, rowNumber: $rowNumber);
			$results[] = [
				'rowNumber' => $rowNumber,
				'data' => $mapped['data'],
				'errors' => $mapped['errors'],
			];
		}

		return $results;
	}//end previewRows()

	/**
	 * Import a pack document from a JSON file (upload) — upserts by the
	 * document's own `id`, so re-importing an updated pack (e.g. shared from
	 * another instance) updates the existing row rather than colliding.
	 *
	 * The result says which of the two happened, decided by the write itself.
	 *
	 * @param array<string, mixed> $definition The decoded pack definition document.
	 * @param string|null $ownerUid The importing admin's uid.
	 *
	 * @return MigrationPackImportResult The stored pack, and whether it was created or replaced.
	 *
	 * @throws InvalidPackDefinitionException When the definition is structurally invalid.
	 *
	 * @spec openspec/specs/migration-mapping-packs/spec.md#requirement-pack-changes-must-be-limited-to-administrators-and-logged
	 */
	#[\Override]
	public function importDefinition(array $definition, ?string $ownerUid = null): MigrationPackImportResult {
		$this->validator->assertValid(definition: $definition);

		$existing = $this->packWithSlug(packSlug: (string)$definition['id']);
		if ($existing === null) {
			return new MigrationPackImportResult(
				pack: $this->packs->create(definition: $definition, ownerUid: $ownerUid),
				created: true
			);
		}

		return new MigrationPackImportResult(
			pack: $this->packs->update(id: $existing->getId(), definition: $definition),
			created: false
		);
	}//end importDefinition()

	/**
	 * The pack stored under a slug, or null when there is none.
	 *
	 * @param string $packSlug The pack document's own `id`.
	 *
	 * @return MigrationPack|null
	 */
	private function packWithSlug(string $packSlug): ?MigrationPack {
		try {
			return $this->packs->findByPackSlug(packSlug: $packSlug);
		} catch (DoesNotExistException $e) {
			return null;
		}
	}//end packWithSlug()
}//end class
