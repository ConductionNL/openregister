<?php

/**
 * Object service behaviours moved out of ObjectService
 *
 * Lookups, saves, bulk-save bookkeeping and read helpers that ObjectService
 * keeps calling through $this. Moving them to a trait keeps ObjectService's own
 * import list and file-level code small.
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

use OCA\OpenRegister\Db\MagicMapper\BulkUpsertCommand;
use OCA\OpenRegister\Formats\UuidFormat;
use OCA\OpenRegister\Service\Object\OwnIdProperty;
use OCA\OpenRegister\Service\Object\ClientWrite;
use OCA\OpenRegister\Service\Object\SystemOwnedProperties;
use OCA\OpenRegister\Service\Rbac\MaskedWrite;
use OCA\OpenRegister\Service\Rbac\ExplicitRevealRules;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Contract\BulkSaveOptions as PublishedBulkSaveOptions;
use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Dto\DeletionAnalysis;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSaveGuards;
use OCA\OpenRegister\Service\Object\DeletionGraph\ReadableDeletionAnalysis;
use OCA\OpenRegister\Service\Object\ObjectDeleteRequest;
use OCA\OpenRegister\Service\Object\ObjectSaveRun;
use OCA\OpenRegister\Service\Object\SchemaRevalidation;
use OCA\OpenRegister\Kernel\Contracts\Value\BulkBatchDefaults;
use OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions;
use OCA\OpenRegister\Service\Object\ObjectSaveChecks;
use OCA\OpenRegister\Service\Geo\GeoJsonGeometryValidator;
use OCA\OpenRegister\Service\Object\ResultNameCollector;
use OCA\OpenRegister\Service\Object\RetentionDestruction;
use OCA\OpenRegister\Service\Object\ObjectDateValues;
use OCA\OpenRegister\Service\Object\ObjectSourcePageReader;
use OCA\OpenRegister\Service\Object\ObjectSourceQuery;
use OCA\OpenRegister\Exception\SharedMasterDataWriteException;
use OCA\OpenRegister\Exception\WriteRuleRefusedException;
use OCA\OpenRegister\Exception\SchemaNotInRegisterException;
use OCA\OpenRegister\Exception\SchemaSlugCounts;
use OCA\OpenRegister\Service\SharedMasterDataService;
use OCA\OpenRegister\Service\Object\SearchTrailRecorder;
use Symfony\Component\Uid\Uuid;
use OCA\OpenRegister\Service\Object\BulkCacheInvalidator;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\SavedObjectScope;
use OCA\OpenRegister\Service\Object\SavedScopeIds;

/**
 * Methods of ObjectService that moved out unchanged.
 */
trait ObjectServiceOperations
{

    /**
     * The save checks' violations of a sample against the current schema; none
     * without a schema.
     *
     * @param array             $data     The prepared sample.
     * @param ObjectEntity|null $existing The stored object, or null for a create.
     *
     * @return array The violations.
     */
    private function sampleSchemaViolations(array $data, ?ObjectEntity $existing): array
    {
        if ($this->currentSchema === null) {
            return [];
        }

        $checks = $this->container->get(ObjectSaveChecks::class);
        return $checks->violations(object: $data, schema: $this->currentSchema, existing: $existing);
    }//end sampleSchemaViolations()

    /**
     * Writes the object and drops the caches it touches.
     *
     * Lazy folder creation: no file-storage folder is created here. The folder is created
     * on demand on the first upload, which keeps empty folders out of the Files tree and
     * system-created objects out of folders a later editor cannot access.
     *
     * @param ObjectSaveRun $run The save.
     *
     * @return ObjectEntity The saved object.
     *
     * @spec exclude Private step of saveObject(); write behaviour owned by the save handler.
     *
     * @SuppressWarnings(PHPMD.StaticAccess) WritePhaseProbe is a process-wide diagnostics probe, a no-op unless armed.
     */
    private function persistSave(ObjectSaveRun $run): ObjectEntity
    {
        $savedObject = $this->persistObject(object: $run->object, options: ['uuid' => $run->uuid, 'stored' => $run->stored] + $run->options);
        $this->cacheInvalidator()->afterSave(
            saved: new SavedObjectScope(
                object: $savedObject,
                registerId: $this->currentRegister?->getId(),
                schemaId: $this->currentSchema?->getId()
            )
        );

        (new WritePhaseProbe())->mark('persist+events');

        return $savedObject;
    }//end persistSave()

    /**
     * Refuse an API client's write that sets or changes a system-owned property, administrators included.
     *
     * Only the save the object API marked as the client's own is checked, and
     * before defaults are filled, so the payload is what the client sent. A
     * flow, transition, job or cascade writes these properties freely.
     *
     * @param array $object The object data as sent.
     * @param array $write  The `uuid` and `isCreate` of this write.
     *
     * @phpstan-param array<array-key, mixed>              $object
     * @phpstan-param array{uuid: ?string, isCreate: bool} $write
     * @psalm-param   array<array-key, mixed>              $object
     * @psalm-param   array{uuid: ?string, isCreate: bool} $write
     *
     * @return void
     *
     * @throws WriteRuleRefusedException When the client sets or changes a system-owned property.
     *
     * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-system-owned-property-is-written-only-by-the-backend
     */
    private function enforceSystemOwned(array $object, array $write): void
    {
        if ((new ClientWrite())->claim() === false) {
            return;
        }

        $owned = new SystemOwnedProperties();
        if ($owned->of(schema: $this->currentSchema) === []) {
            return;
        }

        $stored = $this->systemOwnedBaseline(object: $object, write: $write);
        self::refuseSystemOwnedViolations(
            violations: $owned->violations(schema: $this->currentSchema, payload: array_diff_key($object, ['@self' => true]), stored: $stored)
        );
    }//end enforceSystemOwned()

    /**
     * Hand the prepared object to the SaveObject handler.
     *
     * @param array $object  The prepared object data.
     * @param array $options The save options with the uuid, the folder id and the row the permission check found.
     *
     * @return ObjectEntity The saved object.
     *
     * @throws Exception If the handler cannot save the object.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function persistObject(array $object, array $options): ObjectEntity
    {
        return $this->saveHandler->saveObject(
            data: $object,
            options: $this->persistOptions(options: $options),
            guards: new ObjectSaveGuards(
                rbac: $options['_rbac'],
                multitenancy: $options['_multitenancy'],
                stored: ($options['stored'] ?? null)
            )
        );
    }//end persistObject()

    /**
     * The id the object data provides (`@self.id`, else `id`), untrimmed; null
     * when it provides none or only whitespace.
     *
     * @param array $object The object data.
     *
     * @return string|null The provided id.
     */
    private function providedObjectId(array $object): string|null
    {
        $providedId = ($object['@self']['id'] ?? OwnIdProperty::identifierCandidate(object: $object, schema: $this->currentSchema));
        // A client can send any JSON type: a number is read as its text, an array or object is no id.
        if (is_int($providedId) === true || is_float($providedId) === true) {
            $providedId = (string) $providedId;
        }

        if (is_string($providedId) === false || empty(trim($providedId)) === true) {
            return null;
        }

        return $providedId;
    }//end providedObjectId()

    /**
     * Put stored explicit-reveal values back where an update sends their mask.
     *
     * @param array       $object The update payload.
     * @param string|null $uuid   The object's uuid.
     * @param ObjectEntity|null $stored The row the permission check of this save found, if any.
     *
     * @return array The payload.
     *
     * @spec openspec/specs/row-field-level-security/spec.md
     *
     * @SuppressWarnings(PHPMD.StaticAccess) ExplicitReveal is a stateless helper over its arguments; there is nothing to inject.
     */
    private function restoreMaskedReveals(array $object, ?string $uuid, ?ObjectEntity $stored=null): array
    {
        $schema = $this->explicitRevealSchema();
        if ($schema === null) {
            return $object;
        }

        $existing = $this->revealBaseline(uuid: $uuid, stored: $stored);
        if ($existing === null) {
            return $object;
        }

        $write = new MaskedWrite(schema: $schema, incoming: $object, stored: $existing->getObject());

        return ExplicitRevealRules::restoreMasked(write: $write);
    }//end restoreMaskedReveals()

    /**
     * The object's repeating-group, completeness and geometry violations against the current schema.
     *
     * @param array $object The object data.
     *
     * @return array{groups: array, incompleteness: array, geometries: array}
     */
    private function declaredShapeViolations(array $object): array
    {
        $incompleteness = $this->notSupplied()->validate(object: $object, schema: $this->currentSchema);
        $groups         = $this->repeatingGroups()->validate(object: $object, schema: $this->currentSchema);

        // A geometry is checked on every write, like the bounds above: a
        // polygon that does not close cannot be searched or drawn, and the
        // schema's hard-validation switch was never meant to allow that.
        $geometries = (new GeoJsonGeometryValidator())->validateObject(object: $object, schema: $this->currentSchema);

        return ['groups' => $groups, 'incompleteness' => $incompleteness, 'geometries' => $geometries];
    }//end declaredShapeViolations()

    /**
     * Normalize date values in object data before validation.
     *
     * For properties with format "date", this accepts datetime strings
     * (e.g. "2024-01-15T10:30:00+02:00" or "2024-01-15 00:00:00") and
     * casts them to date-only strings (e.g. "2024-01-15").
     *
     * @param array $object The object data to normalize.
     *
     * @return array The normalized object data.
     */
    private function normalizeDateValues(array $object): array
    {
        if ($this->currentSchema === null) {
            return $object;
        }

        return (new ObjectDateValues(dates: $this->dateTimeNormalizer))->normalize(
            object: $object,
            properties: $this->currentSchema->getProperties()
        );
    }//end normalizeDateValues()

    /**
     * Run one delete in the scope deleteObject() opened, under the retention sweep's destruction marker when it calls.
     *
     * @param ObjectDeleteRequest $request   The delete and its policy flags.
     * @param bool                $permanent Whether to remove the row for good.
     *
     * @return bool Whether the deletion was successful.
     *
     * @throws \Exception If the delete is refused or fails.
     *
     * @spec openspec/specs/archival-annotation-vocabulary/spec.md
     */
    private function deleteRequested(ObjectDeleteRequest $request, bool $permanent): bool
    {
        if ($request->retentionSweep === true) {
            return (new RetentionDestruction())->run(fn (): bool => $this->deleteWithinScope(request: $request, permanent: $permanent));
        }

        return $this->deleteWithinScope(request: $request, permanent: $permanent);
    }//end deleteRequested()

    /**
     * Refuse a delete or move in a register or schema the caller's organisation only consumes.
     *
     * The organisation boundary answers a read question and lets a consumer of shared
     * master data see the holder's rows. A delete or a move is a write, as for a save.
     *
     * @param int|null $registerId The register deleted from.
     * @param int|null $schemaId   The schema deleted from.
     *
     * @return void
     *
     * @throws SharedMasterDataWriteException When the caller's organisation only consumes either.
     *
     * @spec openspec/specs/saas-multi-tenant/spec.md
     */
    private function rejectSharedMasterDataDelete(?int $registerId, ?int $schemaId): void
    {
        try {
            $shared = $this->container->get(SharedMasterDataService::class);
            $organisations = $this->organisationService->getUserActiveOrganisations();
        } catch (\Throwable $e) {
            // No resolvable organisation means no share can be consumed, as for a save.
            return;
        }

        if ($shared instanceof SharedMasterDataService === false) {
            return;
        }

        $shared->assertWritable(row: new DeclaredRow(table: SharedMasterDataService::REGISTERS, id: $registerId), activeOrgUuids: $organisations);
        $shared->assertWritable(row: new DeclaredRow(table: SharedMasterDataService::SCHEMAS, id: $schemaId), activeOrgUuids: $organisations);
    }//end rejectSharedMasterDataDelete()

    /**
     * Find the schema of a slug search inside its register.
     *
     * @param string   $slug     The schema slug, or the numeric id or UUID of a schema the
     *                           register carries.
     * @param Register $register The register that bounds the lookup.
     *
     * @return Schema The schema.
     *
     * @throws SchemaNotInRegisterException When the register does not carry the slug.
     *
     * @spec openspec/specs/zoeken-filteren/spec.md
     */
    private function schemaWithinRegister(string $slug, Register $register): Schema
    {
        // Resolve schema slug → numeric ID, REGISTER-SCOPED and nothing else. The
        // caller named a register, so the register is the boundary.
        //
        // This previously fell back to an organisation-scoped global find(). That
        // guard is not sufficient: the nine same-slug `anonymizationLink` schemas
        // measured on 2026-08-16 are owned by the SAME application, so an
        // organisation filter still selects the wrong one. Only the register
        // disambiguates them.
        $schemaIds = $register->getSchemas();
        $schema    = $this->schemaAmongIds(identifier: $slug, schemaIds: $schemaIds);
        if ($schema !== null) {
            return $schema;
        }

        throw new SchemaNotInRegisterException(
            schemaSlug: $slug,
            registerId: $register->getId(),
            registerSlug: $register->getSlug(),
            counts: new SchemaSlugCounts(
                candidatesElsewhere: $this->schemaMapper->countBySlug(slug: $slug),
                registerSchemaCount: count($schemaIds)
            )
        );
    }//end schemaWithinRegister()

    /**
     * Record a finished search: its search trail (with the real response time) and the
     * processing log of the objects it read.
     *
     * @param array{0: array<string, mixed>, 1: array<string, mixed>} $search    The scoped search query and the paginated search result.
     * @param float                                                    $startTime When the search started (microtime).
     *
     * @return void
     */
    private function recordSearch(array $search, float $startTime): void
    {
        [$query, $result] = $search;
        (new SearchTrailRecorder(
            searchQueryHandler: $this->search->searchQueryHandler,
            logger: $this->logger
        ))->startedAt(startTime: $startTime)->record(query: $query, result: $result);
        $this->logProcessingReadList(objects: ($result['results'] ?? []), query: $query);
    }//end recordSearch()

    /**
     * Add the UUID-to-name map of a search result's related objects as `@self.names`.
     *
     * A failed lookup leaves an empty map and records the message in `@self.names_error`.
     *
     * @param array<string, mixed> $result The search result.
     *
     * @return array<string, mixed> The result with `@self.names`.
     *
     * @spec openspec/specs/zoeken-filteren/spec.md
     */
    private function attachResultNames(array $result): array
    {
        $resultsToProcess = $result['results'] ?? [];

        $result['@self']['names'] = [];
        if (is_array($resultsToProcess) === false || empty($resultsToProcess) === true) {
            return $result;
        }

        try {
            $collector = new ResultNameCollector(cacheHandler: $this->storage->cacheHandler);
            $result['@self']['names'] = $collector->namesFor(results: $resultsToProcess);
        } catch (\Throwable $e) {
            return $this->withNamesError(result: $result, error: $e);
        }

        return $result;
    }//end attachResultNames()

    /**
     * Read one page of a source-backed schema through its object-source provider.
     *
     * @param Schema $schema The source-backed schema.
     * @param array  $query  The search query (filters/limit/offset).
     *
     * @return array The paginated result.
     *
     * @spec openspec/specs/dbal-virtual-registers/spec.md
     */
    private function readObjectSourcePage(Schema $schema, array $query): array
    {
        $source = $schema->getObjectSource();
        $read   = new ObjectSourceRead(
            schema: $schema,
            query: (new ObjectSourceQuery())->forProvider(query: $query),
            config: ($source['config'] ?? []),
            provider: $this->storage->objectSourceRegistry->get($source['provider'])
        );

        return (new ObjectSourcePageReader(logger: $this->logger))->read(read: $read, register: $this->currentRegister);
    }//end readObjectSourcePage()

    /**
     * A deletion analysis without the objects the signed-in caller cannot read.
     *
     * @param DeletionAnalysis $analysis The analysis of the unscoped integrity walk.
     *
     * @return DeletionAnalysis The analysis with unreadable objects counted per schema.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    #[\Override]
    public function readableDeletionAnalysis(DeletionAnalysis $analysis): DeletionAnalysis
    {
        return (new ReadableDeletionAnalysis(mapper: $this->objectMapper))->analysisFor(analysis: $analysis);
    }//end readableDeletionAnalysis()

    /**
     * Check if a string is in UUID format.
     *
     * @param string $value The value to check.
     *
     * @return bool True if the value matches UUID format.
     */
    private function isUuidFormat(string $value): bool
    {
        return UuidFormat::isCanonical(value: $value);
    }//end isUuidFormat()

    /**
     * The handler's options for one bulk save, on the register and schema openBulkSave() set.
     *
     * @param PublishedBulkSaveOptions $options The register, schema, validation, events and audit choices of the call.
     *
     * @return BulkSaveOptions The options the SaveObjects handler takes.
     *
     * @spec exclude Private step of saveObjects(); write behaviour owned by the SaveObjects handler.
     */
    private function bulkSaveOptions(PublishedBulkSaveOptions $options): BulkSaveOptions
    {
        return new BulkSaveOptions(
            defaults: new BulkBatchDefaults(register: $this->currentRegister, schema: $this->currentSchema),
            validation: $options->validation,
            events: $options->events,
            audit: $options->audit
        );
    }//end bulkSaveOptions()

    /**
     * Drops the caches a bulk save touched.
     *
     * @param array $bulkResult The bulk result of the SaveObjects handler.
     *
     * @phpstan-param array<string, mixed> $bulkResult
     * @psalm-param   array<string, mixed> $bulkResult
     *
     * @return void
     *
     * @spec exclude Private step of saveObjects(); invalidation owned by BulkCacheInvalidator.
     */
    private function invalidateAfterBulkSave(array $bulkResult): void
    {
        $this->bulkCacheInvalidator()->afterBulkSave(
            bulkResult: $bulkResult,
            scope: new SavedScopeIds(
                registerId: $this->currentRegister?->getId(),
                schemaId: $this->currentSchema?->getId()
            )
        );
    }//end invalidateAfterBulkSave()

    /**
     * Append rows to a resolved table without the per-object save pipeline.
     *
     * @param RegisterSchema $table   The register and schema whose table receives the rows.
     * @param array          $objects The objects, in the shape appendObjectsRaw() takes.
     *
     * @return int The number of rows written.
     *
     * @spec exclude Private step of appendObjectsRaw(); the contract is documented there.
     */
    private function appendRawRows(RegisterSchema $table, array $objects): int
    {
        $rows = array_map(
            fn (array $object): array => $this->prepareRawRow(object: $object),
            array_values($objects)
        );

        // The bulk upsert creates a missing table only after a failed statement;
        // creating it up front keeps the first append on the same path as
        // every later one.
        $this->objectMapper->ensureTableForRegisterSchema(register: $table->register, schema: $table->schema);
        $tableName = $this->objectMapper->getTableNameForRegisterSchema(register: $table->register, schema: $table->schema);

        $written = $this->objectMapper->bulkUpsert(
            command: new BulkUpsertCommand(objects: $rows, table: $table, tableName: $tableName, needsPreUpdateState: false)
        );

        return count($written);
    }//end appendRawRows()

    /**
     * The `@self` metadata of one raw row: its uuid (a new one when the row has none)
     * and the expiry, owner and organisation keys the caller passed.
     *
     * @param array<string, mixed> $object A plain row as passed to appendObjectsRaw().
     *
     * @return array<string, mixed> The metadata for the row's `@self`.
     *
     * @spec openspec/specs/data-import-export/spec.md#requirement-raw-append-for-high-volume-writers
     */
    private function rawRowMetadata(array $object): array
    {
        $self = ['uuid' => (string) ($object['uuid'] ?? Uuid::v4()->toRfc4122())];
        foreach (['expires', 'owner', 'organisation'] as $metadataKey) {
            if (array_key_exists($metadataKey, $object) === true) {
                $self[$metadataKey] = $object[$metadataKey];
            }
        }

        return $self;
    }//end rawRowMetadata()

    /**
     * Whether the caller may update one source object of a migration.
     *
     * @param Schema       $schema The source schema.
     * @param ObjectEntity $object The source object.
     *
     * @return bool True when the update permission is granted.
     */
    private function mayUpdateObject(Schema $schema, ObjectEntity $object): bool
    {
        return $this->permissionHandler->hasPermission(
            ask: (new PermissionAsk(schema: $schema, action: 'update'))
                ->askedBy(userId: null, objectOwner: $object->getOwner())
                ->about(object: $object, register: null)
        ) === true;
    }//end mayUpdateObject()

    /**
     * Validate and save one page of a register and schema's objects; an unbounded query processes them all.
     *
     * @param RegisterSchemaRef $table The register and schema ids.
     * @param ListQuery         $query The page: its limit (or unbounded) and offset.
     *
     * @return array{processed: int, updated: int, failed: int, total: int, errors: array} Validation statistics
     *
     * @spec exclude Delegation to ValidationHandler::validateAndSaveObjectsBySchema() with a saveObject callback; handler owns the loop.
     */
    #[\Override]
    public function validateAndSaveTable(RegisterSchemaRef $table, ListQuery $query): array
    {
        return $this->validationHandler->validateAndSaveObjectsBySchema(
            revalidation: new SchemaRevalidation(table: $table, query: $query, saveCallback: [$this, 'saveObject'])
        );
    }//end validateAndSaveTable()
}//end trait
