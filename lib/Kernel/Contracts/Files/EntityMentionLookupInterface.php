<?php

/**
 * EntityMentionLookupInterface: one role of EntityMentionDecisionsInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Files
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Files;

use OCA\OpenRegister\Kernel\Contracts\EntityRelationInterface;

/**
 * Read one entity mention, or the mentions of a file or an entity.
 */
interface EntityMentionLookupInterface {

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
	 * @return EntityRelationInterface The matching row.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When $id does not resolve.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function find(int $id): EntityRelationInterface;

	/**
	 * Find entity relations by file ID.
	 *
	 * @param int $fileId The file ID.
	 *
	 * @return EntityRelationInterface[] Array of entity relations.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function findByFileId(int $fileId): array;

	/**
	 * Find entity relations by entity ID.
	 *
	 * @param int $entityId The entity ID.
	 *
	 * @return EntityRelationInterface[] Array of entity relations.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function findByEntityId(int $entityId): array;
}//end interface
