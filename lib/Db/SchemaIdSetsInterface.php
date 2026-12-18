<?php

/**
 * SchemaIdSetsInterface: the schema id sets of SchemaMapper.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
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

namespace OCA\OpenRegister\Db;

/**
 * Which schema ids exist, are searchable, are not, or have the smart picker on.
 *
 * A role of {@see SchemaMapperInterface}, which extends it.
 */
interface SchemaIdSetsInterface {

	/**
	 * Which of the given schema ids exist, without reading the schemas.
	 *
	 * Like findMultipleOptimized(), no organisation or RBAC filter applies: it answers
	 * which ids a register's list still resolves, for callers that need only the ids.
	 *
	 * @param array<int, mixed> $ids The schema ids.
	 *
	 * @return array<int, int> The existing ids, keyed by themselves.
	 *
	 * @spec openspec/specs/register-service-extensions/spec.md#requirement-the-registers-boot-read-carries-schema-ids-with-their-object-totals
	 */
	public function existingIds(array $ids): array;

	/**
	 * Return the IDs of all schemas whose `searchable` flag is false.
	 *
	 * Used by the unified search provider to exclude opted-out schemas from
	 * Nextcloud unified search inside the query (rather than post-filtering a
	 * result page, which would leak counts and break pagination). The lookup
	 * is intentionally RBAC/tenant-agnostic: it only answers "which schemas
	 * declared themselves non-searchable", the access filtering happens in the
	 * object search itself.
	 *
	 * @return int[] List of schema IDs with `searchable = false`.
	 *
	 * @psalm-return   list<int>
	 * @phpstan-return array<int, int>
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	public function findNonSearchableIds(): array;

	/**
	 * Return the IDs of all schemas whose `searchable` flag is true (default).
	 *
	 * The unified search provider passes this allow-list as the `@self.schema`
	 * IN-filter so that only searchable schemas contribute results, applied
	 * inside the query.
	 *
	 * @return int[] List of schema IDs with `searchable = true`.
	 *
	 * @psalm-return   list<int>
	 * @phpstan-return array<int, int>
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	public function findSearchableIds(): array;

	/**
	 * Return the IDs of all schemas whose `smartPickerEnabled` flag is true.
	 *
	 * Consulted by a schema-scoped `AbstractSchemaReferenceProvider`/
	 * `AbstractSchemaSearchProvider` instance to gate its own functionality
	 * per-instance (a schema-scoped provider only ever concerns one schema),
	 * mirroring `findSearchableIds()`'s pattern for the unified search
	 * provider's opt-out. Unlike `searchable`, no consumer currently needs
	 * the inverse "disabled ids" list.
	 *
	 * @return int[] List of schema IDs with `smartPickerEnabled = true`.
	 *
	 * @psalm-return   list<int>
	 * @phpstan-return array<int, int>
	 *
	 * @spec openspec/changes/schema-scoped-smart-picker/design.md#d2a
	 */
	public function findSmartPickerEnabledIds(): array;
}//end interface
