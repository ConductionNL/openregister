<?php

/**
 * MagicTableIndexesInterface: Lists and creates the indexes of a magic table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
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

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;

/**
 * Lists and creates the indexes of a magic table.
 *
 * One role of MagicTableMaintenanceInterface: a caller that needs only this role types against it.
 */
interface MagicTableIndexesInterface {
	/**
	 * Update table indexes
	 *
	 * @param string $tableName The table name
	 * @param Schema $schema The schema for index analysis
	 *
	 * @return void
	 */
	public function updateTableIndexes(string $tableName, Schema $schema): void;

	/**
	 * Every index on a register+schema table, with the property flag that asked for each.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return array<int, array{name: string, property: string|null, column: string|null, kind: string, flag: string|null}> The indexes.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-property-can-ask-for-an-index-without-being-a-facet
	 */
	public function tableIndexes(Register $register, Schema $schema): array;

	/**
	 * Create the indexes a register/schema table is missing; an index that exists is left alone.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return bool Whether the table exists (and so was indexed).
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function createMissingIndexes(Register $register, Schema $schema): bool;

	/**
	 * Whether this instance can build a text-search (trigram) index on a property.
	 *
	 * True only on PostgreSQL with the pg_trgm extension installed; a property's
	 * `searchable` flag creates no index anywhere else.
	 *
	 * @return bool True when a trigram index can be built.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-the-property-editor-offers-both-index-kinds
	 */
	public function canBuildTextSearchIndex(): bool;
}//end interface
