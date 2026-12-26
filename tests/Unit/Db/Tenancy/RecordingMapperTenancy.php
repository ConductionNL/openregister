<?php

/**
 * A test double for Core's mapper tenancy port that records the organisation filter.
 *
 * Mapper tests used to override `applyOrganisationFilter()` on an anonymous
 * subclass of the mapper. A mapper that takes Core's MapperTenancyInterface
 * never calls such an override, so those tests hand the mapper this double
 * instead. It records every organisation-filter call (strict or allow-null)
 * and runs an optional callback in its place, for example one that throws to
 * stop the query there. The other three checks go to an optional inner port,
 * bound to the same table, or do nothing when there is none.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\Tenancy
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Tenancy;

use ArrayObject;
use Closure;
use OCA\OpenRegister\Kernel\Contracts\Core\MapperTenancyInterface;
use OCP\AppFramework\Db\Entity;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * Records organisation-filter calls; delegates the other checks to an optional inner port.
 */
final class RecordingMapperTenancy implements MapperTenancyInterface {

	/**
	 * One entry per organisation-filter call: 'strict' or 'allow-null'. Shared with every bound copy.
	 *
	 * @var ArrayObject<int, string>
	 */
	public ArrayObject $filtered;

	/**
	 * The table the mapper bound this port to, or '' before forTable().
	 *
	 * @var string
	 */
	public string $tableName = '';

	/**
	 * Build the double.
	 *
	 * @param Closure|null                $onFilter Runs in place of the filter, with the query and allowNullOrg.
	 * @param MapperTenancyInterface|null $inner    Port the other three checks go to, or null for none.
	 */
	public function __construct(
		private ?Closure $onFilter = null,
		private ?MapperTenancyInterface $inner = null,
	) {
		$this->filtered = new ArrayObject();
	}//end __construct()

	/**
	 * The filter calls recorded so far, in order.
	 *
	 * @return string[]
	 */
	public function calls(): array {
		return $this->filtered->getArrayCopy();
	}//end calls()

	/**
	 * A bound copy that shares this double's record.
	 *
	 * @param string               $tableName The mapper's table.
	 * @param IAppConfig|null      $appConfig The mapper's app config.
	 * @param LoggerInterface|null $logger    The mapper's logger.
	 *
	 * @return MapperTenancyInterface
	 */
	public function forTable(string $tableName, ?IAppConfig $appConfig = null, ?LoggerInterface $logger = null): MapperTenancyInterface {
		$inner = $this->inner?->forTable(tableName: $tableName, appConfig: $appConfig, logger: $logger);
		$bound = new self(onFilter: $this->onFilter, inner: $inner);
		$bound->filtered  = $this->filtered;
		$bound->tableName = $tableName;
		$this->tableName  = $tableName;

		return $bound;
	}//end forTable()

	/**
	 * Record the call and run the callback instead of building SQL.
	 *
	 * @param IQueryBuilder $qb                  The query.
	 * @param string        $columnName          The organisation column.
	 * @param bool          $allowNullOrg        Whether rows without an organisation are visible.
	 * @param string        $tableAlias          The table alias.
	 * @param bool          $multiTenancyEnabled Whether multi-tenancy applies.
	 *
	 * @return void
	 */
	public function applyOrganisationFilter(
		IQueryBuilder $qb,
		string $columnName = 'organisation',
		bool $allowNullOrg = false,
		string $tableAlias = '',
		bool $multiTenancyEnabled = true,
	): void {
		$this->filtered[] = ($allowNullOrg === true ? 'allow-null' : 'strict');
		if ($this->onFilter !== null) {
			($this->onFilter)($qb, $allowNullOrg);
		}
	}//end applyOrganisationFilter()

	/**
	 * Delegate to the inner port, if any.
	 *
	 * @param Entity $entity The entity.
	 *
	 * @return void
	 */
	public function setOrganisationOnCreate(Entity $entity): void {
		$this->inner?->setOrganisationOnCreate(entity: $entity);
	}//end setOrganisationOnCreate()

	/**
	 * Delegate to the inner port, if any.
	 *
	 * @param Entity $entity The entity.
	 *
	 * @return void
	 */
	public function verifyOrganisationAccess(Entity $entity): void {
		$this->inner?->verifyOrganisationAccess(entity: $entity);
	}//end verifyOrganisationAccess()

	/**
	 * Delegate to the inner port, if any.
	 *
	 * @param string $action     The action.
	 * @param string $entityType The entity type.
	 *
	 * @return void
	 */
	public function verifyRbacPermission(string $action, string $entityType): void {
		$this->inner?->verifyRbacPermission(action: $action, entityType: $entityType);
	}//end verifyRbacPermission()
}//end class
