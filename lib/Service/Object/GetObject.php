<?php

/**
 * OpenRegister GetObject Handler
 *
 * Handler class responsible for retrieving objects from the system.
 * This handler provides methods for:
 * - Finding objects by UUID or criteria
 * - Retrieving multiple objects with pagination
 * - Hydrating objects with file information
 * - Filtering and sorting results
 * - Handling search operations
 * - Managing object extensions
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Service\ObjectSource\SourcedTable;
use Exception;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ReadHistoryInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Db\MagicMapper\MagicListRequest;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Handler class for retrieving objects in the OpenRegister application.
 *
 * This handler is responsible for retrieving objects from the database,
 * including handling relations, files, and pagination.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Objects
 * @author    Conduction b.v. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/OpenCatalogi/OpenRegister
 * @version   GIT: <git_id>
 * @copyright 2024 Conduction b.v.
 */
class GetObject
{
    /**
     * Constructor for GetObject handler.
     *
     * @param MagicObjectFinderInterface $objectMapper     Object entity data mapper.
     * @param AuditTrailMapperInterface  $auditTrailMapper Audit trail mapper for logs.
     * @param ReadHistoryInterface       $readHistory      The one read registration (audit trail and AVG log).
     * @param GetObjectSources           $sources          Object-source registry and the logger for its warnings.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    public function __construct(
        private readonly MagicObjectFinderInterface $objectMapper,
        private readonly AuditTrailMapperInterface $auditTrailMapper,
        private readonly ReadHistoryInterface $readHistory,
        private readonly GetObjectSources $sources
    ) {
    }//end __construct()

    /**
     * The object source a read is served from, or null when the schema is
     * served from the magic table (no `x-openregister-object-source`).
     *
     * When a schema declares an object source whose provider is missing or
     * disabled, this logs a warning and returns a binding WITHOUT a provider,
     * so the caller degrades to an empty result instead of reading the database.
     *
     * @param ReadScope $scope The register and schema being read (no schema = magic table).
     *
     * @return ObjectSourceBinding|null The binding, or null for the magic table.
     *
     * @spec openspec/changes/object-source-providers/tasks.md#task-3.1
     */
    private function sourceBinding(ReadScope $scope): ?ObjectSourceBinding
    {
        $schema = $scope->schema;
        $source = $schema?->getObjectSource();
        if ($schema === null || $source === null) {
            return null;
        }

        return new ObjectSourceBinding(
            provider: $this->enabledProvider(schema: $schema, source: $source),
            register: $scope->register,
            schema: $schema
        );
    }//end sourceBinding()

    /**
     * The enabled provider an object-source declaration names, or null (logged) when missing or disabled.
     *
     * @param Schema $schema The schema declaring the object source.
     * @param array  $source The object-source declaration.
     *
     * @return object|null The provider
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function enabledProvider(Schema $schema, array $source): ?object
    {
        $provider = $this->sources->objectSourceRegistry->get($source['provider']);
        if ($provider === null || $provider->isEnabled() === false) {
            $this->sources->logger->warning(
                sprintf(
                    '[ObjectSource] schema "%s" declares object-source provider "%s" but it is missing or disabled — returning empty result',
                    (string) $schema->getSlug(),
                    (string) $source['provider']
                )
            );
            return null;
        }

        return $provider;
    }//end enabledProvider()

    /**
     * Gets an object by its ID, and registers the read on the audit trail unless the request opts out.
     *
     * Pass `audit: false` on the request for machine-to-machine reads inside one
     * operation: the instance setting is all-or-nothing.
     *
     * @param ObjectFindRequest $request The id, extensions, file flag and read flags, `audit` included.
     * @param ReadScope         $scope   The register and schema, either may be absent.
     *
     * @return ObjectEntity The retrieved object.
     *
     * @throws DoesNotExistException If object not found.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    public function find(ObjectFindRequest $request, ReadScope $scope=new ReadScope()): ObjectEntity
    {
        // Object-source delegation: for a schema served from an external source
        // (x-openregister-object-source) the object is fetched live from the
        // provider and never read from the magic table. Absent/denied → 404.
        $source = $this->sourceBinding(scope: $scope);
        if ($source !== null) {
            return $this->findInSource(source: $source, request: $request);
        }

        // Register the read on the audit trail (read-history-on-audit-trail).
        //
        // `audit` is the PER-CALL opt-out. The instance setting is all or
        // nothing, so a bulk synchronisation reading thousands of objects had no
        // way to skip audit without disabling it for user-facing reads too — and
        // read logging is 91% of this instance's audit table (2,864,555 of
        // 3,153,490 rows, in a table carrying 1,596MB of indexes over 1,089MB of
        // data). Machine-to-machine reads inside one operation are not the thing
        // an audit trail exists to record; a person opening an object is.
        //
        // The same row is what "recently opened" (the `_recent` lens) reads
        // back, so this is the only place a view is recorded.
        $audit = ($request->audit === true && self::auditsReads(schema: $scope->schema) === true);

        return $this->withReadRegistered(object: $this->findInTable(request: $request, scope: $scope), audit: $audit);
    }//end find()

    /**
     * Whether reads of a schema's objects go on the audit trail: unless the schema sets `x-openregister-audit-reads: false`.
     *
     * @param Schema|null $schema The schema, when known.
     *
     * @return bool
     *
     * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-every-user-facing-read-of-an-object-is-logged-as-a-read
     */
    private static function auditsReads(?Schema $schema): bool
    {
        if ($schema === null) {
            return true;
        }

        return (($schema->getConfiguration() ?? [])[Schema::AUDIT_READS_ANNOTATION] ?? true) !== false;
    }//end auditsReads()

    /**
     * Fetch one object live from its object source.
     *
     * A provider reads the external store without the caller's rights, so the
     * read check runs here, on the object it answered: a caller who may not read
     * it gets the same "not found" as for an id that does not exist, which is
     * what a native schema answers (its RBAC-filtered query finds nothing). A
     * refusal that differed from a miss would tell anyone probing ids which
     * external rows exist. A read with RBAC off is not checked.
     *
     * @param ObjectSourceBinding $source  The schema's object source.
     * @param ObjectFindRequest   $request The id and whether the caller's read right is checked.
     *
     * @return ObjectEntity The object.
     *
     * @throws DoesNotExistException When the source has no such object, or the caller may not read it.
     *
     * @spec openspec/specs/dbal-virtual-registers/spec.md#requirement-read-access-parity-and-no-enumeration-oracle
     */
    private function findInSource(ObjectSourceBinding $source, ObjectFindRequest $request): ObjectEntity
    {
        $id      = (string) $request->id;
        $virtual = $source->provider?->find(
            source: new SourcedTable(table: new RegisterSchema(register: $source->register, schema: $source->schema), config: $source->config()),
            id: $id
        );
        if ($virtual === null
            || ($request->rbac === true && $this->sources->refusesRead(schema: $source->schema, object: $virtual) === true)
        ) {
            throw new DoesNotExistException(sprintf('Object %s not found', $id));
        }

        return $virtual;
    }//end findInSource()

    /**
     * Read one object from the magic table, hydrating files when asked.
     *
     * @param ObjectFindRequest $request The id and read flags.
     * @param ReadScope         $scope   The register and schema, either may be absent.
     *
     * @return ObjectEntity The object
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function findInTable(ObjectFindRequest $request, ReadScope $scope): ObjectEntity
    {
        $object = $this->objectMapper->find(
            identifier: $request->id,
            register: $scope->register,
            schema: $scope->schema,
            includeDeleted: false,
            _rbac: $request->rbac,
            _multitenancy: $request->multitenancy
        );

        if ($request->files === true) {
            $object = $this->hydrateFiles(object: $object, files: []);
            // TODO.
        }

        return $object;
    }//end findInTable()

    /**
     * Register a read on the audit trail and attach the audit row as the object's last log.
     *
     * An unaudited load (the per-call opt-out, or a schema that does not audit reads)
     * registers nothing.
     *
     * @param ObjectEntity $object The object read.
     * @param bool         $audit  False when this load must not be audited.
     *
     * @return ObjectEntity The object
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function withReadRegistered(ObjectEntity $object, bool $audit): ObjectEntity
    {
        if ($audit === false) {
            return $object;
        }

        $log = $this->readHistory->registerAuditRead(object: $object);
        if ($log !== null) {
            $object->setLastLog($log->jsonSerialize());
        }

        return $object;
    }//end withReadRegistered()

    /**
     * Gets an object by its ID without creating an audit trail: from its object source, or from the magic table.
     *
     * This method is used internally by other operations (like UPDATE) that need to
     * retrieve an object without logging the read action. The request's `audit` flag is not read.
     *
     * @param ObjectFindRequest $request The id, extensions, file flag and read flags.
     * @param ReadScope         $scope   The register and schema, either may be absent.
     *
     * @return ObjectEntity The retrieved object.
     *
     * @throws DoesNotExistException If object not found.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    public function findSilent(ObjectFindRequest $request, ReadScope $scope=new ReadScope()): ObjectEntity
    {
        // Object-source delegation (silent read, no audit) — see find().
        $source = $this->sourceBinding(scope: $scope);
        if ($source !== null) {
            return $this->findInSource(source: $source, request: $request);
        }

        // No audit trail creation - this is a silent read.
        return $this->findInTable(request: $request, scope: $scope);
    }//end findSilent()

    /**
     * Finds all objects matching the given criteria.
     *
     * @param ObjectListRequest $request       The page and filters, register and schema, selection and files flag.
     * @param bool              $_rbac         Whether to apply RBAC checks (default: true).
     * @param bool              $_multitenancy Whether to apply multitenancy filtering (default: true).
     *
     * @return ObjectEntity[]
     *
     * @psalm-return                                   list<ObjectEntity>
     * @SuppressWarnings(PHPMD.BooleanArgumentFlag)    Boolean flags required for flexible API filtering
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    public function findAll(ObjectListRequest $request, bool $_rbac=true, bool $_multitenancy=true): array
    {
        // Object-source delegation: a schema served from an external source
        // lists live from the provider, never the magic table. A missing/disabled
        // provider degrades to an empty list (resolveObjectSource logs it).
        $source = $this->sourceBinding(scope: $request->scope);
        if ($source !== null) {
            return $this->findAllInSource(source: $source, request: $request);
        }

        // Thread the RBAC / multitenancy posture into the filters so the search
        // handler honours them. These are read from the query array downstream;
        // passing them only as method arguments left them silently dropped, so
        // a caller's `_rbac:false` (e.g. installer/system context) had no effect.
        $listRequest = new MagicListRequest(
            table: self::tableOf(scope: $request->scope),
            query: self::postured(query: $request->query, rbac: $_rbac, multitenancy: $_multitenancy),
            ids: $request->selection->ids,
            uses: $request->selection->uses
        );
        $objects     = $this->objectMapper->findAllListed(request: $listRequest);
        return $this->withFilesHydrated(objects: $objects, files: $request->files);
    }//end findAll()

    /**
     * The listing query with the caller's RBAC and multitenancy posture added to its filters.
     *
     * @param ListQuery $query        The caller's page, filters, sort and search.
     * @param bool      $rbac         Whether to apply RBAC checks.
     * @param bool      $multitenancy Whether to apply multitenancy filtering.
     *
     * @return ListQuery The query the search handler reads.
     *
     * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The two postures are flags by nature.
     */
    private static function postured(ListQuery $query, bool $rbac, bool $multitenancy): ListQuery
    {
        return new ListQuery(
            limit: $query->limit,
            offset: $query->offset,
            filters: array_merge($query->filters, ['_rbac' => $rbac, '_multitenancy' => $multitenancy]),
            sort: $query->sort,
            search: $query->search
        );
    }//end postured()

    /**
     * The table a listing reads: its register and schema, or null when either is open.
     *
     * @param ReadScope $scope The register and schema being read.
     *
     * @return RegisterSchema|null The table.
     */
    private static function tableOf(ReadScope $scope): ?RegisterSchema
    {
        if ($scope->register === null || $scope->schema === null) {
            return null;
        }

        return new RegisterSchema(register: $scope->register, schema: $scope->schema);
    }//end tableOf()

    /**
     * List objects live from their object-source provider; a missing provider lists nothing.
     *
     * @param ObjectSourceBinding $source  The provider (null when missing or disabled), register and schema.
     * @param ObjectListRequest   $request The page, filters and ids of the listing.
     *
     * @return array The objects
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function findAllInSource(ObjectSourceBinding $source, ObjectListRequest $request): array
    {
        return $source->provider?->findAll(
            source: new SourcedTable(table: new RegisterSchema(register: $source->register, schema: $source->schema), config: $source->config()),
            query: self::sourceQuery(request: $request)
        ) ?? [];
    }//end findAllInSource()

    /**
     * The listing as an object-source provider reads it.
     *
     * @param ObjectListRequest $request The page, filters and ids of the listing.
     *
     * @return array<string, mixed> The provider query.
     */
    private static function sourceQuery(ObjectListRequest $request): array
    {
        $query = $request->query;
        return [
            'limit'   => $query->limitOrNull(),
            'offset'  => $query->offset,
            'filters' => $query->filters,
            'sort'    => $query->sort,
            'search'  => $query->search,
            'ids'     => $request->selection->ids,
        ];
    }//end sourceQuery()

    /**
     * Hydrate files onto every listed object when asked.
     *
     * @param array $objects The objects.
     * @param bool  $files   Whether to hydrate files.
     *
     * @return array The objects
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function withFilesHydrated(array $objects, bool $files): array
    {
        if ($files === true) {
            return array_map(fn (ObjectEntity $object): ObjectEntity => $this->hydrateFiles(object: $object, files: []), $objects);
        }

        return $objects;
    }//end withFilesHydrated()

    /**
     * Hydrates an object with its file information.
     *
     * @param ObjectEntity $object The object to hydrate.
     * @param array        $files  The files to add to the object.
     *
     * @return ObjectEntity The hydrated object.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function hydrateFiles(ObjectEntity $object, array $files): ObjectEntity
    {
        $objectData = $object->getObject();
        foreach ($files as $file) {
            $propertyName = explode('_', $file->getName())[0];
            if (isset($objectData[$propertyName]) === false) {
                continue;
            }

            $objectData[$propertyName] = self::fileSummary(file: $file);
        }

        $object->setObject($objectData);

        return $object;
    }//end hydrateFiles()

    /**
     * What a hydrated property shows of its file.
     *
     * @param mixed $file The file node.
     *
     * @return array{name: mixed, type: mixed, size: mixed, url: mixed} The summary.
     */
    private static function fileSummary(mixed $file): array
    {
        return [
            'name' => $file->getName(),
            'type' => $file->getMimeType(),
            'size' => $file->getSize(),
            'url'  => $file->getPath(),
        ];
    }//end fileSummary()

    /**
     * Find the whole history of an object, newest first.
     *
     * @param ObjectEntity $object        The object to find logs for
     * @param array|null   $filters       Additional filters to apply
     * @param bool         $_rbac         Whether to apply RBAC checks (default: true).
     * @param bool         $_multitenancy Whether to apply multitenancy filtering (default: true).
     *
     * @return \OCA\OpenRegister\Db\AuditTrail[] Array of log entries
     *
     * @psalm-return array<\OCA\OpenRegister\Db\AuditTrail>
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     * @SuppressWarnings(PHPMD.BooleanArgumentFlag)   Boolean flags required for flexible API filtering
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    public function findLogs(
        ObjectEntity $object,
        ?array $filters=[],
        bool $_rbac=true,
        bool $_multitenancy=true
    ): array {
        // The uuid is the only identity an object keeps across a move: register,
        // schema and numeric id all belong to the table it lives in now.
        unset($filters['object'], $filters['register'], $filters['schema']);
        $filters['object_uuid'] = $object->getUuid();

        return $this->auditTrailMapper->findTrail(query: ListQuery::unbounded(filters: $filters, sort: ['created' => 'DESC']));
    }//end findLogs()
}//end class
