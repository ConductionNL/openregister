<?php

/**
 * GraphQL resolver for OpenRegister.
 *
 * Resolves GraphQL queries, mutations, and fields by delegating
 * to OpenRegister services with RBAC enforcement and DataLoader batching.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\GraphQL
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://OpenRegister.app
 *
 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-must-enforce-schema-level-rbac-via-permissionhandler
 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-must-log-operations-to-the-audit-trail
 * @spec openspec/specs/graphql-api/spec.md#requirement-cross-register-schema-stitching-must-provide-a-unified-graph
 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-resolver-must-reset-state-between-requests
 */

namespace OCA\OpenRegister\Service\GraphQL;

use OCA\OpenRegister\Kernel\Contracts\Core\GraphQLObjectResolverInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyWrite;
use OCA\OpenRegister\Service\Object\TranslationScope;
use GraphQL\Deferred;
use GraphQL\Error\Error;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\EncryptedFieldFilterException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Service\Object\GetObject;
use OCA\OpenRegister\Service\Object\ObjectFindRequest;
use OCA\OpenRegister\Service\Object\ReadScope;
use OCA\OpenRegister\Service\Object\RelationHandler;
use OCA\OpenRegister\Service\Object\RelationLookup;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\BoundedQueryRunInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;

/**
 * Resolves GraphQL queries, mutations, and fields by delegating to OpenRegister services.
 *
 * Handles RBAC enforcement, property-level filtering, DataLoader batching for relations,
 * pagination (offset + cursor), and audit trail integration.
 *
 * @psalm-suppress UnusedClass
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.StaticAccess)
 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
 */
class GraphQLResolver implements GraphQLObjectResolverInterface {

	/**
	 * DataLoader buffer for batching relation UUIDs.
	 *
	 * @var array<string, true>
	 */
	private array $relationBuffer = [];

	/**
	 * Loaded relation objects indexed by UUID.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $relationCache = [];

	/**
	 * Collected partial errors for the current execution.
	 *
	 * @var Error[]
	 */
	private array $partialErrors = [];

	/**
	 * Turns an object into its GraphQL output array.
	 *
	 * @var GraphQLObjectArray
	 */
	private readonly GraphQLObjectArray $arrays;

	/**
	 * Constructor.
	 *
	 * @param GraphQLResolverObjects $objects The object and register collaborators the GraphQL resolver reads and writes through.
	 * @param GraphQLResolverRights  $rights  The schema-level and property-level RBAC collaborators of the GraphQL resolver.
	 * @param GraphQLResolverShaping $shaping The translation and aggregation collaborators that shape a GraphQL result.
	 * @param LoggerInterface        $logger  Logger
	 */
	public function __construct(
		private readonly GraphQLResolverObjects $objects,
		private readonly GraphQLResolverRights $rights,
		private readonly GraphQLResolverShaping $shaping,
		private readonly LoggerInterface $logger,
	) {
		$this->arrays = new GraphQLObjectArray();
	}//end __construct()

	/**
	 * Resolve a single object query.
	 *
	 * @param Schema $schema The register schema
	 * @param array $args Query arguments (id)
	 *
	 * @return array<string, mixed>|null The resolved object data
	 *
	 * @throws Error If object not found or access denied
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-must-enforce-schema-level-rbac-via-permissionhandler
	 */
	#[\Override]
	public function resolveSingle(Schema $schema, array $args): ?array {
		$id = (string) $args['id'];

		// Check schema-level RBAC.
		$this->checkSchemaPermission(schema: $schema, action: 'read');

		try {
			$object = $this->findForRead(schema: $schema, id: $id);

			// Apply property-level RBAC filtering.
			return $this->filterProperties(schema: $schema, item: $object);
		} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
			throw $this->notFoundError(schema: $schema, id: (string) $id);
		}//end try

	}//end resolveSingle()

	/**
	 * Find one object of a schema for a single query, with RBAC, multitenancy and audit.
	 *
	 * @param Schema $schema The register schema
	 * @param string $id     The object id
	 *
	 * @return ObjectEntity The object
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When there is no such object
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-must-enforce-schema-level-rbac-via-permissionhandler
	 */
	private function findForRead(Schema $schema, string $id): ObjectEntity {
		$register = $this->findRegisterForSchema(schema: $schema);

		// Set register/schema context on ObjectService (required for query routing).
		$this->objects->objectService->setRegister($register);
		$this->objects->objectService->setSchema($schema);

		return $this->objects->getObject->find(
			request: new ObjectFindRequest(id: $id, extend: [], files: false, rbac: true, multitenancy: true, audit: true),
			scope: new ReadScope(register: $register, schema: $schema)
		);
	}//end findForRead()

	/**
	 * Resolve a list query with pagination, filtering, and facets.
	 *
	 * @param Schema $schema The register schema
	 * @param array $args Query arguments (filter, sort, search, fuzzy, first, offset, after, facets, selfFilter)
	 * @param array|null $context The resolver context; carries a BoundedRun when the admin query console runs the query
	 *
	 * @return array<string, mixed> The connection result
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-must-enforce-schema-level-rbac-via-permissionhandler
	 */
	#[\Override]
	public function resolveList(Schema $schema, array $args, ?array $context = null): array {
		$this->checkSchemaPermission(schema: $schema, action: 'read');

		$bounded = $this->boundedRun(context: $context);
		$args    = $this->clampedArgs(args: $args, bounded: $bounded);

		$register = $this->findRegisterForSchema(schema: $schema);
		$request  = new ListRequest(schema: $schema, register: $register, args: $args);

		// Multitenancy is handled by the query context (ObjectService checks active org).
		// RBAC is handled by checkSchemaPermission above.
		$result = $this->searchPage(query: $this->searchQuery(request: $request));
		$rows   = $this->visibleRows(schema: $schema, result: $result);

		if ($bounded !== null) {
			$bounded->consume(rows: count($rows));
		}

		$connection = new ListConnection(result: $result, request: $request);

		return $this->aggregations()->addTo(connection: $connection->build(rows: $rows), request: $request);
	}//end resolveList()

	/**
	 * The bounded run the admin query console put in the context, if any.
	 *
	 * An ordinary GraphQL request carries none, so nothing changes for it.
	 *
	 * @param array|null $context The resolver context.
	 *
	 * @return BoundedQueryRunInterface|null The bounded run, or null.
	 */
	private function boundedRun(?array $context): ?BoundedQueryRunInterface {
		$bounded = ($context[BoundedQueryRunInterface::CONTEXT_KEY] ?? null);
		if ($bounded instanceof BoundedQueryRunInterface === true) {
			return $bounded;
		}

		return null;
	}//end boundedRun()

	/**
	 * Cap the page size to the bounded run's remaining rows and refuse past its deadline.
	 *
	 * @param array                         $args    Query arguments.
	 * @param BoundedQueryRunInterface|null $bounded The bounded run, or null.
	 *
	 * @return array The arguments, with `first` clamped for a bounded run.
	 */
	private function clampedArgs(array $args, ?BoundedQueryRunInterface $bounded): array {
		if ($bounded === null) {
			return $args;
		}

		$bounded->assertWithinDeadline();
		$args['first'] = $bounded->clampFirst(requested: (int) ($args['first'] ?? 20));

		return $args;
	}//end clampedArgs()

	/**
	 * The result rows as arrays, with property-level RBAC applied.
	 *
	 * @param Schema $schema The register schema.
	 * @param array  $result The search page.
	 *
	 * @return array<int, array> The visible rows.
	 */
	private function visibleRows(Schema $schema, array $result): array {
		$objects = array_filter(
			($result['results'] ?? []),
			static fn (mixed $item): bool => $item instanceof ObjectEntity === true || is_array(value: $item) === true
		);

		return array_values(array_map(fn ($item): array => $this->filterProperties(schema: $schema, item: $item), $objects));
	}//end visibleRows()

	/**
	 * Point ObjectService at the register and schema, and build the search query.
	 *
	 * @param ListRequest $request The list query.
	 *
	 * @return array<string, mixed> The search query.
	 */
	private function searchQuery(ListRequest $request): array {
		// Set register/schema context on ObjectService (required for QueryHandler routing).
		if ($request->register !== null) {
			$this->objects->objectService->setRegister($request->register);
		}

		$this->objects->objectService->setSchema($request->schema);

		return $this->objects->objectService->buildSearchQuery(
			requestParams: $request->requestParams(),
			register: $request->registerId(),
			schema: $request->schema->getId()
		);
	}//end searchQuery()

	/**
	 * The collaborator running a list query's aggregations.
	 *
	 * @return ListAggregations The aggregations.
	 */
	private function aggregations(): ListAggregations {
		return $this->shaping->aggregations;
	}//end aggregations()

	/**
	 * Resolve a create mutation.
	 *
	 * @param Schema $schema The register schema
	 * @param array $args Mutation arguments (input)
	 *
	 * @return array<string, mixed> The created object data
	 *
	 * @throws Error If access denied or validation fails
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-must-log-operations-to-the-audit-trail
	 */
	#[\Override]
	public function resolveCreate(Schema $schema, array $args): array {
		$this->checkSchemaPermission(schema: $schema, action: 'create');

		$input = $args['input'];
		$this->refuseForbiddenCreate(schema: $schema, input: $input);

		$register = $this->findRegisterForSchema(schema: $schema);

		try {
			return $this->arrays->of(object: $this->objects->objectService->saveObject(
				object: $input,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema))
			));
		} catch (\OCA\OpenRegister\Exception\ValidationException $e) {
			throw $this->validationError(cause: $e);
		}

	}//end resolveCreate()

	/**
	 * Refuse a create that writes a property the caller may not write.
	 *
	 * @param Schema $schema The register schema
	 * @param array  $input  The create input
	 *
	 * @return void
	 *
	 * @throws Error When the input writes a forbidden property
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-must-log-operations-to-the-audit-trail
	 */
	private function refuseForbiddenCreate(Schema $schema, array $input): void {
		$this->refuseForbiddenFields(
			fields: $this->rights->propertyRbac->unauthorizedWrites(
				$schema,
				new PropertyWrite(stored: [], isCreate: true, incoming: $input)
			)
		);
	}//end refuseForbiddenCreate()

	/**
	 * Resolve an update mutation.
	 *
	 * @param Schema $schema The register schema
	 * @param array $args Mutation arguments (id, input)
	 *
	 * @return array<string, mixed> The updated object data
	 *
	 * @throws Error If access denied, not found, or validation fails
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-must-log-operations-to-the-audit-trail
	 */
	#[\Override]
	public function resolveUpdate(Schema $schema, array $args): array {
		$this->checkSchemaPermission(schema: $schema, action: 'update');

		$scope = new ReadScope(register: $this->findRegisterForSchema(schema: $schema), schema: $schema);

		try {
			return $this->saveUpdate(scope: $scope, args: $args);
		} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
			throw $this->notFoundError(schema: $schema, id: (string) $args['id']);
		} catch (\OCA\OpenRegister\Exception\ValidationException $e) {
			throw $this->validationError(cause: $e);
		}//end try

	}//end resolveUpdate()

	/**
	 * Check the incoming fields against the stored record, then save the update.
	 *
	 * @param ReadScope            $scope The register and schema being written.
	 * @param array<string, mixed> $args  The mutation arguments: the object `id` and the incoming `input`.
	 *
	 * @return array<string, mixed> The updated object data
	 *
	 * @throws Error With code FIELD_FORBIDDEN when any field is refused.
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When the object does not exist.
	 * @throws \OCA\OpenRegister\Exception\ValidationException When the input fails validation.
	 */
	private function saveUpdate(ReadScope $scope, array $args): array {
		$this->refuseUnwritableFields(scope: $scope, args: $args);

		return $this->arrays->of(object: $this->objects->objectService->saveObject(
			object: $args['input'],
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $scope->register, schema: $scope->schema),
				uuid: (string) $args['id']
			)
		));
	}//end saveUpdate()

	/**
	 * Refuse an update that writes a property the caller may not write, judged against the stored record.
	 *
	 * @param ReadScope            $scope The register and schema being written.
	 * @param array<string, mixed> $args  The mutation arguments: the object `id` and the incoming `input`.
	 *
	 * @return void
	 *
	 * @throws Error With code FIELD_FORBIDDEN when any field is refused.
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When the object does not exist.
	 *
	 * @spec openspec/specs/graphql-api/spec.md
	 */
	private function refuseUnwritableFields(ReadScope $scope, array $args): void {
		$stored = $this->objects->getObject->find(
			request: new ObjectFindRequest(id: (string) $args['id'], extend: [], files: false, rbac: true, multitenancy: true, audit: false),
			scope: $scope
		);
		$this->refuseForbiddenFields(
			fields: $this->rights->propertyRbac->unauthorizedWrites(
				$scope->schema,
				new PropertyWrite(stored: $stored->getMatchEnvelope(), isCreate: false, incoming: $args['input'])
			)
		);
	}//end refuseUnwritableFields()

	/**
	 * Refuse a write when the property check named fields the caller may not write.
	 *
	 * @param array<int, string> $fields The refused fields.
	 *
	 * @return void
	 *
	 * @throws Error With code FIELD_FORBIDDEN when any field is refused.
	 *
	 * @spec openspec/specs/graphql-api/spec.md
	 */
	private function refuseForbiddenFields(array $fields): void {
		if (empty($fields) === true) {
			return;
		}

		throw new Error(
			'Not authorized to write fields: ' . implode(separator: ', ', array: $fields),
			null,
			null,
			[],
			null,
			null,
			['code' => 'FIELD_FORBIDDEN']
		);
	}//end refuseForbiddenFields()

	/**
	 * Resolve a delete mutation.
	 *
	 * @param Schema $schema The register schema
	 * @param array $args Mutation arguments (id)
	 *
	 * @return bool True if deleted
	 *
	 * @throws Error If access denied or not found
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-must-log-operations-to-the-audit-trail
	 */
	#[\Override]
	public function resolveDelete(Schema $schema, array $args): bool {
		$this->checkSchemaPermission(schema: $schema, action: 'delete');

		try {
			return $this->objects->objectService->deleteObject(deletion: new ObjectDeletion(uuid: $args['id']));
		} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
			throw $this->notFoundError(schema: $schema, id: $args['id']);
		}

	}//end resolveDelete()

	/**
	 * Resolve a relation field using deferred batching (DataLoader pattern).
	 *
	 * @param string $uuid The UUID of the related object
	 *
	 * @return Deferred A deferred value that resolves after batching
	 *
	 * @spec openspec/specs/graphql-api/spec.md
	 */
	public function resolveRelation(string $uuid): Deferred {
		// Add to buffer for batch loading.
		$this->relationBuffer[$uuid] = true;

		return new Deferred(
			function () use ($uuid) {
				// Flush the buffer if not yet loaded.
				if (isset($this->relationCache[$uuid]) === false) {
					$this->flushRelationBuffer();
				}

				return ($this->relationCache[$uuid] ?? null);
			}
		);

	}//end resolveRelation()

	/**
	 * Resolve the _usedBy field for an object.
	 *
	 * @param string $objectUuid The object UUID
	 *
	 * @return array<array<string, mixed>> The referencing objects
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-must-enforce-schema-level-rbac-via-permissionhandler
	 */
	public function resolveUsedBy(string $objectUuid): array {
		$result = $this->objects->relationHandler->getUsedBy(lookup: new RelationLookup(objectId: $objectUuid));
		return $result['results'];
	}//end resolveUsedBy()

	/**
	 * Flush the DataLoader buffer — batch-load all buffered relation UUIDs.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/graphql-api/spec.md
	 */
	private function flushRelationBuffer(): void {
		$uuids = array_keys(array: $this->relationBuffer);
		$this->relationBuffer = [];

		if (empty($uuids) === true) {
			return;
		}

		try {
			$loaded = $this->objects->relationHandler->bulkLoadRelationshipsBatched($uuids);

			foreach ($loaded as $key => $object) {
				$this->relationCache[(string) $key] = $this->arrays->of(object: $object);
			}
		} catch (\Exception $e) {
			$this->logger->warning('GraphQL relation batch load failed: ' . $e->getMessage());
		}

	}//end flushRelationBuffer()

	/**
	 * The NOT_FOUND error for a record of a schema, named by its title or else its slug.
	 *
	 * @param Schema $schema The schema.
	 * @param string $id     The requested id.
	 *
	 * @return Error The error.
	 */
	private function notFoundError(Schema $schema, string $id): Error {
		$schemaTitle = $schema->getTitle();
		if ($schemaTitle === null || $schemaTitle === '') {
			$schemaTitle = $schema->getSlug();
		}

		return self::recordNotFound(type: $schemaTitle, id: $id);
	}//end notFoundError()

	/**
	 * The NOT_FOUND error for a record of a type, as the resolver raises it.
	 *
	 * @param string $type The object type.
	 * @param string $id   The requested id.
	 *
	 * @return Error The GraphQL error, with extension code NOT_FOUND.
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-must-enforce-schema-level-rbac-via-permissionhandler
	 */
	public static function recordNotFound(string $type, string $id): Error {
		return new Error(
			"$type with ID '$id' not found",
			null,
			null,
			[],
			null,
			null,
			['code' => 'NOT_FOUND']
		);
	}//end recordNotFound()

	/**
	 * One page of a list query, RBAC and multitenancy on.
	 *
	 * @param array<string, mixed> $query The search query.
	 *
	 * @return array<string, mixed> The paginated result.
	 *
	 * @throws Error When the query filters or sorts on an encrypted property.
	 *
	 * @spec openspec/specs/field-level-encryption/spec.md#requirement-encrypted-fields-are-excluded-from-search-and-facets
	 */
	private function searchPage(array $query): array {
		try {
			return $this->objects->objectService->searchObjectsPaginated(query: $query, _rbac: true, _multitenancy: true);
		} catch (EncryptedFieldFilterException $e) {
			$extensions = ['code' => 'BAD_REQUEST', 'reason' => $e->getReason(), 'property' => $e->getProperty()];
			throw new Error($e->getMessage(), null, null, [], null, null, $extensions);
		}
	}//end searchPage()

	/**
	 * The VALIDATION_ERROR error for a failed save.
	 *
	 * @param ValidationException $cause The validation failure.
	 *
	 * @return Error The error.
	 */
	private function validationError(ValidationException $cause): Error {
		return new Error($cause->getMessage(), null, null, [], null, $cause, ['code' => 'VALIDATION_ERROR']);
	}//end validationError()

	/**
	 * Check schema-level RBAC permission.
	 *
	 * @param Schema $schema The schema to check
	 * @param string $action The action (read, create, update, delete)
	 *
	 * @return void
	 *
	 * @throws Error If permission denied
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-must-enforce-schema-level-rbac-via-permissionhandler
	 */
	private function checkSchemaPermission(Schema $schema, string $action): void {
		try {
			$this->rights->permissionHandler->checkPermission($schema, $action);
		} catch (NotAuthorizedException $e) {
			throw new Error(
				$e->getMessage(),
				null,
				null,
				[],
				null,
				$e,
				['code' => 'FORBIDDEN']
			);
		}

	}//end checkSchemaPermission()

	/**
	 * Apply property-level RBAC filtering to an object.
	 *
	 * A record is filtered with the rules reading its own metadata; a row that is
	 * already an array is filtered as it is.
	 *
	 * @param Schema                             $schema The schema
	 * @param ObjectEntity|array<string, mixed> $item   The record, or a row
	 *
	 * @return array<string, mixed> The filtered data
	 */
	private function filterProperties(Schema $schema, ObjectEntity|array $item): array {
		$data = $this->readableData(schema: $schema, item: $item);

		// Explicit-reveal values are shown only through the logged single-object reveal.
		$data = $this->rights->reveal->masked($schema, $data);

		return $this->translatedForRender(schema: $schema, data: $data);
	}//end filterProperties()

	/**
	 * The item's data without the fields the caller cannot read (property-level RBAC).
	 *
	 * @param Schema                             $schema The schema
	 * @param ObjectEntity|array<string, mixed> $item   The record, or a row
	 *
	 * @return array<string, mixed> The readable data
	 */
	private function readableData(Schema $schema, ObjectEntity|array $item): array {
		$readable = fn (array $probe): array => $this->rights->propertyRbac->filterReadableProperties($schema, $probe);
		if ($item instanceof ObjectEntity === true) {
			return $item->filterAsRecord(data: $this->arrays->of(object: $item), filter: $readable);
		}

		return $readable($item);
	}//end readableData()

	/**
	 * Collapse language-keyed property values to one string per the request's language chain.
	 *
	 * The register lookup is best-effort; a null register falls back to the [nl, en]
	 * default chain inside the handler.
	 *
	 * @param Schema               $schema The schema
	 * @param array<string, mixed> $data   The readable data
	 *
	 * @return array<string, mixed> The data ready to render
	 */
	private function translatedForRender(Schema $schema, array $data): array {
		$register = null;
		try {
			$register = $this->findRegisterForSchema(schema: $schema);
		} catch (\Throwable $e) {
			$this->logger->debug(
				sprintf('[GraphQLResolver] register lookup for translation context failed: %s', $e->getMessage())
			);
		}

		return $this->shaping->translationHandler->resolveTranslationsForRender(
			objectData: $data,
			scope: new TranslationScope(schema: $schema, register: $register)
		);
	}//end translatedForRender()

	/**
	 * Find the register for a schema.
	 *
	 * @param Schema $schema The schema
	 *
	 * @return Register|null The register
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-cross-register-schema-stitching-must-provide-a-unified-graph
	 */
	private function findRegisterForSchema(Schema $schema): ?Register {
		try {
			return $this->registerHolding(schema: $schema);
		} catch (\Exception $e) {
			$this->logger->warning(
				'Could not find register for schema ' . $schema->getId() . ': ' . $e->getMessage()
			);
		}

		return null;
	}//end findRegisterForSchema()

	/**
	 * The first register that lists the schema.
	 *
	 * Schemas have a register property, but it may be null, so the registers are searched.
	 *
	 * @param Schema $schema The schema
	 *
	 * @return Register|null The register, or null when none lists it
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-cross-register-schema-stitching-must-provide-a-unified-graph
	 */
	private function registerHolding(Schema $schema): ?Register {
		$registers = $this->objects->registerMapper->findAll();
		foreach ($registers as $register) {
			$schemaIds = $register->getSchemas() ?? [];
			if (in_array(needle: $schema->getId(), haystack: $schemaIds) === true) {
				return $register;
			}
		}

		return null;
	}//end registerHolding()

	/**
	 * Get collected partial errors.
	 *
	 * @return Error[]
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-resolver-must-reset-state-between-requests
	 */
	public function getPartialErrors(): array {
		return $this->partialErrors;
	}//end getPartialErrors()

	/**
	 * Reset state for a new request.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-resolver-must-reset-state-between-requests
	 */
	#[\Override]
	public function reset(): void {
		$this->relationBuffer = [];
		$this->relationCache = [];
		$this->partialErrors = [];

	}//end reset()
}//end class
