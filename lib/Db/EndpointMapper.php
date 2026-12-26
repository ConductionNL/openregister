<?php

/**
 * OpenRegister Endpoint Mapper
 *
 * Mapper for Endpoint entities to handle database operations.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Kernel\Contracts\Core\MapperTenancyInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\Entity;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * EndpointMapper handles database operations for Endpoint entities
 *
 * Mapper for Endpoint entities to handle database operations with multi-tenancy
 * and RBAC support. Extends QBMapper to provide standard CRUD operations.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @method Endpoint insert(Entity $entity)
 * @method Endpoint update(Entity $entity)
 * @method Endpoint insertOrUpdate(Entity $entity)
 * @method Endpoint findEntity(IQueryBuilder $query)
 * @method list<Endpoint> findEntities(IQueryBuilder $query)
 *
 * @template-extends QBMapper<Endpoint>
 */
class EndpointMapper extends QBMapper implements EndpointMapperInterface {
	/**
	 * The organisation filter, organisation checks and RBAC check, bound to this table (Core's port).
	 *
	 * @var MapperTenancyInterface
	 */
	private MapperTenancyInterface $tenancy;

	/**
	 * EndpointMapper constructor
	 *
	 * Initializes mapper with database connection and multi-tenancy/RBAC dependencies.
	 * Calls parent constructor to set up base mapper functionality.
	 *
	 * @param IDBConnection          $db      Database connection
	 * @param MapperTenancyInterface $tenancy Multi-tenancy and RBAC checks (Core's port)
	 *
	 * @return void
	 */
	public function __construct(
		IDBConnection $db,
		// The port's RBAC check resolves the active organisation's membership;
		// without it the check can only fail closed and deny every non-admin
		// write to endpoints. openregister#2833.
		MapperTenancyInterface $tenancy,
	) {
		// Call parent constructor to initialize base mapper with table name and entity class.
		parent::__construct(db: $db, tableName: 'openregister_endpoints', entityClass: Endpoint::class);

		// No app config and no logger: this mapper never handed the trait either, so the port gets neither.
		$this->tenancy = $tenancy->forTable(tableName: 'openregister_endpoints');
	}//end __construct()

	/**
	 * Find all endpoints
	 *
	 * Retrieves all endpoints with optional pagination and organisation filtering.
	 * Applies multi-tenancy filter to return only endpoints for current organisation.
	 *
	 * @param int|null $limit Maximum number of results to return (null = no limit)
	 * @param int|null $offset Starting offset for pagination (null = no offset)
	 *
	 * @return Endpoint[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Endpoint>
	 */
	#[\Override]
	public function findAll(?int $limit = null, ?int $offset = null): array {
		// Step 1: Get query builder instance.
		$qb = $this->db->getQueryBuilder();

		// Step 2: Build SELECT query for all columns.
		$qb->select('*')
			->from($this->getTableName());

		// Step 3: Apply organisation filter for multi-tenancy.
		// This ensures users only see endpoints from their organisation.
		$this->tenancy->applyOrganisationFilter(qb: $qb);

		// Step 4: Apply pagination if limit specified.
		if ($limit !== null) {
			$qb->setMaxResults($limit);
		}

		// Step 5: Apply offset if specified.
		if ($offset !== null) {
			$qb->setFirstResult($offset);
		}

		// Step 6: Execute query and return entities.
		return $this->findEntities(query: $qb);
	}//end findAll()

	/**
	 * Find a single endpoint by ID
	 *
	 * Retrieves endpoint by ID with organisation filtering for multi-tenancy.
	 * Throws exception if endpoint not found or doesn't belong to current organisation.
	 *
	 * @param int $id Endpoint ID to find
	 *
	 * @return Endpoint The found endpoint entity
	 *
	 * @throws DoesNotExistException If endpoint not found or not accessible
	 * @throws MultipleObjectsReturnedException If multiple endpoints found (should not happen)
	 */
	#[\Override]
	public function find($id): Endpoint {
		// Step 1: Get query builder instance.
		$qb = $this->db->getQueryBuilder();

		// Step 2: Build SELECT query with ID filter.
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));

		// Step 3: Apply organisation filter for multi-tenancy.
		// This ensures users can only access endpoints from their organisation.
		$this->tenancy->applyOrganisationFilter(qb: $qb);

		// Step 4: Execute query and return single entity.
		return $this->findEntity(query: $qb);
	}//end find()

	/**
	 * Create a new endpoint from array data
	 *
	 * @param array $data Endpoint data
	 *
	 * @return Endpoint
	 * @throws \Exception
	 *
	 * @spec openspec/specs/openapi-generation/spec.md
	 */
	#[\Override]
	public function createFromArray(array $data): Endpoint {
		// Check RBAC permissions.
		$this->tenancy->verifyRbacPermission(action: 'create', entityType: 'endpoint');

		$endpoint = new Endpoint();

		// Hydrate the entity with data.
		$endpoint->hydrate($data);

		// A uuid when none was given; created and updated are now.
		$endpoint->stampNew();

		// Set organisation from session.
		$this->tenancy->setOrganisationOnCreate(entity: $endpoint);

		// Persist to database.
		return $this->insert(entity: $endpoint);
	}//end createFromArray()

	/**
	 * Update an endpoint from array data
	 *
	 * @param int $id Endpoint ID
	 * @param array $data Updated endpoint data
	 *
	 * @return Endpoint
	 * @throws DoesNotExistException
	 * @throws MultipleObjectsReturnedException
	 * @throws \Exception
	 *
	 * @spec openspec/specs/openapi-generation/spec.md
	 */
	#[\Override]
	public function updateFromArray(int $id, array $data): Endpoint {
		// Check RBAC permissions.
		$this->tenancy->verifyRbacPermission(action: 'update', entityType: 'endpoint');

		// Find the existing endpoint.
		$endpoint = $this->find(id: $id);

		// Verify organisation access.
		$this->tenancy->verifyOrganisationAccess(entity: $endpoint);

		// Don't allow changing UUID or organisation.
		unset($data['uuid'], $data['organisation'], $data['created']);

		// Hydrate the entity with updated data, then mark it changed now.
		$endpoint->hydrate($data);
		$endpoint->stampUpdated();

		// Persist to database.
		return $this->update(entity: $endpoint);
	}//end updateFromArray()

	/**
	 * Delete an endpoint
	 *
	 * @param Endpoint $entity Endpoint entity to delete
	 *
	 * @return Endpoint
	 * @throws \Exception
	 *
	 * @psalm-suppress PossiblyUnusedReturnValue
	 */
	#[\Override]
	public function delete(Entity $entity): Endpoint {
		// Check RBAC permissions.
		$this->tenancy->verifyRbacPermission(action: 'delete', entityType: 'endpoint');

		// Verify organisation access.
		$this->tenancy->verifyOrganisationAccess(entity: $entity);

		return parent::delete(entity: $entity);
	}//end delete()
}//end class
