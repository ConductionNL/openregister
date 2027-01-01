<?php

/**
 * ConsumerWritesInterface: one role of ConsumerMapperInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\Consumer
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

namespace OCA\OpenRegister\Db\Consumer;

use OCA\OpenRegister\Db\Consumer;
use OCP\AppFramework\Db\Entity;

/**
 * Create, update and delete API consumers.
 */
interface ConsumerWritesInterface {

	/**
	 * Create a new Consumer from an array of data.
	 *
	 * @param array $object An array of Consumer data
	 *
	 * @return Consumer The newly created Consumer entity
	 */
	public function createFromArray(array $object): Consumer;

	/**
	 * Update an existing Consumer from an array of data.
	 *
	 * @param int $id The ID of the Consumer to update
	 * @param array $object An array of updated Consumer data
	 *
	 * @return Consumer The updated Consumer entity
	 */
	public function updateFromArray(int $id, array $object): Consumer;

	/**
	 * Delete one row.
	 *
	 * @param Entity $entity The row to delete.
	 *
	 * @return Entity The deleted row.
	 */
	public function delete(Entity $entity): Entity;
}//end interface
