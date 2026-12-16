<?php

/**
 * ViewWritesInterface: one role of ViewMapperInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Search
 * @package  OCA\OpenRegister\Search\Db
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

namespace OCA\OpenRegister\Search\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Create, update and delete views.
 */
interface ViewWritesInterface {

	/**
	 * Create a new view from an Entity
	 *
	 * @param View $entity The view entity to create
	 *
	 * @return View The created view
	 * @throws \Exception If user doesn't have create permission
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Uuid::v4 is standard Symfony UID pattern
	 */
	public function insert(Entity $entity): View;

	/**
	 * Update an existing view
	 *
	 * @param View $entity The view entity to update
	 *
	 * @return View The updated view
	 * @throws \Exception If user doesn't have update permission or access to this organisation
	 */
	public function update(Entity $entity): View;

	/**
	 * Delete a view
	 *
	 * @param View $entity The view entity to delete
	 *
	 * @return View The deleted view
	 * @throws \Exception If user doesn't have delete permission or access to this organisation
	 *
	 * @psalm-suppress PossiblyUnusedReturnValue
	 */
	public function delete(Entity $entity): View;

	/**
	 * InsertOrUpdate through the mapper (QBMapper).
	 *
	 * @param View $entity The entity.
	 *
	 * @return View The stored entity.
	 */
	public function insertOrUpdate(Entity $entity): Entity;
}//end interface
