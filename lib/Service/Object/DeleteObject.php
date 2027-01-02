<?php

/**
 * OpenRegister DeleteObject Handler
 *
 * Handler class responsible for removing objects from the system.
 * This handler provides methods for:
 * - Deleting objects from the database
 * - Handling cascading deletes for related objects
 * - Cleaning up associated files and resources
 * - Managing deletion dependencies
 * - Maintaining referential integrity
 * - Tracking deletion operations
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
 *
 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
 */

namespace OCA\OpenRegister\Service\Object;

use Closure;
use Exception;
use JsonSerializable;
use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Dto\DeletionAnalysis;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCA\OpenRegister\Exception\ReferentialIntegrityException;
use OCA\OpenRegister\Service\WritePhaseProbe;
use OCP\AppFramework\Db\DoesNotExistException;
use Psr\Log\LoggerInterface;

/**
 * Handler class for deleting objects in the OpenRegister application.
 *
 * This handler is responsible for deleting objects from the database,
 * including handling cascading deletes and file cleanup.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Objects
 * @author    Conduction b.v. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/OpenCatalogi/OpenRegister
 * @version   GIT: <git_id>
 * @copyright 2024 Conduction b.v.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Delete operations require coordination with multiple services
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Complexity at threshold (50) due to integrity + cascade + audit logic
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)     Integrity + legacy cascade + batched cascade paths live together
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
 */
class DeleteObject {

	/**
	 * Count of cascade-deleted objects from the last deleteObject() call.
	 * Reset at the start of each deleteObject() invocation.
	 *
	 * @var integer
	 */
	private int $lastCascadeCount = 0;

	/**
	 * Cascade targets the archival obligation kept live during the last root delete.
	 *
	 * Reset at the start of each root deleteObject() invocation, exactly like
	 * $lastCascadeCount, so a reader never picks up a previous delete's answer.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $lastRetainedTargets = [];

	/**
	 * Uuids whose delete guards a root delete asked before its cascade ran.
	 *
	 * The delete that follows takes its answer from here instead of asking the
	 * guards (and every other ObjectDeletingEvent listener) a second time.
	 *
	 * @var array<string, true>
	 */
	private array $guardsAsked = [];

	/**
	 * Pure shapes of a cascading delete.
	 *
	 * @var CascadeShapes
	 */
	private readonly CascadeShapes $shapes;

	/**
	 * Deletes objects of sourced (virtual) schemas through their provider.
	 *
	 * @var ExternalObjectDelete
	 */
	private readonly ExternalObjectDelete $externalDelete;

	/**
	 * Writes the removal of one resolved object.
	 *
	 * @var ObjectRemoval
	 */
	private readonly ObjectRemoval $removal;

	/**
	 * What a cascading delete may take, and the refusals.
	 *
	 * @var CascadeScope
	 */
	private readonly CascadeScope $cascadeScope;

	/**
	 * The `cascade: true` children a delete may take.
	 *
	 * @var CascadeChildren
	 */
	private readonly CascadeChildren $cascadeChildren;

	/**
	 * Writes the soft removal of one resolved object.
	 *
	 * @var ObjectSoftRemoval
	 */
	private readonly ObjectSoftRemoval $softRemoval;

	/**
	 * Logger interface
	 *
	 * @var LoggerInterface
	 */
	private LoggerInterface $logger;

	/**
	 * Constructor for DeleteObject handler.
	 *
	 * @param DeletionStore     $store     The object rows, their cache and their folders.
	 * @param DeletionRecording $recording The audit trail, its settings and the deleting user and organisation.
	 * @param DeletionChecks    $checks    The onDelete integrity, cascade-child row rules and acting-human guard.
	 * @param DeletionDelegates $delegates Writable object-source providers and the object-event dispatcher.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function __construct(
		private readonly DeletionStore $store,
		private readonly DeletionRecording $recording,
		private readonly DeletionChecks $checks,
		private readonly DeletionDelegates $delegates=new DeletionDelegates(),
	) {
		$this->shapes          = new CascadeShapes();
		$this->cascadeScope   = new CascadeScope($checks, $recording);
		$this->cascadeChildren = new CascadeChildren($store, $checks, $this->cascadeScope);
		$this->removal         = new ObjectRemoval($store, $recording, $delegates);
		$this->softRemoval     = new ObjectSoftRemoval($store, $recording, $delegates);
		$this->externalDelete  = new ExternalObjectDelete($recording, $delegates);
		$this->logger           = $recording->audit->logger;
	}//end __construct()

	/**
	 * Deletes an object and its associated files.
	 *
	 * @param array|JsonSerializable $object The object to delete.
	 * @param RemovalOptions|null $options The cascade tagging, the permanence and the already-resolved
	 *                                     table; null removes softly with no cascade tagging.
	 *
	 * @return bool Whether the deletion was successful.
	 *
	 * @throws Exception If there is an error during deletion.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	public function delete(array|JsonSerializable $object, ?RemovalOptions $options=null): bool {
		$options    = ($options ?? new RemovalOptions());
		$identifier = $this->deletionIdentifier(object: $object);

		$given  = self::givenDeletionTarget(object: $object, options: $options);
		$target = ($given ?? $this->lookUpDeletionTarget(object: $object, identifier: $identifier));

		// Asked before the folder goes and before the row is marked deleted.
		$this->askGuardsOnce(object: $target->object);

		if ($options->permanent === true) {
			$this->removal->deletePermanently(target: $target);
			return true;
		}

		$this->softRemoval->softDelete(target: $target, cascadeContext: $options->cascadeContext);
		return true;
	}//end delete()

	/**
	 * Ask the object's delete guards, unless a cascade already asked them for this delete.
	 *
	 * @param ObjectEntity $object The object about to be deleted.
	 *
	 * @return void
	 *
	 * @throws HookStoppedException When a delete guard refuses.
	 */
	private function askGuardsOnce(ObjectEntity $object): void {
		$uuid = (string)$object->getUuid();
		if (isset($this->guardsAsked[$uuid]) === false) {
			$this->store->objectEntityMapper->assertDeletable(entity: $object);
		}

		unset($this->guardsAsked[$uuid]);
	}//end askGuardsOnce()

	/**
	 * The deletion target the caller already resolved, when it handed in the
	 * entity together with its register/schema context.
	 *
	 * PERF: callers that already resolved the object AND its register/schema
	 * context (deleteObject() always has both after resolveDeletionContext())
	 * pass them in, skipping a full cross-magic-table re-scan per delete.
	 *
	 * @param array|JsonSerializable $object  The object to delete.
	 * @param RemovalOptions         $options The removal options.
	 *
	 * @return DeletionTarget|null The target, or null when it must be looked up.
	 */
	private static function givenDeletionTarget(array|JsonSerializable $object, RemovalOptions $options): ?DeletionTarget {
		if ($object instanceof ObjectEntity === true && $options->table !== null) {
			return new DeletionTarget(object: $object, register: $options->table->register, schema: $options->table->schema);
		}

		return null;
	}//end givenDeletionTarget()

	/**
	 * The identifier of the object handed to delete().
	 *
	 * The ObjectEntity branch is evaluated first: ObjectEntity does not implement
	 * ArrayAccess, so reading `$object['id']` on it raises a fatal \Error.
	 *
	 * @param array|JsonSerializable $object The object to delete.
	 *
	 * @return string|int The identifier.
	 *
	 * @throws Exception When the supplied data carries no identifier.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function deletionIdentifier(array|JsonSerializable $object): string|int {
		$identifier = null;
		if ($object instanceof ObjectEntity) {
			$identifier = $object->getUuid();
		}

		if (is_array($object) === true) {
			// BUG-OBJ-11: do not assume an 'id' key exists. Fall back to the
			// canonical identifier shapes.
			$identifier = ($object['id'] ?? $object['@self']['id'] ?? $object['uuid'] ?? null);
		}

		if ($identifier === null) {
			throw new Exception('Cannot delete object: no identifier (id/@self.id/uuid) found in the supplied data.');
		}

		return $identifier;
	}//end deletionIdentifier()

	/**
	 * Find the object and its register/schema context across all sources.
	 *
	 * A passed ObjectEntity is kept as the object to delete; only its context is looked up,
	 * and soft-deleted rows are included in that lookup.
	 *
	 * @param array|JsonSerializable $object     The object to delete.
	 * @param string|int             $identifier Its identifier.
	 *
	 * @return DeletionTarget The object with its register and schema.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function lookUpDeletionTarget(array|JsonSerializable $object, string|int $identifier): DeletionTarget {
		$context = $this->store->objectEntityMapper->findAcross(
			find: new MagicIdentifierFind(identifier: $identifier, includeDeleted: ($object instanceof ObjectEntity)),
			_rbac: false,
			_multitenancy: false
		);

		$objectEntity = $context['object'];
		if ($object instanceof ObjectEntity === true) {
			$objectEntity = $object;
		}

		return new DeletionTarget(object: $objectEntity, register: $context['register'], schema: $context['schema']);
	}//end lookUpDeletionTarget()












	/**
	 * Perform pre-flight deletion analysis for an object.
	 *
	 * @param ObjectEntity $object The object to analyze.
	 *
	 * @return DeletionAnalysis The analysis result.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	public function canDelete(ObjectEntity $object): DeletionAnalysis {
		return $this->checks->integrity->analyse(object: $object);
	}//end canDelete()

	/**
	 * Deletes an object by its UUID with optional cascading.
	 *
	 * Performs referential integrity checks before deletion. If the object's schema
	 * has incoming onDelete references from other schemas, walks the dependency graph
	 * to detect blockers (RESTRICT) and apply actions (CASCADE, SET_NULL, SET_DEFAULT).
	 *
	 * @param DeletionRequest $request The register and schema scope, the uuid and the options. With
	 *                                 `scoped` the register and schema resolve to one magic table and the
	 *                                 lookup MUST target only that table: a UUID in another scope raises
	 *                                 DoesNotExistException without touching any row (#1638); otherwise the
	 *                                 legacy cross-table lookup via `findAcross` is used.
	 *                                 `preResolved` lets a bulk caller skip the per-object lookup; it is
	 *                                 ignored unless its uuid matches and both scope values are entities.
	 * @param bool $_rbac Whether to apply RBAC checks (default: true).
	 * @param bool $_multitenancy Whether to apply multitenancy filtering (default: true).
	 *
	 *                        The `permanent` option destroys the row instead of tombstoning it.
	 *                        Default false, which is the soft delete every existing caller already gets.
	 *
	 *                        This is NOT a convenience. A soft delete leaves the row in place with
	 *                        `_deleted` set, and the magic table's `_uuid` unique index carries NO
	 *                        `WHERE _deleted IS NULL` predicate — so the tombstone goes on holding
	 *                        the identifier forever. The create path disagrees: it looks for a
	 *                        conflict with `includeDeleted: false`, finds nothing, and proceeds,
	 *                        only for the write underneath to be refused. The caller is then told
	 *                        `An object with identifier "x" already exists` about an object every
	 *                        read says does not exist (openregister#2459).
	 *
	 *                        That contradiction is survivable for records, which are archived and
	 *                        never re-created under the same identifier. It is fatal for a CLAIM —
	 *                        a lock, a slot, a lease — whose identifier is deliberately a pure
	 *                        function of the thing being claimed, because that is what makes two
	 *                        concurrent claimants collide. Such an identifier cannot be varied per
	 *                        attempt without giving up the mutual exclusion it exists for, so a
	 *                        claim that cannot destroy its own row is a claim that can be taken
	 *                        exactly once, ever. Measured: hydra's sequencer locked
	 *                        `zz-lock-openregister-1561`, released it, and was still refused a
	 *                        fresh claim eight hours later by its own tombstone.
	 *
	 *                        Reserve it for rows whose identifier must become reusable. For
	 *                        anything that is a record, the soft delete is what makes a mistake
	 *                        recoverable, and that remains the default.
	 *
	 * @return bool Whether the deletion was successful.
	 *
	 * @throws ReferentialIntegrityException If deletion is blocked by RESTRICT constraints.
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If `scoped` is set and the UUID is not present
	 *                                                    in the given (register, schema) magic table.
	 * @throws HookStoppedException When a delete guard refuses.
	 * @throws \OCA\OpenRegister\Exception\ActingHumanRefusedException When a machine delete names no human it may act for.
	 * @throws Exception If there is an error during deletion.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 * @spec openspec/specs/object-lifecycle/spec.md
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-machine-write-names-its-acting-human-when-the-instance-or-schema-requires-it-req-sat-006
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) WritePhaseProbe is a process-wide diagnostics probe, a no-op unless armed.
	 */
	public function deleteObject(DeletionRequest $request, bool $_rbac=true, bool $_multitenancy=true): bool {
		// Read-only projection guard: a schema served from an external source
		// (x-openregister-object-source) is read-only — deletes are not allowed,
		// unless the annotation opts in to write-through (see
		// delegateObjectSourceDelete()). Delete RBAC already ran upstream in
		// ObjectService::delete before this dispatch.
		$schema = $request->schema;
		$this->assertActingHuman(schema: $schema);

		if ($schema instanceof Schema && $schema->getObjectSource() !== null) {
			return $this->externalDelete->delete(schema: $schema, request: $request);
		}

		(new WritePhaseProbe())->stamp('del.handler.in');

		// Reset cascade count for root deletions.
		if ($request->options->isRoot() === true) {
			[$this->lastCascadeCount, $this->lastRetainedTargets, $this->guardsAsked] = [0, [], []];
		}

		$context = $this->resolveDeletionContext(request: $request, _rbac: $_rbac, _multitenancy: $_multitenancy);

		(new WritePhaseProbe())->stamp('del.ctx');

		$caller = new DeleteCaller(userId: $request->options->actingUserId, rbac: $_rbac, multitenancy: $_multitenancy, reach: $request->options->reach);

		return $this->deleteResolved(run: new DeletionRun(context: $context, uuid: $request->uuid, caller: $caller), options: $request->options);
	}//end deleteObject()

	/**
	 * A machine delete names the human it acts for, when the instance or schema requires it (REQ-SAT-006).
	 *
	 * @param Register|Schema|int|string|null $schema The request's schema reference.
	 *
	 * @return void
	 */
	private function assertActingHuman(mixed $schema): void {
		$writtenSchema = null;
		if ($schema instanceof Schema) {
			$writtenSchema = $schema;
		}

		$this->checks->actingHuman?->assertMayWrite(schema: $writtenSchema);
	}//end assertActingHuman()

	/**
	 * Run integrity handling for a root deletion, then delete the resolved object.
	 *
	 * @param DeletionRun     $run     The resolved context and the uuid asked for.
	 * @param DeletionOptions $options Whether this is a root deletion and whether it is permanent.
	 *
	 * @return bool Whether the deletion was successful; false when the delete itself failed.
	 *
	 * @throws ReferentialIntegrityException If deletion is blocked by RESTRICT constraints.
	 * @throws HookStoppedException When a delete guard refuses.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) WritePhaseProbe is a process-wide diagnostics probe, a no-op unless armed.
	 */
	private function deleteResolved(DeletionRun $run, DeletionOptions $options): bool {
		// Root deletions: check referential integrity and handle cascade.
		if ($options->isRoot() === true) {
			$integrityResult = $this->handleIntegrityDeletion(run: $run, permanent: $options->permanent);
			if ($integrityResult !== null) {
				return $integrityResult;
			}
		}

		(new WritePhaseProbe())->stamp('del.integrity');

		return $this->deleteOrReportFailure(run: $run, permanent: $options->permanent);
	}//end deleteResolved()

	/**
	 * Delete the resolved object; a failure other than a guard's refusal is logged and answered false.
	 *
	 * @param DeletionRun $run       The resolved context and the uuid asked for.
	 * @param bool        $permanent Whether the object is destroyed instead of tombstoned.
	 *
	 * @return bool Whether the deletion was successful.
	 *
	 * @throws HookStoppedException When a delete guard refuses.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Permanent is the caller's deletion mode, passed through.
	 */
	private function deleteOrReportFailure(DeletionRun $run, bool $permanent): bool {
		try {
			// Pass the already-resolved scope so delete() skips its own re-find.
			return $this->delete(object: $run->object(), options: new RemovalOptions(permanent: $permanent, table: $run->table()));
		} catch (HookStoppedException $e) {
			// A guard's refusal carries its own message and status for the caller.
			throw $e;
		} catch (Exception $e) {
			$this->logDeleteFailed(uuid: $run->uuid, error: $e);
			return false;
		}//end try
	}//end deleteOrReportFailure()

	/**
	 * Log a delete that failed for any reason other than a guard's refusal.
	 *
	 * @param string    $uuid  The object's uuid.
	 * @param Exception $error Why it failed.
	 *
	 * @return void
	 */
	private function logDeleteFailed(string $uuid, Exception $error): void {
		$this->logger->warning(
			message: '[DeleteObject] Delete failed',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'uuid' => $uuid,
				'error' => $error->getMessage(),
			]
		);
	}//end logDeleteFailed()

	/**
	 * Resolve the lookup context for a deletion call.
	 *
	 * Centralises the branch between the pre-resolved entity, the scoped
	 * MagicMapper::find() path (introduced for #1638) and the legacy
	 * `findAcross` cross-table scan.
	 *
	 * @param DeletionRequest $request       The scope, the uuid, `scoped` and `preResolved`.
	 * @param bool            $_rbac         Whether to apply RBAC checks.
	 * @param bool            $_multitenancy Whether to apply multitenancy filtering.
	 *
	 * @return array{object: ObjectEntity, register: Register|int|string, schema: Schema|int|string}
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If `scoped` is set and the UUID is
	 *                                                    not present in the given magic table.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function resolveDeletionContext(DeletionRequest $request, bool $_rbac, bool $_multitenancy): array {
		$given = self::givenContext(request: $request);
		if ($given !== null) {
			return $given;
		}

		// Scoped path: lookup hits exactly one magic table — a UUID in a
		// different scope raises DoesNotExistException. This is the fix for
		// #1638 (cross-scope silent deletes).
		$table = self::concreteTable(request: $request);
		if ($request->options->scoped === true && $table !== null) {
			return $this->findInTable(request: $request, filters: [$_rbac, $_multitenancy]);
		}

		return $this->findAcrossSources(request: $request, filters: [$_rbac, $_multitenancy]);
	}//end resolveDeletionContext()

	/**
	 * Legacy path: cross-table scan via findAcross — still in use by
	 * every unscoped caller. Soft-deprecated; the preferred call site is the
	 * scoped lookup.
	 *
	 * @param DeletionRequest $request The request, naming the uuid.
	 * @param array{bool, bool} $filters Whether to apply RBAC, and whether to apply multitenancy.
	 *
	 * @return array{object: ObjectEntity, register: Register|int|string, schema: Schema|int|string} The found context.
	 */
	private function findAcrossSources(DeletionRequest $request, array $filters): array {
		[$rbac, $multitenancy] = $filters;
		return $this->store->objectEntityMapper->findAcross(
			find: new MagicIdentifierFind(identifier: $request->uuid, includeDeleted: true),
			_rbac: $rbac,
			_multitenancy: $multitenancy
		);
	}//end findAcrossSources()

	/**
	 * Find the object in exactly the request's magic table, deleted rows included.
	 *
	 * @param DeletionRequest   $request The uuid asked for, with a concrete register and schema.
	 * @param array{bool, bool} $filters Whether to apply RBAC, and whether to apply multitenancy.
	 *
	 * @return array{object: ObjectEntity, register: Register, schema: Schema}
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If the UUID is not present in that table.
	 */
	private function findInTable(DeletionRequest $request, array $filters): array {
		// A RegisterSchema, never null: the caller checked that both are concrete entities.
		$table  = self::concreteTable(request: $request);
		$object = $this->store->objectEntityMapper->find(
			identifier: $request->uuid,
			register: $table->register,
			schema: $table->schema,
			includeDeleted: true,
			_rbac: $filters[0],
			_multitenancy: $filters[1]
		);

		return ['object' => $object, 'register' => $table->register, 'schema' => $table->schema];
	}//end findInTable()

	/**
	 * The context of a caller that already resolved the entity, or null.
	 *
	 * PERF: bulk delete performs ONE batched cross-table lookup for all UUIDs
	 * and passes each entity in, so the per-object magic-table scan is skipped.
	 * Defensive: the entity must match the requested uuid and the scope must be
	 * concrete entities.
	 *
	 * @param DeletionRequest $request The scope, the uuid and the pre-resolved entity.
	 *
	 * @return array{object: ObjectEntity, register: Register, schema: Schema}|null The context, or null.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private static function givenContext(DeletionRequest $request): ?array {
		$preResolved = $request->options->preResolved;
		$table       = self::concreteTable(request: $request);
		if ($preResolved === null || $table === null || $preResolved->getUuid() !== $request->uuid) {
			return null;
		}

		return ['object' => $preResolved, 'register' => $table->register, 'schema' => $table->schema];
	}//end givenContext()

	/**
	 * The request's register and schema when both are concrete entities, otherwise null.
	 *
	 * @param DeletionRequest $request The deletion request.
	 *
	 * @return RegisterSchema|null The table.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private static function concreteTable(DeletionRequest $request): ?RegisterSchema {
		if ($request->register instanceof Register && $request->schema instanceof Schema) {
			return new RegisterSchema(register: $request->register, schema: $request->schema);
		}

		return null;
	}//end concreteTable()

	/**
	 * Check every cascade the root delete implies, then run them and the root delete together.
	 *
	 * Returns the deletion result when a cascade ran, or null when the root has neither
	 * onDelete dependents nor `cascade: true` children (the caller then does a simple delete).
	 * Every `cascade: true` child is checked before anything is written: one refused
	 * child refuses the root delete.
	 *
	 * @param DeletionRun $run       The resolved context, the uuid asked for and the caller.
	 * @param bool        $permanent Whether the root is destroyed instead of tombstoned.
	 *
	 * @return bool|null The result, or null if no cascade was needed
	 *
	 * @throws ReferentialIntegrityException If blocked by RESTRICT, or a child is outside its property's table
	 * @throws Exception If a child may not be deleted, or the cascade transaction fails
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) DeletionAnalysis is a stateless helper over its arguments; there is nothing to inject.
	 * WritePhaseProbe is a process-wide diagnostics probe, a no-op unless armed.
	 */
	private function handleIntegrityDeletion(DeletionRun $run, bool $permanent): ?bool {
		$this->askRootGuards(object: $run->object());

		$children = $this->cascadeChildren->permittedCascadeChildren(run: $run);
		$analysis = $this->integrityAnalysis(run: $run);
		if ($analysis === null && $children === []) {
			return null;
		}

		$analysis ??= DeletionAnalysis::empty();
		$this->cascadeScope->refuseUnreachedDependents(run: $run, analysis: $analysis, children: $children);
		$shaped = $this->shapes->withChildren(analysis: $analysis, children: $children);

		return $this->executeIntegrityTransaction(run: $run, analysis: $shaped, children: $children, permanent: $permanent);
	}//end handleIntegrityDeletion()

	/**
	 * The root's onDelete analysis, or null when its schema has no onDelete actions; refused when RESTRICT blocks it.
	 *
	 * @param DeletionRun $run The root and the caller.
	 *
	 * @return DeletionAnalysis|null The analysis.
	 *
	 * @throws ReferentialIntegrityException If blocked by RESTRICT.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) WritePhaseProbe is a process-wide diagnostics probe, a no-op unless armed.
	 */
	private function integrityAnalysis(DeletionRun $run): ?DeletionAnalysis {
		$governed = $this->checks->integrity->governs(schemaId: $run->object()->getSchema());

		(new WritePhaseProbe())->stamp('del.relindex');

		if ($governed === false) {
			return null;
		}

		$analysis = $this->checks->integrity->analyse(object: $run->object());
		if ($analysis->deletable === false) {
			$this->cascadeScope->logAndThrowRestrict(run: $run, analysis: $analysis);
		}

		return $analysis;
	}//end integrityAnalysis()

	/**
	 * The root's guards answer before any child is cascaded away; delete() then skips them.
	 *
	 * @param ObjectEntity $object The root.
	 *
	 * @return void
	 *
	 * @throws HookStoppedException When a delete guard refuses.
	 */
	private function askRootGuards(ObjectEntity $object): void {
		$this->store->objectEntityMapper->assertDeletable(entity: $object);
		$this->guardsAsked[(string)$object->getUuid()] = true;
	}//end askRootGuards()


	/**
	 * Run the cascade and the root deletion within one transaction.
	 *
	 * The `cascade: true` children are cascade targets of the same analysis as the onDelete
	 * dependents: the archival obligation keeps a retained child live, and each child's
	 * audit row names the root delete. A root delete that fails rolls every child back.
	 *
	 * @param DeletionRun                 $run       The resolved context and the uuid asked for.
	 * @param DeletionAnalysis            $analysis  The deletion analysis, with the children as cascade targets.
	 * @param array<string, CascadeChild> $children  The checked `cascade: true` children, keyed by uuid.
	 * @param bool                        $permanent Whether the root is destroyed instead of tombstoned.
	 *
	 * @return bool True if deletion succeeded
	 *
	 * @throws Exception If the transaction fails
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function executeIntegrityTransaction(DeletionRun $run, DeletionAnalysis $analysis, array $children, bool $permanent): bool {
		$result = $this->applyAtomically(
			run: $run,
			work: fn (): bool => $this->applyIntegrityAndDeleteRoot(run: $run, analysis: $analysis, permanent: $permanent)
		);
		if ($result === false) {
			return false;
		}

		$this->softRemoval->invalidateCachesForDeleted(deleted: $this->shapes->withoutRetained(children: $children, retained: $this->lastRetainedTargets));
		return true;
	}//end executeIntegrityTransaction()

	/**
	 * Run the integrity actions and the root delete in one transaction; a rollback is logged.
	 *
	 * @param DeletionRun     $run  The resolved context and the uuid asked for.
	 * @param Closure(): bool $work The integrity actions and the root delete.
	 *
	 * @return bool True if deletion succeeded
	 *
	 * @throws Exception If the transaction fails
	 */
	private function applyAtomically(DeletionRun $run, Closure $work): bool {
		try {
			return $this->checks->integrity->atomically(work: $work);
		} catch (Exception $e) {
			$this->logRollback(run: $run, error: $e);
			throw $e;
		}
	}//end applyAtomically()

	/**
	 * Log that the integrity transaction was rolled back.
	 *
	 * @param DeletionRun $run   The resolved context and the uuid asked for.
	 * @param Exception   $error Why the transaction failed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function logRollback(DeletionRun $run, Exception $error): void {
		$this->logger->error(
			message: '[DeleteObject] Transaction rolled back: cascade or delete failed',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'uuid' => $run->uuid,
				'error' => $error->getMessage(),
			]
		);
	}//end logRollback()

	/**
	 * Who and what a cascade delete of this run is attributed to.
	 *
	 * @param DeletionRun $run The run.
	 *
	 * @return CascadeDeleteOrigin The origin: acting user and organisation, source, trigger schema and evidence window.
	 */
	private function cascadeOrigin(DeletionRun $run): CascadeDeleteOrigin {
		[$userId, $activeOrg] = $this->recording->attribution->actingUser();

		return new CascadeDeleteOrigin(
			userId: $userId,
			root: new CascadeRoot(uuid: $run->uuid, schemaSlug: $run->triggerSlug()),
			organisationId: $activeOrg,
			evidenceUntil: $this->recording->attribution->recoveryWindowEnd(schema: $run->table()?->schema)
		);
	}//end cascadeOrigin()

	/**
	 * Apply the integrity actions and delete the root, counting the cascade.
	 *
	 * @param DeletionRun      $run       The resolved context and the uuid asked for.
	 * @param DeletionAnalysis $analysis  The deletion analysis, with the children as cascade targets.
	 * @param bool             $permanent Whether the root is destroyed instead of tombstoned.
	 *
	 * @return bool True if deletion succeeded
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function applyIntegrityAndDeleteRoot(DeletionRun $run, DeletionAnalysis $analysis, bool $permanent): bool {
		$integrityResult = $this->checks->integrity->apply(analysis: $analysis, origin: $this->cascadeOrigin(run: $run));

		// A RETAINED RECORD STAYS LIVE EVEN WHEN ITS PARENT GOES, so it is not
		// a cascade casualty and must not be counted as one.
		$this->lastRetainedTargets = $integrityResult['retained'];
		$this->lastCascadeCount    = $this->shapes->cascadeCount(analysis: $analysis, retained: count($this->lastRetainedTargets));

		return $this->delete(
			object: $run->object(),
			options: new RemovalOptions(
				cascadeContext: $this->shapes->buildCascadeContext(run: $run, analysis: $analysis),
				permanent: $permanent,
				table: $run->table()
			)
		);
	}//end applyIntegrityAndDeleteRoot()





















	/**
	 * Get the count of cascade-deleted objects from the last deleteObject() call.
	 *
	 * This includes objects deleted via referential integrity CASCADE actions.
	 * Does not include the root object itself (which is counted separately).
	 *
	 * @return int The number of cascade-deleted objects.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function getLastCascadeCount(): int {
		return $this->lastCascadeCount;
	}//end getLastCascadeCount()

	/**
	 * Get the cascade targets the archival obligation kept live in the last root delete.
	 *
	 * The parent delete proceeded; these records did not go with it. Each entry
	 * names the record, the ground it was kept on and what the reader does next,
	 * so a caller can report the retention rather than leave it to a log line.
	 *
	 * @return array<int, array<string, mixed>> One report per retained record, empty when none.
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md
	 */
	public function getLastRetainedCascadeTargets(): array {
		return $this->lastRetainedTargets;
	}//end getLastRetainedCascadeTargets()







}//end class
