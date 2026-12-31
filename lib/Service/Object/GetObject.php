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

use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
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
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
class GetObject
{
    /**
     * Reads served from an external object source.
     *
     * @var GetObjectSourceReads
     */
    private readonly GetObjectSourceReads $sourceReads;

    /**
     * Lists objects from the magic table.
     *
     * @var GetObjectTableListing
     */
    private readonly GetObjectTableListing $listing;

    /**
     * Constructor for GetObject handler.
     *
     * @param MagicObjectFinderInterface $objectMapper     Object entity data mapper.
     * @param GetObjectReadAudit            $audit            Registers reads on the audit trail and reads the trail back.
     * @param GetObjectSources           $sources          Object-source registry and the logger for its warnings.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    public function __construct(
        private readonly MagicObjectFinderInterface $objectMapper,
        private readonly GetObjectReadAudit $audit,
        GetObjectSources $sources
    ) {
        $this->sourceReads = new GetObjectSourceReads(sources: $sources);
        $this->listing     = new GetObjectTableListing(finder: $objectMapper);
    }//end __construct()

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
        $source = $this->sourceReads->binding(scope: $scope);
        if ($source !== null) {
            return $this->sourceReads->find(source: $source, request: $request);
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
        $audit = ($request->audit === true && $this->audit->auditsReads(schema: $scope->schema) === true);

        return $this->audit->withReadRegistered(object: $this->findInTable(request: $request, scope: $scope), audit: $audit);
    }//end find()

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
        $source = $this->sourceReads->binding(scope: $scope);
        if ($source !== null) {
            return $this->sourceReads->find(source: $source, request: $request);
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
        $source = $this->sourceReads->binding(scope: $request->scope);
        if ($source !== null) {
            return $this->sourceReads->findAll(source: $source, request: $request);
        }

        $objects = $this->listing->list(request: $request, posture: ['_rbac' => $_rbac, '_multitenancy' => $_multitenancy]);
        return $this->withFilesHydrated(objects: $objects, files: $request->files);
    }//end findAll()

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
        return $this->audit->findLogs(object: $object, filters: $filters);
    }//end findLogs()
}//end class
