<?php

/**
 * OrganisationWritesInterface: stores organisation rows.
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

use OCA\OpenRegister\Exception\OrganisationSlugConflictException;
use OCP\AppFramework\Db\Entity;

/**
 * Stores, updates and deletes organisation rows.
 *
 * A role of {@see OrganisationMapperInterface}, which extends it.
 */
interface OrganisationWritesInterface {

	/**
	 * Insert a new organisation
	 *
	 * @param Organisation $entity Organisation entity to insert
	 *
	 * @return Organisation The inserted organisation with updated ID
	 */
	public function insert(Entity $entity): Entity;

	/**
	 * Update an existing organisation
	 *
	 * @param Organisation $entity Organisation entity to update
	 *
	 * @return Organisation The updated organisation
	 */
	public function update(Entity $entity): Entity;

	/**
	 * Delete an organisation
	 *
	 * @param Organisation $entity Organisation entity to delete
	 *
	 * @return Organisation The deleted organisation
	 */
	public function delete(Entity $entity): Entity;

	/**
	 * InsertOrUpdate through the mapper (QBMapper).
	 *
	 * @param Organisation $entity The entity.
	 *
	 * @return Organisation The stored entity.
	 */
	public function insertOrUpdate(Entity $entity): Entity;

	/**
	 * Insert or update organisation with UUID generation
	 *
	 * @param Organisation $organisation The organisation to save
	 *
	 * @return Organisation The saved organisation
	 *
	 * @throws \Exception If UUID is invalid or already exists
	 * @throws OrganisationSlugConflictException If a new organisation's slug is taken
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md#requirement-organisationservice-must-resolve-per-user-organisation-membership-and-active-context
	 */
	public function save(Organisation $organisation): Organisation;

	/**
	 * Check if a UUID already exists
	 *
	 * @param string $uuid The UUID to check
	 * @param int|null $excludeId Optional organisation ID to exclude from check (for updates)
	 *
	 * @return bool True if UUID already exists
	 */
	public function uuidExists(string $uuid, ?int $excludeId = null): bool;
}//end interface
