<?php

/**
 * OrganisationLookupInterface: finds organisations by uuid, slug or user.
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

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;

/**
 * Finds organisations by uuid, slug or member, following merges.
 *
 * A role of {@see OrganisationMapperInterface}, which extends it.
 */
interface OrganisationLookupInterface {

	/**
	 * Find organisation by UUID
	 *
	 * @param string $uuid The organisation UUID
	 *
	 * @return Organisation The organisation entity
	 *
	 * @throws DoesNotExistException If organisation not found
	 * @throws MultipleObjectsReturnedException If multiple organisations found
	 */
	public function findByUuid(string $uuid): Organisation;

	/**
	 * Find multiple organisations by UUIDs using a single optimized query
	 *
	 * This method performs a single database query to fetch multiple organisations,
	 * significantly improving performance compared to individual queries.
	 *
	 * @param array $uuids Array of organisation UUIDs to find
	 *
	 * @return Organisation&Organisation[]
	 *
	 * @psalm-return array<Entity&Organisation>
	 */
	public function findMultipleByUuid(array $uuids): array;

	/**
	 * Find all organisations for a specific user
	 *
	 * @param string $userId The Nextcloud user ID
	 *
	 * @return Organisation[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Organisation>
	 */
	public function findByUserId(string $userId): array;

	/**
	 * Find an organisation by its slug
	 *
	 * @param string $slug The slug to search for
	 *
	 * @return Organisation The found organisation
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If not found
	 */
	public function findBySlug(string $slug): Organisation;

	/**
	 * Follow a merge chain to the organisation that is authoritative today
	 *
	 * An organisation that was merged away no longer owns its data — the
	 * survivor does. Resolving a tenant therefore has to follow `merged_into`
	 * before the UUID is used as a scope, or every query issued against the old
	 * UUID reads the survivor's rows under a boundary that no longer applies.
	 *
	 * The walk is bounded and cycle-guarded: a merge chain is data, and data can
	 * be wrong. On a cycle or an unresolvable link this returns the LAST UUID it
	 * could actually load, never null and never a UUID it did not verify — a
	 * resolver that fails open would hand the caller an unscoped identifier.
	 *
	 * @param string $organisationUuid The (possibly merged-away) organisation UUID
	 *
	 * @return string The UUID of the surviving organisation
	 */
	public function resolveMergeTarget(string $organisationUuid): string;

	/**
	 * Find an organisation, following any merge to the surviving one
	 *
	 * The read counterpart of {@see resolveMergeTarget()}. Use this wherever a
	 * UUID arrives from outside (a request, a stored reference, a federation
	 * peer) and is about to be used as a tenant scope.
	 *
	 * @param string $uuid The organisation UUID
	 *
	 * @return Organisation The surviving organisation
	 *
	 * @throws DoesNotExistException If no organisation resolves
	 */
	public function findByUuidFollowingMerge(string $uuid): Organisation;
}//end interface
