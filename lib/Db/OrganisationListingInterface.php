<?php

/**
 * OrganisationListingInterface: lists organisations and tenants.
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

use OCA\OpenRegister\Kernel\Contracts\Core\OrganisationListInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;

/**
 * Lists organisations and local tenants, and counts them.
 *
 * A role of {@see OrganisationMapperInterface}, which extends it.
 */
interface OrganisationListingInterface extends OrganisationListInterface {

	/**
	 * Get all organisations with user count
	 *
	 * @return Organisation[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Organisation>
	 */
	public function findAllWithUserCount(): array;

	/**
	 * Find organisations that are tenants OF THIS INSTALLATION.
	 *
	 * A named method rather than one more filter every caller must remember,
	 * because forgetting it is destructive: the tenant background jobs select on
	 * `status` alone and TenantPurgeJob PERMANENTLY DELETES what it selects, so
	 * a federated counterparty that happens to be archived would be deleted as
	 * though it were a spent tenant. The name is the guarantee, and it is
	 * greppable.
	 *
	 * 🔴 A NULL counts as a tenant. `is_local_tenant` was added by migration and
	 * every row written before it holds NULL, so a plain `= true` would make
	 * every pre-existing tenant invisible to all three jobs at once — tenants
	 * would stop being deprovisioned, purged and metered, and nothing would
	 * report it. Only a row explicitly marked false is excluded.
	 *
	 * @param int   $limit   Maximum number of results.
	 * @param int   $offset  Number of results to skip.
	 * @param array $filters Column => value equality filters.
	 *
	 * @return Organisation[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Organisation>
	 *
	 * @spec openspec/specs/organisation-tenancy-scope/spec.md
	 */
	public function findLocalTenants(int $limit = 50, int $offset = 0, ?array $filters = []): array;

	/**
	 * Find all organisations with pagination and optional column filters
	 *
	 * The `$filters` parameter is NOT optional sugar: three tenant-lifecycle
	 * background jobs (TenantDeprovisionJob, TenantPurgeJob, TenantUsageSyncJob)
	 * already call `findAll(filters: ['status' => ...])`. Until this parameter
	 * existed those calls raised `Error: Unknown named parameter $filters`, which
	 * is an `\Error` and therefore slipped straight past their `catch (\Exception)`
	 * — every run of all three jobs died uncaught. See openregister#2282.
	 *
	 * @param int $limit Maximum number of results to return (default 50)
	 * @param int $offset Number of results to skip (default 0)
	 * @param array $filters Column => value equality filters (also accepts the
	 *                       'IS NULL' / 'IS NOT NULL' sentinels used fleet-wide)
	 *
	 * @return Organisation[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Organisation>
	 */
	#[\Override]
	public function findAll(int $limit = 50, int $offset = 0, ?array $filters = []): array;

	/**
	 * Find the organisations that are tenants of this installation (a NULL
	 * `is_local_tenant` counts as a tenant), one list query at a time.
	 *
	 * @param ListQuery $query The limit, offset and column => value equality filters.
	 *
	 * @return Organisation[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Organisation>
	 */
	public function findLocalTenantList(ListQuery $query): array;

	/**
	 * Find the organisations one list query asks for, ordered by name.
	 *
	 * @param ListQuery $query The limit, offset and column => value equality filters.
	 *
	 * @return Organisation[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Organisation>
	 */
	public function findList(ListQuery $query): array;

	/**
	 * Find the organisations whose name contains a pattern, one page at a time.
	 *
	 * @param string    $name  The name pattern to search for.
	 * @param ListQuery $query The limit and offset (its filters are not applied).
	 *
	 * @return Organisation[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Organisation>
	 */
	public function findListByName(string $name, ListQuery $query): array;

	/**
	 * Get organisation statistics
	 *
	 * @return int[] Statistics about organisations
	 *
	 * @psalm-return array{total: int}
	 */
	public function getStatistics(): array;
}//end interface
