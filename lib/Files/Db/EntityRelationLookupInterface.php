<?php

/**
 * EntityRelationLookupInterface: the entity relation rows of a file or an entity.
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

namespace OCA\OpenRegister\Files\Db;

use OCA\OpenRegister\Db\EntityRelation;

/**
 * Reads entity relation rows by id, file or entity.
 *
 * A role of {@see EntityRelationMapperInterface}, which extends it.
 */
interface EntityRelationLookupInterface {

	/**
	 * Find a single entity relation by its primary id.
	 *
	 * QBMapper exposes `find()` via a `@method` docblock only; concrete
	 * mappers add it themselves when needed. This implementation wraps the
	 * inherited protected `findEntity()` so HTTP/DI callers get a typed
	 * 404 path (`DoesNotExistException`) for unknown ids.
	 *
	 * @param int $id The relation row id.
	 *
	 * @return EntityRelation The matching row.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When $id does not resolve.
	 */
	public function find(int $id): EntityRelation;

	/**
	 * Find entity relations by file ID.
	 *
	 * @param int $fileId The file ID.
	 *
	 * @return EntityRelation[] Array of entity relations.
	 */
	public function findByFileId(int $fileId): array;

	/**
	 * Find entity relations by entity ID.
	 *
	 * @param int $entityId The entity ID.
	 *
	 * @return EntityRelation[] Array of entity relations.
	 */
	public function findByEntityId(int $entityId): array;

	/**
	 * Find entity relations with entity details by file ID.
	 *
	 * Returns entity relations joined with entity data for anonymization.
	 *
	 * @param int $fileId The file ID.
	 *
	 * @return array Array of entity data with type, value, and relation info.
	 */
	public function findEntitiesForFile(int $fileId): array;
}//end interface
