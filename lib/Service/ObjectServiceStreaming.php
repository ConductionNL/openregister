<?php

/**
 * Streaming and raw writes on ObjectService
 *
 * Streaming saves and raw appends, moved out of ObjectService unchanged.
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

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use Exception;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\BatchOperationStatus;
use OCA\OpenRegister\Service\Object\SaveObject\StreamingSave;
use OCA\OpenRegister\Exception\SchemaNotInRegisterException;
use OCP\AppFramework\Db\DoesNotExistException as OcpDoesNotExistException;

/**
 * Streaming and raw writes on ObjectService.
 */
trait ObjectServiceStreaming
{

    /**
     * Sets the context of one bulk save.
     *
     * The folder-access revalidation cache is bound to this bulk-save call (see saveObject)
     * so mid-request folder mutations are re-validated.
     *
     * @param Register|string|int|null $register The register, when the call names one.
     * @param Schema|string|int|null   $schema   The schema, when the call names one.
     *
     * @return void
     *
     * @spec exclude Private step of saveObjects(); write behaviour owned by the SaveObjects handler.
     */
    private function openBulkSave(Register | string | int | null $register, Schema | string | int | null $schema): void
    {
        $this->discardPendingSchemaRef();
        $this->storage->fileService->resetFolderAccessRevalidationCache();
        $this->applyScope(register: $register, schema: $schema);
    }//end openBulkSave()

    /**
     * Save many objects one row at a time, keeping reference checks O(1).
     *
     * The counterpart to {@see saveObjects()}, and the choice between them is a
     * real trade-off rather than a preference:
     *
     *   saveObjects()          — MagicMapper's ultraFastBulkSave. Fastest
     *                            writes, but it never consults the
     *                            reference-validation cache, so a payload whose
     *                            rows reference each other pays N×M database
     *                            round-trips resolving them.
     *   saveObjectsStreaming() — each row goes through the standard saveObject()
     *                            path, which engages the request-scoped
     *                            reference cache. Second and later occurrences
     *                            of any target UUID resolve from memory, and the
     *                            iterable is consumed lazily so the whole
     *                            payload never has to be resident.
     *
     * So streaming wins on heavily cross-referenced or very large imports and
     * loses on flat ones. Neither is universally correct, which is why the
     * caller picks.
     *
     * Failure isolation differs too: a row that throws is recorded on the
     * returned status and the batch continues, rather than failing the call.
     *
     * @param StreamingSave $save The rows, in the shape saveObject() accepts, and the optional
     *                            register and schema context (entity, id, uuid or slug).
     *
     * @return BatchOperationStatus Per-row outcomes plus reference-cache counters.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    #[\Override]
    public function saveObjectsStreaming(StreamingSave $save): BatchOperationStatus
    {
        return $this->preservingScope(
            operation: fn (): BatchOperationStatus => $this->streamIntoTarget(save: $save)
        );
    }//end saveObjectsStreaming()

    /**
     * Apply the streaming save's register and schema, then stream the rows into them.
     *
     * A STREAMING SAVE SCOPES ITSELF; IT DOES NOT SCOPE THE NEXT CALLER. saveObjectsStreaming()
     * runs this inside preservingScope(), the same contract as saveObject(); see restoreScopeContext().
     *
     * @param StreamingSave $save The rows to stream, the register and schema the caller named, and
     *                            whether the rows are only checked and classified, not written.
     *
     * @return BatchOperationStatus The status of the streamed batch.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     * @spec openspec/changes/archive/2026-11-30-widget-record-import/tasks.md
     */
    private function streamIntoTarget(StreamingSave $save): BatchOperationStatus
    {
        $this->applyScope(register: $save->register, schema: $save->schema);
        return $this->streamIntoContext(objects: $save->rows, dryRun: $save->dryRun);
    }//end streamIntoTarget()

    /**
     * Stream rows into the current register and schema.
     *
     * @param iterable $objects The rows to save.
     * @param bool     $dryRun  Whether the rows are only checked and classified, not written.
     *
     * @return BatchOperationStatus The status of the run.
     *
     * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Carries the streaming save's dry-run mode through.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     * @spec openspec/changes/archive/2026-11-30-widget-record-import/tasks.md
     */
    private function streamIntoContext(iterable $objects, bool $dryRun=false): BatchOperationStatus
    {
        // The reference cache is request-scoped and this call is a logical
        // boundary: verdicts from an earlier batch must not decide this one.
        $this->saveHandler->clearReferenceValidationCache();

        return $this->saveHandler->saveObjectsStreaming(
            save: new StreamingSave(register: $this->currentRegister, schema: $this->currentSchema, rows: $objects, dryRun: $dryRun)
        );
    }//end streamIntoContext()

    /**
     * Append rows to a register+schema table with every safeguard switched OFF.
     *
     * THIS IS THE FAST PATH FOR HIGH-VOLUME, LOW-VALUE WRITERS such as traffic
     * events and telemetry: chunked multi-row INSERT ... ON DUPLICATE KEY UPDATE
     * statements straight into the magic table. It exists because the normal
     * save path costs several queries and side effects PER ROW, and a collector
     * receiving thousands of events a minute can afford neither.
     *
     * WHAT IS SKIPPED, on purpose and without exception:
     *   - RBAC and multitenancy: nobody's permissions are checked. Rows carry
     *     whatever `owner` / `organisation` the caller passes, or NULL, so they
     *     may be invisible to tenant-scoped reads.
     *   - Schema validation: property values are written as given. A value that
     *     does not fit its column fails at the database; a property the table
     *     has no column for is dropped.
     *   - Audit trail: no create/update entry is written, so these rows have no
     *     history, no revert and no hash chain.
     *   - Lifecycle events: no ObjectCreated/ObjectUpdated events, so webhooks,
     *     flows and the search index are not notified.
     *   - Relations, files, computed fields, slugs, cascading and enrichment.
     *
     * THE CALLER TAKES THE AUTHORISATION RESPONSIBILITY. Calling this method is
     * the same declaration as `_rbac: false` on the normal path (ADR-022): the
     * caller has decided who may write here. Use saveObjects() for anything a
     * person will edit, audit or revert.
     *
     * Each `$objects` entry is a plain associative array of property values,
     * plus the optional metadata keys `uuid` (a v4 is generated when absent),
     * `expires` (ISO 8601 string or DateTimeInterface; lands in the indexed
     * `_expires` column that purgeExpiredObjectsRaw() sweeps), `owner` and
     * `organisation`. `_created` and `_updated` are set to now. The service's
     * current register/schema context is left untouched.
     *
     * @param array               $objects  Rows to append, as plain arrays.
     * @param Register|string|int $register The register entity, id, uuid or slug.
     * @param Schema|string|int   $schema   The schema entity, id, uuid or slug, resolved WITHIN the register.
     *
     * @return int The number of rows written.
     *
     * @throws OcpDoesNotExistException     When the register does not exist.
     * @throws SchemaNotInRegisterException When the register does not carry the schema.
     * @throws \OCP\DB\Exception            When the insert fails.
     *
     * @psalm-param   array<int, array<string, mixed>> $objects
     * @phpstan-param array<int, array<string, mixed>> $objects
     *
     * @spec openspec/specs/data-import-export/spec.md#requirement-raw-append-for-high-volume-writers
     */
    #[\Override]
    public function appendObjectsRaw(array $objects, Register|string|int $register, Schema|string|int $schema): int
    {
        if ($objects === []) {
            return 0;
        }

        [$registerEntity, $schemaEntity] = $this->resolveRawTarget(register: $register, schema: $schema);
        return $this->appendRawRows(table: new RegisterSchema(register: $registerEntity, schema: $schemaEntity), objects: $objects);
    }//end appendObjectsRaw()

    /**
     * Hard-delete the rows of a register+schema table whose expiry has passed.
     *
     * The sweep for appendObjectsRaw(). Rows with a NULL `_expires` are never
     * touched. This BYPASSES soft-delete and the audit trail on purpose: raw
     * rows never had an audit trail, so there is nothing to tombstone, and
     * keeping expired telemetry as soft-deleted rows would defeat the
     * retention the expiry expresses. Same responsibility model as the append:
     * the caller has decided that this register+schema holds expiring raw rows.
     *
     * @param Register|string|int $register The register entity, id, uuid or slug.
     * @param Schema|string|int   $schema   The schema entity, id, uuid or slug, resolved WITHIN the register.
     *
     * @return int The number of rows removed; 0 when the table does not exist yet.
     *
     * @throws OcpDoesNotExistException     When the register does not exist.
     * @throws SchemaNotInRegisterException When the register does not carry the schema.
     * @throws \OCP\DB\Exception            When the delete fails.
     *
     * @orphaned-write-capability exclude Declared on ObjectServiceInterface, so
     *          its callers are OTHER APPS and no in-repo call site can exist.
     *          gate-57 counts `->purgeExpiredObjectsRaw(` across lib/ only. Do
     *          NOT satisfy it by adding a route: this bypasses soft-delete and
     *          the audit trail by design, and exposing it over HTTP would hand
     *          any caller an unauditable hard delete of a whole register+schema.
     *          The sweep belongs to the app that owns the expiring rows.
     *
     * @spec openspec/specs/data-import-export/spec.md#requirement-raw-append-for-high-volume-writers
     */
    #[\Override]
    public function purgeExpiredObjectsRaw(Register|string|int $register, Schema|string|int $schema): int
    {
        [$registerEntity, $schemaEntity] = $this->resolveRawTarget(register: $register, schema: $schema);

        return $this->objectMapper->purgeExpired(register: $registerEntity, schema: $schemaEntity);
    }//end purgeExpiredObjectsRaw()

    /**
     * Shape one caller-supplied row for the bulk handler.
     *
     * Metadata moves into `@self`, which is where the handler reads it from;
     * everything else stays a property. Keys the caller did not pass are left
     * to the handler's defaults: NULL owner and organisation, no expiry.
     *
     * @param array<string, mixed> $object A plain row as passed to appendObjectsRaw().
     *
     * @return array<string, mixed> The row in the handler's `@self` + properties shape.
     *
     * @spec openspec/specs/data-import-export/spec.md#requirement-raw-append-for-high-volume-writers
     */
    private function prepareRawRow(array $object): array
    {
        $self = $this->rawRowMetadata(object: $object);

        unset(
            $object['uuid'],
            $object['expires'],
            $object['owner'],
            $object['organisation'],
            $object['@self'],
            $object['object']
        );

        return ['@self' => $self] + $object;
    }//end prepareRawRow()
}//end trait
