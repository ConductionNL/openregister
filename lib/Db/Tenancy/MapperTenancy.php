<?php

/**
 * Core's implementation of the mapper tenancy port.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\Tenancy
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Tenancy;

use OCA\OpenRegister\Db\MultiTenancyTrait;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\MapperTenancyInterface;
use OCP\AppFramework\Db\Entity;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * MultiTenancyTrait as a service: the trait reads its host's table name, app
 * config, logger, database, session, group manager and organisation mapper,
 * so this class is that host. forTable() hands out a copy carrying the
 * calling mapper's table and its optional app config and logger, so the
 * trait sees exactly what it saw when the mapper used it directly.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The trait's collaborators are its host's properties.
 *
 * @spec exclude Reference change (Y51): MultiTenancyTrait behind a Kernel port, no behaviour of its own.
 */
final class MapperTenancy implements MapperTenancyInterface {
	use MultiTenancyTrait {
		setOrganisationOnCreate as private traitSetOrganisationOnCreate;
		verifyOrganisationAccess as private traitVerifyOrganisationAccess;
		verifyRbacPermission as private traitVerifyRbacPermission;
	}

	/**
	 * The bound mapper's table, '' until forTable() binds one.
	 *
	 * @var string
	 */
	private string $tableName = '';

	/**
	 * The bound mapper's app config; unset when it has none (the trait probes it with isset()).
	 *
	 * @var IAppConfig
	 */
	protected IAppConfig $appConfig;

	/**
	 * The bound mapper's logger; unset when it has none (the trait probes it with isset()).
	 *
	 * @var LoggerInterface
	 */
	protected LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection               $db                 Database, for the shared master data resolver.
	 * @param OrganisationMapperInterface $organisationMapper Organisations, for the active organisation and its hierarchy.
	 * @param IUserSession                $userSession        The current user.
	 * @param IGroupManager               $groupManager       Group membership, for admin checks and RBAC.
	 */
	public function __construct(
		protected IDBConnection $db,
		protected OrganisationMapperInterface $organisationMapper,
		protected IUserSession $userSession,
		protected IGroupManager $groupManager,
	) {
	}//end __construct()

	/**
	 * A copy bound to one mapper's table and its optional app config and logger.
	 *
	 * @param string               $tableName The mapper's table.
	 * @param IAppConfig|null      $appConfig The mapper's app config, or null.
	 * @param LoggerInterface|null $logger    The mapper's logger, or null.
	 *
	 * @return MapperTenancyInterface The bound copy.
	 *
	 * @spec exclude Reference change (Y51): binds the existing tenancy checks to a mapper, no behaviour of its own.
	 */
	#[\Override]
	public function forTable(string $tableName, ?IAppConfig $appConfig = null, ?LoggerInterface $logger = null): MapperTenancyInterface {
		$bound            = new self(
			db: $this->db,
			organisationMapper: $this->organisationMapper,
			userSession: $this->userSession,
			groupManager: $this->groupManager
		);
		$bound->tableName = $tableName;
		if ($appConfig !== null) {
			$bound->appConfig = $appConfig;
		}

		if ($logger !== null) {
			$bound->logger = $logger;
		}

		return $bound;
	}//end forTable()

	/**
	 * The bound table, read by the trait's shared master data checks.
	 *
	 * @return string The table name.
	 *
	 * @spec exclude Reference change (Y51): the host state MultiTenancyTrait reads.
	 */
	public function getTableName(): string {
		return $this->tableName;
	}//end getTableName()

	/**
	 * Limit a query to the rows the active organisation may see (MultiTenancyTrait).
	 *
	 * @param IQueryBuilder $qb                  The query.
	 * @param string        $columnName          The organisation column.
	 * @param bool          $allowNullOrg        Whether rows without an organisation are visible.
	 * @param string        $tableAlias          The table alias, or ''.
	 * @param bool          $multiTenancyEnabled Whether multi-tenancy applies.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Same signature as MultiTenancyTrait::applyOrganisationFilter().
	 *
	 * @spec exclude Reference change (Y51): delegates to MultiTenancyTrait unchanged.
	 */
	#[\Override]
	public function applyOrganisationFilter(
		IQueryBuilder $qb,
		string $columnName = 'organisation',
		bool $allowNullOrg = false,
		string $tableAlias = '',
		bool $multiTenancyEnabled = true,
	): void {
		$this->applyOrganisationScope(
			qb: $qb,
			options: new OrganisationFilterOptions(
				columnName: $columnName,
				allowNullOrg: $allowNullOrg,
				tableAlias: $tableAlias,
				multiTenancyEnabled: $multiTenancyEnabled
			)
		);
	}//end applyOrganisationFilter()

	/**
	 * Stamp a new entity with the active organisation (MultiTenancyTrait).
	 *
	 * @param Entity $entity The entity.
	 *
	 * @return void
	 *
	 * @spec exclude Reference change (Y51): delegates to MultiTenancyTrait unchanged.
	 */
	#[\Override]
	public function setOrganisationOnCreate(Entity $entity): void {
		$this->traitSetOrganisationOnCreate(entity: $entity);
	}//end setOrganisationOnCreate()

	/**
	 * Refuse an entity of another organisation (MultiTenancyTrait).
	 *
	 * @param Entity $entity The entity.
	 *
	 * @return void
	 *
	 * @spec exclude Reference change (Y51): delegates to MultiTenancyTrait unchanged.
	 */
	#[\Override]
	public function verifyOrganisationAccess(Entity $entity): void {
		$this->traitVerifyOrganisationAccess(entity: $entity);
	}//end verifyOrganisationAccess()

	/**
	 * Refuse an action the user's groups may not take (MultiTenancyTrait).
	 *
	 * @param string $action     The action.
	 * @param string $entityType The entity type.
	 *
	 * @return void
	 *
	 * @spec exclude Reference change (Y51): delegates to MultiTenancyTrait unchanged.
	 */
	#[\Override]
	public function verifyRbacPermission(string $action, string $entityType): void {
		$this->traitVerifyRbacPermission(action: $action, entityType: $entityType);
	}//end verifyRbacPermission()
}//end class
