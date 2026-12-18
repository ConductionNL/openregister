<?php

/**
 * MagicTableRowWriterInterface: Writes rows straight into one register and schema table, and appends a relation in place.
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

use Exception;
use OCA\OpenRegister\Db\RegisterSchema;

/**
 * Writes rows straight into one register and schema table, and appends a relation in place.
 *
 * One role of MagicObjectWriterInterface: a caller that needs only this role types against it.
 */
interface MagicTableRowWriterInterface {
	/**
	 * Save objects to register+schema-specific table
	 *
	 * @param RegisterSchema $table   The register and schema whose table to use
	 * @param array          $objects Array of object data to save
	 *
	 * @throws Exception If save operation fails
	 *
	 * @return string[]
	 *
	 * @psalm-return list<non-empty-string>
	 */
	public function saveObjectsToRegisterSchemaTable(RegisterSchema $table, array $objects): array;

	/**
	 * Add a UUID to one object's `_relations`, touching only that column and `_updated`.
	 *
	 * No version bump; when the row changed, the object's update event is dispatched.
	 *
	 * @param RegisterSchema $table       The register and schema whose table to use.
	 * @param string         $uuid        The object pointed at.
	 * @param string         $relatedUuid The object that points at it.
	 *
	 * @return int Rows updated: 0 when the object is missing, deleted or already holds the UUID.
	 */
	public function appendRelation(RegisterSchema $table, string $uuid, string $relatedUuid): int;
}//end interface
