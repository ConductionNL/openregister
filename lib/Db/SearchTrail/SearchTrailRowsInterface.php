<?php

/**
 * SearchTrailRowsInterface: Find, delete and clear search trail rows, as the admin endpoints do.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Db\SearchTrail
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\SearchTrail;

use OCA\OpenRegister\Db\SearchTrail;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;

/**
 * Find, delete and clear search trail rows, as the admin endpoints do.
 *
 * One role of SearchTrailMapperInterface, which extends every role.
 */
interface SearchTrailRowsInterface {

	/**
	 * Find a search trail by ID
	 *
	 * @param int $id The search trail ID
	 *
	 * @return SearchTrail The search trail entity
	 *
	 * @throws DoesNotExistException If the search trail is not found
	 * @throws MultipleObjectsReturnedException If multiple search trails are found
	 */
	public function find(int $id): SearchTrail;

	/**
	 * Delete one search trail.
	 *
	 * @param \OCP\AppFramework\Db\Entity $entity The search trail to delete
	 *
	 * @return \OCP\AppFramework\Db\Entity The deleted search trail
	 *
	 * @throws \OCP\DB\Exception Database operation exceptions
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-3
	 */
	public function delete(\OCP\AppFramework\Db\Entity $entity): \OCP\AppFramework\Db\Entity;

	/**
	 * Clear all search trail logs, expired or not.
	 *
	 * The admin clear-all endpoint deletes every row; {@see clearLogs()} only
	 * removes the expired ones.
	 *
	 * @return bool True if any logs were deleted, false otherwise
	 *
	 * @throws \Exception Database operation exceptions
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-3
	 */
	public function clearAllLogs(): bool;
}//end interface
