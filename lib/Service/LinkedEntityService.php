<?php

/**
 * LinkedEntityService
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/linked-entity-types/spec.md#requirement-metadata-columns-on-magic-tables
 * @spec openspec/specs/linked-entity-types/spec.md#requirement-metadata-columns-on-entity-tables
 * @spec openspec/specs/linked-entity-types/spec.md#requirement-reverse-lookup-across-tables
 * @spec openspec/specs/linked-entity-types/spec.md#requirement-remove-link-entities-and-mappers
 * @spec openspec/specs/linked-entity-types/spec.md
 * @spec openspec/specs/linked-entity-types/spec.md
 */

namespace OCA\OpenRegister\Service;

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\IntegrationIdIndexInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\LinkedObjectRowsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\OrganisationListInterface;
use OCA\OpenRegister\Service\Object\PermissionCheckOptions;
use Psr\Log\LoggerInterface;

/**
 * Service for managing linked Nextcloud entities on OpenRegister objects and entities.
 *
 * Handles ad-hoc linking (from sidebars), unlinking, and reverse lookups across
 * all magic tables and entity tables.
 *
 * @category Service
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Service integrates multiple mappers for cross-table lookups
 */
class LinkedEntityService implements LinkedEntityServiceInterface {
	/**
	 * Maximum number of magic tables to scan for reverse lookups (circuit breaker).
	 */
	private const MAX_TABLES_TO_SCAN = 50;

	/**
	 * The object rows of the magic tables.
	 *
	 * @var LinkedObjectRowsInterface
	 */
	private readonly LinkedObjectRowsInterface $magicMapper;

	/**
	 * Schema mapper.
	 *
	 * @var SchemaMapperInterface
	 */
	private readonly SchemaMapperInterface $schemaMapper;

	/**
	 * Register mapper.
	 *
	 * @var RegisterMapperInterface
	 */
	private readonly RegisterMapperInterface $registerMapper;

	/**
	 * The organisation list.
	 *
	 * @var OrganisationListInterface
	 */
	private readonly OrganisationListInterface $organisationMapper;

	/**
	 * Integration registry, the authoritative type-id source.
	 *
	 * @var IntegrationIdIndexInterface
	 */
	private readonly IntegrationIdIndexInterface $integrationRegistry;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * RBAC handler for write-permission checks (SEC-CTRL-4).
	 *
	 * @var ObjectAccessInterface
	 */
	private readonly ObjectAccessInterface $permissionHandler;

	/**
	 * Deep-link registry service for cross-app deep links.
	 *
	 * @var DeepLinkRegistryService
	 */
	private readonly DeepLinkRegistryService $deepLinkRegistry;

	/**
	 * Constructor for LinkedEntityService.
	 *
	 * Per `cleanup-linked-entity-type-map`, the legacy linked-type to
	 * column-name map constant was removed; validation flows through
	 * `IntegrationRegistry::isValidIntegrationId()` plus a small
	 * legacy-id allow-list (see `validateType()`). The column name for
	 * a known linked-type is the type id itself — historically the
	 * removed map was a verbatim identity for every entry.
	 *
	 * @param LinkedEntityMappers      $mappers      The object, schema, register and organisation mappers
	 * @param LinkedEntityIntegrations $integrations The integration and deep-link registries and the permission handler
	 * @param LoggerInterface          $logger       Logger
	 */
	public function __construct(
		LinkedEntityMappers $mappers,
		LinkedEntityIntegrations $integrations,
		LoggerInterface $logger,
	) {
		$this->magicMapper = $mappers->magicMapper;
		$this->schemaMapper = $mappers->schemaMapper;
		$this->registerMapper = $mappers->registerMapper;
		$this->organisationMapper = $mappers->organisationMapper;
		$this->integrationRegistry = $integrations->integrationRegistry;
		$this->logger = $logger;
		$this->permissionHandler = $integrations->permissionHandler;
		$this->deepLinkRegistry = $integrations->deepLinkRegistry;
	}//end __construct()

	/**
	 * Assert the current user may write (update) the given object before mutating
	 * its linked-entity columns.
	 *
	 * SEC-CTRL-4: addLink()/removeLink() previously only ran the read check inside
	 * MagicMapper::find(), then called update() with no write-permission gate — so a
	 * read-only user could mutate link columns. This resolves the object's schema and
	 * runs the canonical `update` RBAC check, throwing NotAuthorizedException (403) on
	 * denial.
	 *
	 * @param ObjectEntity $object The object about to be updated.
	 *
	 * @throws Exception When the schema cannot be resolved or the user lacks write permission.
	 *
	 * @return void
	 */
	private function assertCanWriteObject(ObjectEntity $object): void {
		$schemaId = $object->getSchema();
		if ($schemaId === null) {
			throw new Exception('Cannot resolve schema for linked-entity write permission check.');
		}

		$schema = $this->schemaMapper->find($schemaId, _rbac: false, _multitenancy: false);

		$this->permissionHandler->checkPermission(
			schema: $schema,
			action: 'update',
			options: new PermissionCheckOptions(objectOwner: $object->getOwner(), object: $object)
		);
	}//end assertCanWriteObject()

	/**
	 * Add a linked entity ID to an object's metadata column.
	 *
	 * @param string     $objectUuid The object UUID
	 * @param EntityLink $link       The linked entity type and id to add
	 *
	 * @throws Exception If the type is invalid or the object is not found
	 *
	 * @return array The updated linked IDs array
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md#requirement-metadata-columns-on-entity-tables
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	#[\Override]
	public function addLink(string $objectUuid, EntityLink $link): array {
		$this->validateType(type: $link->type);

		$object = $this->magicMapper->find($objectUuid);
		$existingIds = $this->linkedIds(entity: $object, type: $link->type);

		// Idempotent: an id already present is neither checked nor written.
		if (in_array($link->entityId, $existingIds, true) === true) {
			return $existingIds;
		}

		$existingIds[] = $link->entityId;
		$this->writeObjectIds(object: $object, column: new LinkedIdColumn(type: $link->type, ids: $existingIds));

		return $existingIds;
	}//end addLink()

	/**
	 * Remove a linked entity ID from an object's metadata column.
	 *
	 * @param string     $objectUuid The object UUID
	 * @param EntityLink $link       The linked entity type and id to remove
	 *
	 * @throws Exception If the type is invalid or the object is not found
	 *
	 * @return array The updated linked IDs array
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md#requirement-remove-link-entities-and-mappers
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	#[\Override]
	public function removeLink(string $objectUuid, EntityLink $link): array {
		$this->validateType(type: $link->type);

		$object = $this->magicMapper->find($objectUuid);
		$existingIds = array_values(
			array_filter(
				$this->linkedIds(entity: $object, type: $link->type),
				fn ($id) => $id !== $link->entityId
			)
		);

		$this->writeObjectIds(object: $object, column: new LinkedIdColumn(type: $link->type, ids: $existingIds));

		return $existingIds;
	}//end removeLink()

	/**
	 * Store an object's new linked ids, after the write permission check.
	 *
	 * SEC-CTRL-4: the update RBAC check runs before the object is mutated or
	 * persisted; a refusal throws and nothing is written.
	 *
	 * @param ObjectEntity   $object The object to update.
	 * @param LinkedIdColumn $column The linked entity type (its column) and the new linked ids.
	 *
	 * @throws Exception When the schema cannot be resolved or the user lacks write permission.
	 *
	 * @return void
	 */
	private function writeObjectIds(ObjectEntity $object, LinkedIdColumn $column): void {
		$this->assertCanWriteObject(object: $object);
		$column->storeOn(entity: $object);
		$this->magicMapper->update($object);
	}//end writeObjectIds()

	/**
	 * The ids in an entity's linked-type column; none when it is empty.
	 *
	 * @param object $entity The object, register or schema.
	 * @param string $type   The linked entity type (its column).
	 *
	 * @return array
	 */
	private function linkedIds(object $entity, string $type): array {
		$getter = 'get' . ucfirst($type);
		return $entity->$getter() ?? [];
	}//end linkedIds()

	/**
	 * Add a linked entity ID to a register's metadata column.
	 *
	 * @param string     $registerUuid The register UUID
	 * @param EntityLink $link         The linked entity type and id to add
	 *
	 * @throws Exception If the type is invalid
	 *
	 * @return array The updated linked IDs array
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md#requirement-metadata-columns-on-entity-tables
	 */
	#[\Override]
	public function addLinkToRegister(string $registerUuid, EntityLink $link): array {
		$this->validateType(type: $link->type);

		$registers = $this->registerMapper->findAll(filters: ['uuid' => $registerUuid]);
		if (empty($registers) === true) {
			throw new Exception("Register not found: $registerUuid");
		}

		$entity = $registers[0];
		$existingIds = $this->linkedIds(entity: $entity, type: $link->type);
		if (in_array($link->entityId, $existingIds, true) === false) {
			$existingIds[] = $link->entityId;
			(new LinkedIdColumn(type: $link->type, ids: $existingIds))->storeOn(entity: $entity);
			$this->registerMapper->update($entity);
		}

		return $existingIds;
	}//end addLinkToRegister()

	/**
	 * Add a linked entity ID to a schema's metadata column.
	 *
	 * @param string     $schemaUuid The schema UUID
	 * @param EntityLink $link       The linked entity type and id to add
	 *
	 * @throws Exception If the type is invalid
	 *
	 * @return array The updated linked IDs array
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md#requirement-metadata-columns-on-entity-tables
	 */
	#[\Override]
	public function addLinkToSchema(string $schemaUuid, EntityLink $link): array {
		$this->validateType(type: $link->type);

		$schemas = $this->schemaMapper->findAll(filters: ['uuid' => $schemaUuid]);
		if (empty($schemas) === true) {
			throw new Exception(sprintf('Schema not found: %s', $schemaUuid));
		}

		$entity = $schemas[0];
		$existingIds = $this->linkedIds(entity: $entity, type: $link->type);
		if (in_array($link->entityId, $existingIds, true) === false) {
			$existingIds[] = $link->entityId;
			(new LinkedIdColumn(type: $link->type, ids: $existingIds))->storeOn(entity: $entity);
			$this->schemaMapper->update($entity);
		}

		return $existingIds;
	}//end addLinkToSchema()

	/**
	 * Reverse lookup: find all objects and entities linked to a specific entity.
	 *
	 * Scans magic tables (for schemas with the corresponding linkedType) and
	 * entity tables (registers, schemas, organisations) for the given entity ID.
	 *
	 * @param string $type The linked entity type (e.g., 'mail')
	 * @param string $entityId The entity ID to search for
	 *
	 * @throws Exception If the type is invalid
	 *
	 * @return array Array of result objects with entityType, uuid, name, etc.
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md#requirement-reverse-lookup-across-tables
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	#[\Override]
	public function reverseLookup(string $type, string $entityId): array {
		$this->validateType(type: $type);
		$lookup = new LinkedEntityLookup(type: $type, entityId: $entityId);

		return array_merge(
			$this->scanMagicTables(lookup: $lookup),
			$this->scanEntityTable(entityType: 'register', lookup: $lookup),
			$this->scanEntityTable(entityType: 'schema', lookup: $lookup),
			$this->scanEntityTable(entityType: 'organisation', lookup: $lookup)
		);
	}//end reverseLookup()

	/**
	 * Scan magic tables for objects linked to the given entity.
	 *
	 * @param LinkedEntityLookup $lookup The type and entity id looked for
	 *
	 * @return array Array of matching results
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md#requirement-metadata-columns-on-magic-tables
	 */
	private function scanMagicTables(LinkedEntityLookup $lookup): array {
		$results = [];

		// Find schemas that declare this linkedType. Schema DISCOVERY is unscoped (a mail can be
		// linked to records of several organisations), but no schema or row reaches the caller
		// unless the caller may read that row: scanSchemaTable() keeps only the rows the object
		// read path admits (RBAC plus multitenancy, #1534), and a schema without such rows adds
		// nothing to the result.
		$scanned = 0;
		foreach ($this->schemaMapper->findAll(_rbac: false, _multitenancy: false) as $schema) {
			if ($scanned >= self::MAX_TABLES_TO_SCAN) {
				$this->logCircuitBreaker(lookup: $lookup);
				break;
			}

			if (in_array($lookup->type, $schema->getLinkedTypes(), true) === true) {
				$results = array_merge($results, $this->scanSchemaTable(schema: $schema, lookup: $lookup));
				$scanned++;
			}
		}

		return $results;
	}//end scanMagicTables()

	/**
	 * Log that the reverse lookup stopped at the table-scan limit.
	 *
	 * @param LinkedEntityLookup $lookup The type looked for
	 *
	 * @return void
	 */
	private function logCircuitBreaker(LinkedEntityLookup $lookup): void {
		$this->logger->warning(
			'[LinkedEntityService] Circuit breaker: max tables reached',
			['maxTables' => self::MAX_TABLES_TO_SCAN, 'type' => $lookup->type]
		);
	}//end logCircuitBreaker()

	/**
	 * Query one schema's magic table for objects linked to the entity. A table
	 * that cannot be read is logged and yields the rows read before the failure.
	 *
	 * @param Schema             $schema The schema declaring the linked type
	 * @param LinkedEntityLookup $lookup The type and entity id looked for
	 *
	 * @return array Array of matching results
	 */
	private function scanSchemaTable(Schema $schema, LinkedEntityLookup $lookup): array {
		$results = [];
		try {
			foreach ($this->linkedObjects(schema: $schema, lookup: $lookup) as $object) {
				$results[] = $this->objectResult(schema: $schema, object: $object);
			}
		} catch (Exception $e) {
			$this->logScanFailure(schema: $schema, error: $e);
		}

		return $results;
	}//end scanSchemaTable()

	/**
	 * The objects of one schema linked to the entity that the caller may read.
	 *
	 * @param Schema             $schema The schema declaring the linked type
	 * @param LinkedEntityLookup $lookup The type and entity id looked for
	 *
	 * @return array The readable linked objects
	 */
	private function linkedObjects(Schema $schema, LinkedEntityLookup $lookup): array {
		return $this->readableObjects(
			schema: $schema,
			objects: $this->magicMapper->findByLinkedEntity($schema, $lookup->magicColumn(), $lookup->entityId),
			lookup: $lookup
		);
	}//end linkedObjects()

	/**
	 * Log a magic table that could not be scanned.
	 *
	 * @param Schema    $schema The schema whose table failed
	 * @param Exception $error  The failure
	 *
	 * @return void
	 */
	private function logScanFailure(Schema $schema, Exception $error): void {
		$this->logger->warning(
			'[LinkedEntityService] Error scanning magic table',
			['schema' => $schema->getId(), 'error' => $error->getMessage()]
		);
	}//end logScanFailure()

	/**
	 * The linked objects the caller may read, asked of the object read path per register table.
	 *
	 * The scan itself runs without RBAC or multitenancy, so each row is put to
	 * MagicMapper::filterReadableUuids() (the RBAC + multitenancy filter of
	 * GET /api/objects/{register}/{schema}/{id}); a row it does not admit is
	 * dropped, and the drop is logged so an operator can see a caller probing
	 * other organisations' links (#1534). A failed check admits nothing.
	 *
	 * @param Schema             $schema  The schema the rows belong to
	 * @param ObjectEntity[]     $objects The rows the scan found
	 * @param LinkedEntityLookup $lookup  The type and entity id looked for
	 *
	 * @return ObjectEntity[] The rows the caller may read
	 *
	 * @spec openspec/specs/mail-sidebar/spec.md
	 */
	private function readableObjects(Schema $schema, array $objects, LinkedEntityLookup $lookup): array {
		$readable = [];
		foreach ($this->bucketRowsByRegister(objects: $objects) as $rows) {
			array_push($readable, ...$this->readableRows(schema: $schema, rows: $rows));
		}

		$dropped = (count($objects) - count($readable));
		if ($dropped > 0) {
			$this->logger->info(
				'[LinkedEntityService] Reverse lookup left out linked rows the caller may not read',
				['type' => $lookup->type, 'entityId' => $lookup->entityId, 'schema' => $schema->getId(), 'dropped' => $dropped]
			);
		}

		return $readable;
	}//end readableObjects()

	/**
	 * The rows grouped by their register id, in their original order.
	 *
	 * @param ObjectEntity[] $objects The rows
	 *
	 * @return array<int, ObjectEntity[]> Register id to its rows
	 */
	private function bucketRowsByRegister(array $objects): array {
		$byRegister = [];
		foreach ($objects as $object) {
			$byRegister[(int)$object->getRegister()][] = $object;
		}

		return $byRegister;
	}//end bucketRowsByRegister()

	/**
	 * The rows of one register the caller may read, in their original order.
	 *
	 * @param Schema         $schema The schema the rows belong to
	 * @param ObjectEntity[] $rows   The rows, all of one register and at least one
	 *
	 * @return ObjectEntity[] The readable rows
	 */
	private function readableRows(Schema $schema, array $rows): array {
		$registerId = (int)$rows[0]->getRegister();
		$schemaId = (int)$schema->getId();
		$uuids = array_map(static fn (ObjectEntity $row): string => (string)$row->getUuid(), $rows);
		$admitted = array_flip($this->magicMapper->filterReadableUuids(registerId: $registerId, schemaId: $schemaId, uuids: $uuids));

		return array_values(array_filter($rows, static fn (ObjectEntity $row): bool => isset($admitted[(string)$row->getUuid()]) === true));
	}//end readableRows()

	/**
	 * A reverse-lookup result row for a linked object, with the owning app's detail
	 * route when one is registered in the deep-link registry (null falls the frontend
	 * back to OpenRegister's own page), its record number and its description.
	 *
	 * @param Schema       $schema The object's schema
	 * @param ObjectEntity $object The linked object
	 *
	 * @return array The result row
	 */
	private function objectResult(Schema $schema, ObjectEntity $object): array {
		return [
			'entityType' => 'object',
			'uuid' => $object->getUuid(),
			'name' => $object->getName(),
			'identifier' => $this->recordNumber(object: $object),
			'description' => $this->objectDescription(schema: $schema, object: $object),
			'status' => $this->firstPlainValue(object: $object, fields: ['statusLabel', 'statusPublicLabel', 'statusName']),
			'assignee' => $this->firstPlainValue(object: $object, fields: ['assignee', 'handler']),
			...$this->schemaPlacement(schema: $schema, object: $object),
		];
	}//end objectResult()

	/**
	 * Where a linked object lives: its schema, register and detail link.
	 *
	 * @param Schema       $schema The object's schema
	 * @param ObjectEntity $object The linked object
	 *
	 * @return array The schema, register and url entries of a result row
	 */
	private function schemaPlacement(Schema $schema, ObjectEntity $object): array {
		$schemaId = (int)$schema->getId();

		return [
			'schema' => $schema->getTitle(),
			'schemaId' => $schemaId,
			'schemaIcon' => $schema->getIcon(),
			'register' => (int)$object->getRegister(),
			'url' => $this->deepLink(object: $object, schemaId: $schemaId),
		];
	}//end schemaPlacement()

	/**
	 * The object's description: its own, else the field the schema names as its
	 * description (`objectDescriptionField`), or null.
	 *
	 * @param Schema       $schema The object's schema
	 * @param ObjectEntity $object The linked object
	 *
	 * @return string|null The description
	 */
	private function objectDescription(Schema $schema, ObjectEntity $object): ?string {
		$description = $object->getDescription();
		if (is_string($description) === true && $description !== '') {
			return $description;
		}

		$field = ($schema->getConfiguration()['objectDescriptionField'] ?? null);
		if (is_string($field) === false) {
			return null;
		}

		return $this->nonEmptyString(value: ($object->getObject()[$field] ?? null));
	}//end objectDescription()

	/**
	 * The value when it is a non-empty string, else null.
	 *
	 * @param mixed $value The value
	 *
	 * @return string|null The string, or null
	 */
	private function nonEmptyString(mixed $value): ?string {
		if (is_string($value) === false || $value === '') {
			return null;
		}

		return $value;
	}//end nonEmptyString()

	/**
	 * The object's record number: its `identifier`, `number` or `reference` field,
	 * the first that holds a plain value, or null.
	 *
	 * @param ObjectEntity $object The linked object
	 *
	 * @return string|null The record number
	 */
	private function recordNumber(ObjectEntity $object): ?string {
		return $this->firstPlainValue(object: $object, fields: ['identifier', 'number', 'reference']);
	}//end recordNumber()

	/**
	 * The first of these fields of the object that holds a plain value, or null.
	 *
	 * @param ObjectEntity  $object The linked object
	 * @param array<string> $fields The fields, in order
	 *
	 * @return string|null The value
	 */
	private function firstPlainValue(ObjectEntity $object, array $fields): ?string {
		$data = $object->getObject();
		foreach ($fields as $field) {
			$value = $this->plainValue(value: ($data[$field] ?? null));
			if ($value !== null) {
				return $value;
			}
		}

		return null;
	}//end firstPlainValue()

	/**
	 * A string or integer as a non-empty string, else null.
	 *
	 * @param mixed $value The value
	 *
	 * @return string|null The plain value, or null
	 */
	private function plainValue(mixed $value): ?string {
		if (is_string($value) === false && is_int($value) === false) {
			return null;
		}

		return $this->nonEmptyString(value: (string)$value);
	}//end plainValue()

	/**
	 * The owning app's detail route for an object, or null when none is registered.
	 *
	 * @param ObjectEntity $object   The object, carrying its register id and uuid
	 * @param int          $schemaId The object's schema id
	 *
	 * @return string|null
	 */
	private function deepLink(ObjectEntity $object, int $schemaId): ?string {
		$registerId = (int)$object->getRegister();
		$uuid = $object->getUuid();

		return $this->deepLinkRegistry->resolveUrl(
			registerId: $registerId,
			schemaId: $schemaId,
			objectData: ['uuid' => $uuid, 'register' => $registerId, 'schema' => $schemaId]
		);
	}//end deepLink()

	/**
	 * Scan one entity table (registers, schemas or organisations) for entities linked
	 * to the given entity. A table that cannot be read is logged and yields nothing.
	 *
	 * @param string             $entityType `register`, `schema` or `organisation`
	 * @param LinkedEntityLookup $lookup     The type and entity id looked for
	 *
	 * @return array Array of matching results
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md#requirement-metadata-columns-on-entity-tables
	 */
	private function scanEntityTable(string $entityType, LinkedEntityLookup $lookup): array {
		$results = [];
		try {
			foreach ($this->entitiesOf(entityType: $entityType) as $entity) {
				if ($lookup->isLinkedFrom(entity: $entity) === true) {
					$results[] = $this->entityResult(entityType: $entityType, entity: $entity);
				}
			}
		} catch (Exception $e) {
			$this->logger->warning('[LinkedEntityService] Error scanning ' . $entityType . 's', ['error' => $e->getMessage()]);
		}

		return $results;
	}//end scanEntityTable()

	/**
	 * Every register, schema or organisation.
	 *
	 * @param string $entityType `register`, `schema` or `organisation`.
	 *
	 * @return array
	 */
	private function entitiesOf(string $entityType): array {
		return match ($entityType) {
			'register' => $this->registerMapper->findAll(),
			'schema' => $this->schemaMapper->findAll(),
			default => $this->organisationMapper->findAll(),
		};
	}//end entitiesOf()

	/**
	 * A reverse-lookup result row for a linked register, schema or organisation.
	 *
	 * @param string $entityType `register`, `schema` or `organisation`.
	 * @param object $entity     The entity.
	 *
	 * @return array
	 */
	private function entityResult(string $entityType, object $entity): array {
		return [
			'entityType' => $entityType,
			'uuid' => $entity->getUuid(),
			'name' => $this->entityName(entityType: $entityType, entity: $entity),
		];
	}//end entityResult()

	/**
	 * The display name of a register or schema (its title) or an organisation (its name).
	 *
	 * @param string $entityType `register`, `schema` or `organisation`.
	 * @param object $entity     The entity.
	 *
	 * @return string|null
	 */
	private function entityName(string $entityType, object $entity): ?string {
		if ($entityType === 'organisation') {
			return $entity->getName();
		}

		return $entity->getTitle();
	}//end entityName()

	/**
	 * Validate that the given type is a valid linked entity type.
	 *
	 * Per `cleanup-linked-entity-type-map`, validation flows through:
	 *
	 *   1. `IntegrationRegistry::isValidIntegrationId($type)` — the
	 *      authoritative source.
	 *   2. A small legacy-id allow-list (`legacyLinkedTypeIds()`) so
	 *      pre-cleanup callers passing ids like `mail` (now `email` in
	 *      the registry) or `todos` (now `tasks`) continue to work
	 *      until consumers migrate.
	 *
	 * @param string $type The type to validate
	 *
	 * @throws Exception If the type is invalid
	 *
	 * @return void
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md#requirement-metadata-columns-on-entity-tables
	 * @spec openspec/specs/cleanup-linked-entity-type-map/spec.md "Registry-Driven Behaviour Unchanged"
	 */
	private function validateType(string $type): void {
		if ($this->integrationRegistry->isValidIntegrationId($type) === true) {
			return;
		}

		$legacy = self::legacyLinkedTypeIds();
		if (in_array($type, $legacy, true) === true) {
			return;
		}

		$registered = $this->integrationRegistry->listIds();
		$combined = array_unique(array_merge($legacy, $registered));
		sort($combined);
		throw new Exception(
			sprintf("Invalid linked entity type '%s'. Valid types: %s", $type, implode(', ', $combined))
		);
	}//end validateType()

	/**
	 * Legacy linked-type id allow-list — internal implementation detail.
	 *
	 * Mirrors `Schema::legacyLinkedTypeIds()` (the cleanup also
	 * removed `Schema`'s public linked-types constant). Kept private
	 * and method-form so the values aren't exposed as a public symbol;
	 * new linked-types MUST be added by registering an
	 * `IntegrationProvider`, not by extending this list.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/cleanup-linked-entity-type-map/spec.md "Constants Removed"
	 */
	private static function legacyLinkedTypeIds(): array {
		return ['files', 'mail', 'contacts', 'notes', 'todos', 'calendar', 'talk', 'deck'];
	}//end legacyLinkedTypeIds()
}//end class
