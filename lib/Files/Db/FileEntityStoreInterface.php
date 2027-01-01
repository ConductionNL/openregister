<?php

/**
 * The entity writes of the file mapper.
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

use OCP\AppFramework\Db\Entity;

/**
 * Insert, update, delete and upsert of a file record.
 *
 * Every method is described on the implementation of FileMapperInterface.
 */
interface FileEntityStoreInterface {

	/**
	 * Insert through the mapper (QBMapper).
	 *
	 * @param File $entity The entity.
	 *
	 * @return File The stored entity.
	 */
	public function insert(Entity $entity): Entity;

	/**
	 * Update through the mapper (QBMapper).
	 *
	 * @param File $entity The entity.
	 *
	 * @return File The stored entity.
	 */
	public function update(Entity $entity): Entity;

	/**
	 * Delete through the mapper (QBMapper).
	 *
	 * @param File $entity The entity.
	 *
	 * @return File The stored entity.
	 */
	public function delete(Entity $entity): Entity;

	/**
	 * InsertOrUpdate through the mapper (QBMapper).
	 *
	 * @param File $entity The entity.
	 *
	 * @return File The stored entity.
	 */
	public function insertOrUpdate(Entity $entity): Entity;
}//end interface
