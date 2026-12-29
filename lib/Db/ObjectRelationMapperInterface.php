<?php

/**
 * ObjectRelationMapperInterface: what callers outside the Db component use of ObjectRelationMapper.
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

use OCP\AppFramework\Db\Entity;

/**
 * The methods of ObjectRelationMapper that callers outside the Db component use.
 *
 * Callers type against this interface and resolve it from the container; the
 * registrar binds it to ObjectRelationMapper. The reads of relation rows are
 * their own role, ObjectRelationReaderInterface, for callers that only read.
 */
interface ObjectRelationMapperInterface extends ObjectRelationReaderInterface {

	/**
	 * Create a row from an array of values.
	 *
	 * @param array<string, mixed> $data The row's values.
	 *
	 * @return ObjectRelation The persisted row.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function createFromArray(array $data): ObjectRelation;

	/**
	 * Inherited from QBMapper::delete().
	 *
	 * @param ObjectRelation $entity The entity.
	 *
	 * @return ObjectRelation
	 *
	 * @spec exclude Inherited persistence primitive; no behaviour of its own.
	 */
	public function delete(Entity $entity): Entity;

	/**
	 * Delete every row one text anchor wrote.
	 *
	 * Deleting the text deletes exactly the rows that text wrote: the anchor
	 * and the prose origin together, never one of the two, so a row somebody
	 * added by hand on the same object survives its neighbour's text going.
	 *
	 * @param string $sourceUuid The object the text belongs to.
	 * @param string $anchor The anchor.
	 *
	 * @return int The number of deleted rows.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function deleteByAnchor(string $sourceUuid, string $anchor): int;
	/**
	 * Persist a row, refreshing the updated timestamp.
	 *
	 * @param ObjectRelation $relation The row.
	 *
	 * @return ObjectRelation The updated row.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-the-old-address-keeps-answering
	 */
	public function save(ObjectRelation $relation): ObjectRelation;
}//end interface
