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
		applyOrganisationScope as private traitApplyOrganisationScope;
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
	 * The bound mapper's app config; null when it has none (the trait probes it with isset()).
	 *
	 * @var IAppConfig|null
	 */
	protected ?IAppConfig $appConfig = null;

	/**
	 * The bound mapper's logger; null when it has none (the trait probes it with isset()).
	 *
	 * @var LoggerInterface|null
	 */
	protected ?LoggerInterface $logger = null;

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
		$bound            = $this->unboundCopy();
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
	 * A copy with the same services and no table, app config or logger bound yet.
	 *
	 * @return self The copy.
	 */
	private function unboundCopy(): self {
		return new self(
			db: $this->db,
			organisationMapper: $this->organisationMapper,
			userSession: $this->userSession,
			groupManager: $this->groupManager
		);
	}//end unboundCopy()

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
	 * Limit a query to the rows the current user's active organisation may see.
	 *
	 * @param IQueryBuilder             $qb      The query to limit.
	 * @param OrganisationFilterOptions $options Column, alias, NULL-organisation and on/off settings.
	 *
	 * @return void
	 *
	 * @spec exclude Reference change (Y51): delegates to MultiTenancyTrait unchanged.
	 */
	#[\Override]
	public function applyOrganisationScope(IQueryBuilder $qb, OrganisationFilterOptions $options=new OrganisationFilterOptions()): void {
		$this->traitApplyOrganisationScope(qb: $qb, options: $options);
	}//end applyOrganisationScope()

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
