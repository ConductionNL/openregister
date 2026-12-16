<?php

/**
 * MigrationPackImportInterface: one role of MigrationPackServiceInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Service\MigrationPack
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\MigrationPack;

use OCA\OpenRegister\Exception\InvalidPackDefinitionException;

/**
 * Use a pack definition on data: preview the mapped rows, or import the definition.
 *
 * A role of {@see \OCA\OpenRegister\Service\MigrationPackServiceInterface}, which extends it.
 */
interface MigrationPackImportInterface {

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
	public function previewRows(array $definition, array $rows): array;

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
	 * @spec openspec/changes/archive/2026-12-05-migration-pack-editor-ui/specs/migration-mapping-packs/spec.md#requirement-pack-changes-must-be-limited-to-administrators-and-logged
	 */
	public function importDefinition(array $definition, ?string $ownerUid = null): MigrationPackImportResult;
}//end interface
