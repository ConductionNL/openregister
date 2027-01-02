<?php

/**
 * Object reads on ObjectService
 *
 * Find variants and their logging, moved out of ObjectService unchanged.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Structural move of existing methods, no functional requirement.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Kernel\Contracts\Core\ProcessingReadsInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Contract\ObjectFindOptions as PublishedObjectFindOptions;
use Exception;
use RuntimeException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\GetObject;
use OCA\OpenRegister\Service\Object\ObjectFindRequest;
use OCA\OpenRegister\Service\Object\ObjectFindScope;
use OCA\OpenRegister\Service\Object\ReadScope;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Service\Object\RenderPath;
use OCA\OpenRegister\Service\Object\RenderPreloads;
use OCA\OpenRegister\Service\Object\RenderRequest;
use OCA\OpenRegister\Kernel\Contracts\RenderSelection;
use OCA\OpenRegister\Contract\ObjectSelection;
use OCA\OpenRegister\Service\Object\ObjectListRequest;
use OCA\OpenRegister\Service\Object\AccessFlags;
use OCP\AppFramework\Db\DoesNotExistException as OcpDoesNotExistException;
use TypeError;

/**
 * Object reads on ObjectService.
 */
trait ObjectServiceReads
{

    /**
     * Finds an object by ID or UUID and renders it.
     *
     * @param int|string                      $id            The object ID or UUID.
     * @param PublishedObjectFindOptions|null $options       Register, schema, extend and files, plus `render`
     *                                                       (false when the caller performs its own single render,
     *                                                       e.g. ObjectsController::show(); permission checks and
     *                                                       read logging still run) and `audit` (false for
     *                                                       machine-to-machine reads inside one operation).
     * @param bool                            $_rbac         Whether to apply RBAC checks (default: true).
     * @param bool                            $_multitenancy Whether to apply multitenancy filtering (default: true).
     *
     * @return ObjectEntity|null The rendered object (or the raw entity when `render` is false) or null.
     *
     * @throws Exception If the object is not found.
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     * @SuppressWarnings(PHPMD.CyclomaticComplexity)  Complex permission and context handling requires multiple branches
     * @SuppressWarnings(PHPMD.NPathComplexity)       Multiple optional parameters create many execution paths
     *
     * @spec exclude Facade coordinating GetObject + permission check + RenderObject handlers;
     *   read/RBAC/render behavior owned by object-interactions / rbac-scopes / files-render-extension.
     *
     * @SuppressWarnings(PHPMD.StaticAccess) ObjectFindTarget is a stateless helper over its arguments; there is nothing to inject.
     */
    #[\Override]
    public function find(
        int | string $id,
        ?PublishedObjectFindOptions $options=null,
        bool $_rbac=true,
        bool $_multitenancy=true
    ): ?ObjectEntity {
        $options ??= new ObjectFindOptions();
        $request   = $this->findRequest(id: $id, options: $options)->withAccess(rbac: $_rbac, multitenancy: $_multitenancy);
        $target    = ObjectFindTarget::fromFindOptions(options: $options);
        if ($options->render === false) {
            return $this->findUnrendered(request: $request, target: $target);
        }

        return $this->findRendered(request: $request, target: $target);
    }//end find()

    /**
     * One get-handler lookup for a find() call; both scope parts null means MagicMapper's cross-table search.
     *
     * @param ObjectFindRequest $request The find() call.
     * @param ObjectFindScope   $scope   The scope to look in.
     *
     * @return ObjectEntity The object.
     *
     * @throws OcpDoesNotExistException When the object is not found in that scope.
     * @throws TypeError                When the id is not a string: the get handler reads by string id only.
     *
     * @spec exclude Part of the find() facade; read behaviour owned by object-interactions.
     */
    private function getForFind(ObjectFindRequest $request, ObjectFindScope $scope): ObjectEntity
    {
        if (is_string($request->id) === false) {
            throw new TypeError('GetObject::find(): Argument #1 ($id) must be of type string, '.get_debug_type($request->id).' given');
        }

        return $this->read->getHandler->find(request: $request, scope: new ReadScope(register: $scope->register, schema: $scope->schema));
    }//end getForFind()

    /**
     * The render request for a found object, preloading the current register and schema.
     *
     * @param ObjectFindRequest $request The find request; its `extend` selects what to render.
     *
     * @return RenderRequest
     *
     * @throws RuntimeException When no schema is current.
     */
    private function foundObjectRenderRequest(ObjectFindRequest $request): RenderRequest
    {
        $registers = null;
        if ($this->currentRegister !== null) {
            $registers = [$this->currentRegister->getId() => $this->currentRegister];
        }

        if ($this->currentSchema === null) {
            throw new RuntimeException('Schema must be set before rendering entity.');
        }

        return new RenderRequest(
            selection: new RenderSelection(extend: $request->extend, filter: [], fields: [], unset: []),
            preloads: new RenderPreloads(registers: $registers, schemas: [$this->currentSchema->getId() => $this->currentSchema], objects: []),
            path: new RenderPath(depth: 0, visitedIds: [])
        );
    }//end foundObjectRenderRequest()

    /**
     * Record an AVG processing-log entry for a single object read.
     *
     * Lazily resolves ProcessingLogService from the container (mirrors
     * the audit-trail attribution resolver) so this stays an additive,
     * fail-soft hook with no new constructor dependency and no circular
     * risk. The service itself gates on the schema opt-in and swallows
     * its own errors; the wrapping try/catch is belt-and-braces so a
     * misconfigured container can never break a read.
     *
     * @param ObjectEntity $object The object that was read.
     *
     * @return void
     *
     * @spec openspec/specs/avg-verwerkingsregister/spec.md
     * @spec openspec/specs/avg-verwerkingsregister/spec.md#requirement-reads-of-personal-data-are-registered-through-the-one-read-registration
     */
    private function logProcessingRead(ObjectEntity $object): void
    {
        // Through the one read registration (read-history-on-audit-trail),
        // which delegates to ProcessingLogService unchanged: same opt-in,
        // same storage, same retention, same readers.
        try {
            $this->container->get(ProcessingReadsInterface::class)
                ->registerProcessingRead(object: $object);
        } catch (\Throwable $e) {
            // Fail-soft: read logging never breaks or slows the read path.
            $this->logger->debug(
                message: '[AVG] processing-log read hook skipped',
                context: ['exception' => $e->getMessage()]
            );
        }

    }//end logProcessingRead()

    /**
     * AVG / GDPR read logging for a list or search result.
     *
     * @param mixed                $objects The listed objects; anything but an array is not a list and is skipped.
     * @param array<string, mixed> $query   The query parameters of the list or search.
     *
     * @return void
     *
     * @spec openspec/specs/avg-verwerkingsregister/spec.md#requirement-reads-of-personal-data-are-registered-through-the-one-read-registration
     */
    private function logProcessingReadList(mixed $objects, array $query): void
    {
        if (is_array($objects) === false) {
            return;
        }

        try {
            $this->container->get(ProcessingReadsInterface::class)
                ->registerQueriedRead(objects: $objects, query: $query);
        } catch (\Throwable $e) {
            // Fail-soft: read logging never breaks the list.
            $this->logger->debug(
                message: '[AVG] processing-log list read hook skipped',
                context: ['exception' => $e->getMessage()]
            );
        }
    }//end logProcessingReadList()

    /**
     * Gets an object by its ID without creating an audit trail.
     *
     * Only for a read the audit trail already covers or that serves no one:
     * a re-read inside a write that is itself audited, a system job, or a
     * lookup that hands nothing on. A read whose object is served to a
     * caller uses find(). Every caller in lib/ is listed, with its reason, in
     * tests/Unit/Architecture/UnauditedReadCallersTest.php, which fails on a
     * new one.
     *
     * @param string                          $id            The ID of the object to get.
     * @param PublishedObjectFindOptions|null $options       Register, schema, extend and files; render and audit are ignored.
     * @param bool                            $_rbac         Whether to apply RBAC checks (default: true).
     * @param bool                            $_multitenancy Whether to apply multitenancy filtering (default: true).
     *
     * @return ObjectEntity The retrieved object.
     *
     * @throws Exception If there is an error during retrieval.
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     *
     * @spec exclude Facade variant of find() that skips audit logging; read behavior owned by object-interactions / audit-trail-immutable.
     *
     * @SuppressWarnings(PHPMD.StaticAccess) ObjectFindTarget is a stateless helper over its arguments; there is nothing to inject.
     */
    #[\Override]
    public function findSilent(
        string $id,
        ?PublishedObjectFindOptions $options=null,
        bool $_rbac=true,
        bool $_multitenancy=true
    ): ObjectEntity {
        $options ??= new ObjectFindOptions();
        $request   = $this->findRequest(id: $id, options: $options)->withAccess(rbac: $_rbac, multitenancy: $_multitenancy);

        // The read goes through findWithoutAudit(), so it never writes an audit entry, whatever the options say.
        return $this->findWithoutAudit(request: $request, target: ObjectFindTarget::fromFindOptions(options: $options));
    }//end findSilent()

    /**
     * Find one object without writing an audit row.
     *
     * Same contract as find(), which has restored its context since
     * BUG-OBJ-13. findSilent() differs from find() only in skipping the
     * audit row; there is no reason for it to differ in what it leaves
     * behind. See restoreScopeContext().
     *
     * @param ObjectFindRequest $request What to find and how; its id is a string.
     * @param ObjectFindTarget  $target  The register and schema to find it in.
     *
     * @return ObjectEntity The object.
     *
     * @spec exclude Private step of findSilent(); read behavior owned by the GetObject handler.
     */
    private function findWithoutAudit(ObjectFindRequest $request, ObjectFindTarget $target): ObjectEntity
    {
        return $this->preservingScope(
            operation: function () use ($request, $target): ObjectEntity {
                $this->discardPendingSchemaRef();
                $this->applyScope(register: $target->register, schema: $target->schema);

                return $this->read->getHandler->findSilent(
                    request: $this->unaudited(request: $request),
                    scope: new ReadScope(register: $this->currentRegister, schema: $this->currentSchema)
                );
            }
        );
    }//end findWithoutAudit()

    /**
     * Load the rows of a findAll() call through the handler.
     *
     * The resolved register and schema go along so MagicMapper::findAll does not
     * bail out with "called without register/schema context".
     *
     * @param array       $config The prepared findAll() configuration.
     * @param AccessFlags $access Whether RBAC and multitenancy apply.
     *
     * @return array The object entities.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function loadFindAllRows(array $config, AccessFlags $access): array
    {
        return $this->read->getHandler->findAll(
            request: $this->findAllSelection(config: $config),
            _rbac: $access->rbac,
            _multitenancy: $access->multitenancy
        );
    }//end loadFindAllRows()

    /**
     * The listing a findAll() configuration asks for, scoped to the current register and schema.
     *
     * @param array $config The prepared findAll() configuration.
     *
     * @return ObjectListRequest The handler request.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function findAllSelection(array $config): ObjectListRequest
    {
        return new ObjectListRequest(
            query: new ListQuery(
                limit: ($config['limit'] ?? ListQuery::UNBOUNDED),
                offset: ($config['offset'] ?? null),
                filters: ($config['filters'] ?? []),
                sort: ($config['sort'] ?? []),
                search: ($config['search'] ?? null)
            ),
            scope: new ReadScope(register: $this->currentRegister, schema: $this->currentSchema),
            selection: new ObjectSelection(ids: ($config['ids'] ?? null), uses: ($config['uses'] ?? null)),
            files: ($config['files'] ?? false)
        );
    }//end findAllSelection()

    /**
     * The stored row of a uuid in this register and schema, read without RBAC or multitenancy.
     *
     * A soft-deleted row counts too: the write would land on it.
     *
     * @param string $uuid The uuid.
     *
     * @return ObjectEntity The stored row.
     *
     * @throws \OCP\AppFramework\Db\DoesNotExistException When there is no such row.
     *
     * @spec exclude Private step of hiddenStoredRow(); the unfiltered lookup.
     */
    private function findStoredRowUnfiltered(string $uuid): ObjectEntity
    {
        return $this->objectMapper->find(
            identifier: $uuid,
            register: $this->currentRegister,
            schema: $this->currentSchema,
            includeDeleted: true,
            _rbac: false,
            _multitenancy: false
        );
    }//end findStoredRowUnfiltered()
}//end trait
