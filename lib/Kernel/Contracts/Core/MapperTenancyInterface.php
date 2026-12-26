<?php

/**
 * Core port: multi-tenancy and RBAC checks for mappers outside Core.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCP\AppFramework\Db\Entity;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * The organisation filter, organisation stamping, organisation access check
 * and RBAC check a mapper outside Core needs, without naming Core's tenancy
 * code (MultiTenancyTrait, TenancyServices, OrganisationMapperInterface).
 *
 * Core declares and implements it. A mapper binds it once to its own table
 * with forTable(), handing over the app config and logger it would otherwise
 * have exposed to the trait, and calls the four checks on the bound copy.
 * The checks behave exactly as MultiTenancyTrait's methods of the same name.
 */
interface MapperTenancyInterface {

	/**
	 * A copy bound to one mapper's table and its optional app config and logger.
	 *
	 * @param string               $tableName The mapper's table, without prefix (as getTableName() answers).
	 * @param IAppConfig|null      $appConfig The mapper's app config, or null when it has none.
	 * @param LoggerInterface|null $logger    The mapper's logger, or null when it has none.
	 *
	 * @return MapperTenancyInterface The bound copy.
	 */
	public function forTable(string $tableName, ?IAppConfig $appConfig = null, ?LoggerInterface $logger = null): MapperTenancyInterface;

	/**
	 * Limit a query to the rows the current user's active organisation may see.
	 *
	 * @param IQueryBuilder $qb                  The query to limit.
	 * @param string        $columnName          The organisation column.
	 * @param bool          $allowNullOrg        Whether rows without an organisation are visible.
	 * @param string        $tableAlias          The table alias in the query, or ''.
	 * @param bool          $multiTenancyEnabled Whether multi-tenancy applies to this query.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Same signature as MultiTenancyTrait::applyOrganisationFilter().
	 */
	public function applyOrganisationFilter(
		IQueryBuilder $qb,
		string $columnName = 'organisation',
		bool $allowNullOrg = false,
		string $tableAlias = '',
		bool $multiTenancyEnabled = true,
	): void;

	/**
	 * Stamp a new entity with the active (or default) organisation when it has none.
	 *
	 * @param Entity $entity The entity about to be inserted.
	 *
	 * @return void
	 */
	public function setOrganisationOnCreate(Entity $entity): void;

	/**
	 * Refuse access to an entity of another organisation.
	 *
	 * @param Entity $entity The entity about to be changed.
	 *
	 * @return void
	 *
	 * @throws \Exception When the entity belongs to another organisation.
	 */
	public function verifyOrganisationAccess(Entity $entity): void;

	/**
	 * Refuse an action the current user's groups may not take on an entity type.
	 *
	 * @param string $action     The action (create, read, update, delete).
	 * @param string $entityType The entity type, as the RBAC configuration names it.
	 *
	 * @return void
	 *
	 * @throws \Exception When the action is not allowed.
	 */
	public function verifyRbacPermission(string $action, string $entityType): void;
}//end interface
