<?php

/**
 * The data-access surface OpenRegister publishes to consuming apps.
 *
 * @license EUPL-1.2
 * @copyright Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Contract;

use OCP\IUser;

/**
 * OpenRegister's object store, as a consuming app sees it (ADR-022, ADR-083).
 *
 * ## Why this exists
 *
 * A leaf app cannot mock what it cannot load. OpenRegister's concrete classes
 * are absent from a leaf app's standalone composer test environment, so every
 * consuming app either reaches through an untyped `ContainerInterface` --
 * hiding the dependency from readers and tooling alike -- or hand-rolls a
 * double.
 *
 * The doubles are not a hypothetical cost. Measured 2026-08-14, TEN of the
 * sixteen consuming apps already ship one:
 *
 *     opencatalogi 13   docudesk 12   openbuild 12   openconnector 10
 *     hermiq        8   pipelinq  7
 *     softwarecatalog, zaakafhandelapp, scholiq, decidesk: 0
 *
 * Against a real class of 88 methods. Their UNION is 23 -- ten files, ten
 * maintainers, and between them barely a quarter of the surface. The four
 * declaring zero methods are empty shells: they satisfy a type-hint and
 * nothing else, so any call through them is unchecked by construction.
 *
 * That is what this interface replaces: one definition, owned by the app that
 * implements it, which cannot drift from the implementation without PHP
 * refusing to declare the class.
 *
 * ## Scope is measured, not guessed
 *
 * The first draft of this file carried the eight most-called methods. Counted
 * per CALL that looked convincing; counted per CLASS it was not, because a
 * class can only type-hint the interface if EVERY method it calls is on it:
 *
 *     8 methods  ->  587 of 1001 consumer classes ( 58%)
 *
 * 414 classes -- the apps that would have had to keep their container hop --
 * were invisible in the per-call ranking. Re-measured per class, resolving the
 * receiver to OpenRegister's `ObjectService` (two apps ship a local class of
 * the same name, which the first count silently folded in):
 *
 *     829 consumer classes call 28 distinct methods.
 *
 * This interface declared 25 of them, covering 819 of the 829 classes (98.8%).
 * `patchObject()` was added afterwards and is the 26th. It is NOT part of that
 * measurement — no consumer called it, because it was not reachable through
 * this contract. It is published because `updateObject()` REPLACES, so a
 * consumer holding a partial payload had no correct method to call and either
 * hand-rolled read-merge-write or silently erased the fields it omitted.
 * `appendObjectsRaw()` and `purgeExpiredObjectsRaw()` were added 2026-09-04
 * for the traffic-analytics collector, which writes thousands of rows a
 * minute that no person edits: the normal save path's per-row RBAC, audit,
 * validation and events are exactly the cost it cannot pay. They are the raw
 * bulk path made reachable through the contract, and they carry the same
 * responsibility model as `_rbac: false`.
 * The four it omits are omitted for a reason, and the ten classes they hold
 * back are listed rather than left to be discovered:
 *
 *     renderEntity()     takes a concrete `ObjectEntity`. An interface
 *                        parameter of `ObjectEntityInterface` would be WIDER
 *                        than the implementation accepts, which PHP rejects.
 *                        Widening the implementation instead is a real change
 *                        with real risk, so it is a separate decision.
 *                        Blocks 5: opencatalogi PublicationsController,
 *                        openconnector SynchronizationService, zaakafhandelapp
 *                        ZGWZaak{Lifecycle,Validation}Service and ZGWLogicService.
 *     getMapper()        returns ObjectServiceMapperAdapter -- an OpenRegister
 *                        type. It is an escape hatch that leaks the
 *                        implementation whatever we do here. Blocks 3:
 *                        openconnector EndpointService, LtiNrpsService,
 *                        PdokConnector.
 *     getOpenRegisters() is not ours. It is declared on zaakafhandelapp's OWN
 *                        `ObjectService` -- a locator returning this service.
 *                        Two apps ship a local class of that name, which is
 *                        why receiver resolution matters here. Blocks 3
 *                        openconnector classes, all of which mean their own.
 *     getLockInfo()      is not a method of ObjectService at all; it lives on
 *                        LockHandler. openbuild's VersionPromotionService
 *                        calls it on an ObjectService-typed property and
 *                        suppressed the resulting PHPStan `method.notFound`.
 *                        Wrapped in `catch (Throwable)`, so it has been
 *                        silently returning null rather than locking. Blocks 1,
 *                        and wants fixing on its own terms.
 *
 * ## Types
 *
 * Parameters are narrowed to what a consumer can express -- identifiers, not
 * OpenRegister entities. PHP's parameter contravariance lets the
 * implementation go on accepting `Register|Schema` objects as well, so nothing
 * inside OpenRegister changes.
 *
 * Returns are the entity INTERFACE, satisfied covariantly by the concrete
 * `ObjectEntity`.
 *
 * The option and result values (`ObjectSaveOptions`, `BulkSaveOptions`,
 * `ObjectFindOptions`, `ObjectDeletion`, `ObjectPatch`, `LockRequest`,
 * `UnlockRequest`, `ObjectValidationVerdict`) are this namespace's own
 * classes, so a consuming app needs nothing beyond this directory. The
 * deprecated `Kernel\Contracts\Value\` names extend them: a consumer passing
 * either is accepted, and `validateObject()` may return the old subclass,
 * which is both. An implementation or test double must type these
 * parameters with the names here (or wider); one still typed with the old
 * Kernel names is narrower than this interface and fatals at class load.
 * The two defaults (`saveObject()`, `saveObjects()`) still build the
 * deprecated names, so a call that omits them, and a generated mock of this
 * interface, passes exactly the value it passed before; they move to the
 * published names with the consuming apps (task 7.3).
 *
 * `saveObject()` takes `array`, not `array|ObjectEntityInterface`. The
 * implementation accepts `array|ObjectEntity`, and `array|ObjectEntity` is
 * NARROWER than `array|ObjectEntityInterface` -- so declaring the union here
 * makes OpenRegister's own class illegal. A compatibility probe caught that
 * before this shipped.
 *
 * ## RBAC
 *
 * `$_rbac` and `$_multitenancy` are part of the contract, not an
 * implementation detail. ADR-022 makes OpenRegister the authorisation boundary
 * for object access; a consumer passing `_rbac: false` is declaring that
 * OpenRegister is NOT authorising the call, and gate-7 reads it that way.
 *
 * ## Changing this file
 *
 * Widening the contract is a deliberate act and should follow a measurement,
 * not a convenience. Narrowing it is a BC break for every consuming app.
 *
 * ## Suppressions
 *
 * The same three PHPMD rules `ObjectService` itself already suppresses, for the
 * same reasons, because THIS FILE CANNOT DIFFER FROM THE SIGNATURES IT
 * DESCRIBES. Splitting `saveObject()` into flag-free methods here would simply
 * make the interface no longer implementable.
 *
 * `$_rbac` and `$_multitenancy` in particular are not incidental flags: ADR-022
 * makes them the authorisation boundary, and gate-7 reads `_rbac: false` as a
 * consumer declaring it has taken that responsibility on. They belong in the
 * contract precisely because they are load-bearing.
 *
 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)   RBAC and multitenancy flags — see above.
 * @SuppressWarnings(PHPMD.ExcessiveParameterList) Mirrors ObjectService::saveObject().
 * @SuppressWarnings(PHPMD.ExcessivePublicCount)  28 methods: 26 measured (see Scope above) plus the two raw entry points.
 */
interface ObjectServiceInterface {

	/**
	 * Persist an object, creating or updating it.
	 *
	 * @param array             $object        The object to store.
	 * @param ObjectSaveOptions $options       The register and schema (id, UUID or slug), the object
	 *                                         UUID, the relations to expand on the result, the files
	 *                                         uploaded alongside the object, the save policy (events,
	 *                                         validation, insert-only) and the explicit acting user
	 *                                         (null uses the session).
	 * @param bool              $_rbac         Apply register RBAC.
	 * @param bool              $_multitenancy Apply organisation scoping.
	 *
	 * @return ObjectEntityInterface The stored object.
	 */
	public function saveObject(
		array $object,
		ObjectSaveOptions $options=new \OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions(),
		bool $_rbac=true,
		bool $_multitenancy=true
	): ObjectEntityInterface;

	/**
	 * Scope subsequent calls to a register.
	 *
	 * @param string|int $register Register id, UUID or slug.
	 *
	 * @return static This service, for chaining.
	 */
	public function setRegister(string|int $register): static;

	/**
	 * Find a single object by id, UUID or slug.
	 *
	 * @param int|string             $id            Object id, UUID or slug.
	 * @param ObjectFindOptions|null $options       Register, schema, extend, files, render and audit.
	 * @param bool                   $_rbac         Apply register RBAC.
	 * @param bool                   $_multitenancy Apply organisation scoping.
	 *
	 * @return ?ObjectEntityInterface The object, or null when absent or not permitted.
	 */
	public function find(
		int|string $id,
		?ObjectFindOptions $options=null,
		bool $_rbac=true,
		bool $_multitenancy=true
	): ?ObjectEntityInterface;

	/**
	 * Find every object matching a configuration.
	 *
	 * @param array $config        Filters, limit, offset, sort and search.
	 * @param bool  $_rbac         Apply register RBAC.
	 * @param bool  $_multitenancy Apply organisation scoping.
	 *
	 * @return array The matching objects.
	 */
	public function findAll(
		array $config=[],
		bool $_rbac=true,
		bool $_multitenancy=true
	): array;

	/**
	 * Scope subsequent calls to a schema.
	 *
	 * @param string|int $schema Schema id, UUID or slug.
	 *
	 * @return static This service, for chaining.
	 */
	public function setSchema(string|int $schema): static;

	/**
	 * Search objects with a query.
	 *
	 * @param array         $query         The search query.
	 * @param bool          $_rbac         Apply register RBAC.
	 * @param bool          $_multitenancy Apply organisation scoping.
	 * @param SearchOptions $options       The ids and uses to restrict to, and the views to apply.
	 *
	 * @return array|int Results, or a count when the query asks for one.
	 */
	public function searchObjects(
		array $query=[],
		bool $_rbac=true,
		bool $_multitenancy=true,
		SearchOptions $options=new SearchOptions()
	): array|int;

	/**
	 * Delete an object by UUID.
	 *
	 * @param ObjectDeletion $deletion        The object UUID, the optional register and schema scope,
	 *                                        the explicit acting user (null uses the session) and
	 *                                        whether to delete permanently instead of soft-deleting.
	 * @param bool           $_rbac           Apply register RBAC.
	 * @param bool           $_multitenancy   Apply organisation scoping.
	 * @param bool           $_retentionSweep Run as part of a retention sweep.
	 *
	 * @return bool True when the object was deleted.
	 */
	public function deleteObject(
		ObjectDeletion $deletion,
		bool $_rbac=true,
		bool $_multitenancy=true,
		bool $_retentionSweep=false
	): bool;

	/**
	 * Search objects and return a paginated result set.
	 *
	 * @param array         $query         The search query.
	 * @param bool          $_rbac         Apply register RBAC.
	 * @param bool          $_multitenancy Apply organisation scoping.
	 * @param SearchOptions $options       The ids and uses to restrict to, the views to apply and
	 *                                     the deleted flag echoed in the result metadata.
	 *
	 * @return array Results plus pagination metadata.
	 */
	public function searchObjectsPaginated(
		array $query=[],
		bool $_rbac=true,
		bool $_multitenancy=true,
		SearchOptions $options=new SearchOptions()
	): array;

	/**
	 * Search objects by register and schema SLUG.
	 *
	 * Resolves the slugs to ids first. `findAll()` and `searchObjects()` take
	 * NUMERIC ids and return nothing for a slug, silently -- which is why this
	 * method exists and why it is on the contract.
	 *
	 * @param RegisterSchemaSlugs $target        The register slug and the schema slug.
	 * @param array               $filters       Equality filters.
	 * @param bool                $_rbac         Apply register RBAC.
	 * @param bool                $_multitenancy Apply organisation scoping.
	 *
	 * @return array|int The matching objects, or a count.
	 */
	public function searchObjectsBySlug(
		RegisterSchemaSlugs $target,
		array $filters=[],
		bool $_rbac=true,
		bool $_multitenancy=true
	): array|int;

	/**
	 * Drop the register/schema scope set by setRegister()/setSchema().
	 *
	 * @return void
	 */
	public function clearCurrents(): void;

	/**
	 * Translate raw request parameters into a search query.
	 *
	 * @param array                 $requestParams Raw request parameters.
	 * @param int|string|array|null $register      Register id, UUID or slug.
	 * @param int|string|array|null $schema        Schema id, UUID or slug.
	 * @param ?array                $ids           Restrict the search to these ids.
	 *
	 * @return array The search query.
	 */
	public function buildSearchQuery(
		array $requestParams,
		int|string|array|null $register=null,
		int|string|array|null $schema=null,
		?array $ids=null
	): array;

	/**
	 * Persist many objects in one bulk operation.
	 *
	 * Update semantics: a row whose uuid names a stored object updates it with
	 * the properties the row carries (an explicit null clears one) and keeps
	 * every property the row omits, whatever else is in the batch (the result
	 * says `updateMode: "merge"`). saveObject() replaces instead and
	 * patchObject() merges. Properties the schema does not declare are not
	 * stored; the result lists them per uuid under `droppedProperties`.
	 *
	 * @param array           $objects       The objects to store.
	 * @param BulkSaveOptions $options       The register and schema for rows that name none (id, UUID
	 *                                       or slug), whether to validate against the schema, whether
	 *                                       to emit events for each object, and whether to write
	 *                                       audit-trail entries.
	 * @param bool            $_rbac         Apply register RBAC.
	 * @param bool            $_multitenancy Apply organisation scoping.
	 *
	 * @return array The stored objects.
	 */
	public function saveObjects(
		array $objects,
		BulkSaveOptions $options=new \OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions(),
		bool $_rbac=true,
		bool $_multitenancy=true
	): array;

	/**
	 * Append rows with every safeguard switched OFF.
	 *
	 * No RBAC, no multitenancy, no validation, no audit trail, no lifecycle
	 * events, no search index, no relations, no files. Calling it is the same
	 * declaration as `_rbac: false`: the caller has taken the authorisation
	 * responsibility. It exists for high-volume, low-value rows such as traffic
	 * events and telemetry; use saveObjects() for anything a person will edit,
	 * audit or revert.
	 *
	 * Each row is a plain property map plus the optional metadata keys `uuid`
	 * (generated when absent), `expires` (ISO 8601 or DateTimeInterface, swept
	 * by purgeExpiredObjectsRaw()), `owner` and `organisation`.
	 *
	 * @param array      $objects  Rows to append, as plain arrays.
	 * @param string|int $register Register id, uuid or slug.
	 * @param string|int $schema   Schema id, uuid or slug, resolved within the register.
	 *
	 * @return int The number of rows written.
	 *
	 * @contract-shift announced — openregister#3406 names the fleet test doubles that
	 * must declare this method or fatal at class load: pipelinq
	 * tests/Stubs/Service/ObjectService.php (with its paired
	 * tests/Stubs/Contract/ObjectServiceInterface.php) and shillinq
	 * tests/Unit/Service/Support/{InMemoryObjectServiceStub,DuckObjectServiceAdapter}.php.
	 * createMock() sites are unaffected. The break lands on the
	 * `conduction/hydra-gates` RELEASE carrying this contract, not on this
	 * merge, because leaf apps read it from vendor/: land the doubles before
	 * the release, or pin.
	 */
	public function appendObjectsRaw(array $objects, string|int $register, string|int $schema): int;

	/**
	 * Hard-delete the rows of a register+schema whose `expires` has passed.
	 *
	 * The sweep for appendObjectsRaw(). Bypasses soft-delete and the audit
	 * trail on purpose: raw rows never had either.
	 *
	 * @param string|int $register Register id, uuid or slug.
	 * @param string|int $schema   Schema id, uuid or slug, resolved within the register.
	 *
	 * @return int The number of rows removed.
	 *
	 * @contract-shift announced — openregister#3406 names the fleet test doubles that
	 * must declare this method or fatal at class load: pipelinq
	 * tests/Stubs/Service/ObjectService.php (with its paired
	 * tests/Stubs/Contract/ObjectServiceInterface.php) and shillinq
	 * tests/Unit/Service/Support/{InMemoryObjectServiceStub,DuckObjectServiceAdapter}.php.
	 * createMock() sites are unaffected. The break lands on the
	 * `conduction/hydra-gates` RELEASE carrying this contract, not on this
	 * merge, because leaf apps read it from vendor/: land the doubles before
	 * the release, or pin.
	 */
	public function purgeExpiredObjectsRaw(string|int $register, string|int $schema): int;

	/**
	 * Run an operation with system privileges, bypassing user scoping.
	 *
	 * @param callable $operation The operation to run.
	 *
	 * @return mixed Whatever the operation returns.
	 */
	public function runAsSystem(callable $operation);

	/**
	 * Count objects in the current register/schema context.
	 *
	 * @param array $config Filters, limit, offset, sort and search.
	 *
	 * @return int The number of matching objects.
	 */
	public function count(array $config=[]): int;

	/**
	 * Release a lock on an object.
	 *
	 * @param UnlockRequest $request The object, the advisory flag and the flow run releasing a run-scoped lock.
	 *                               A request with `break` set is refused; breakObjectLock() breaks a lock.
	 *
	 * @return bool True when the lock was released.
	 */
	public function unlockObject(UnlockRequest $request): bool;

	/**
	 * Take a lock on an object.
	 *
	 * @param LockRequest $request The object, the process label, the duration in seconds, the flow run
	 *                             step taking the lock and whether it is an advisory (pre-creation)
	 *                             lock. A run-scoped lock refuses every other caller, the run's own
	 *                             runAs user included.
	 *
	 * @return array The resulting lock state.
	 */
	public function lockObject(LockRequest $request): array;

	/**
	 * Delete many objects by UUID.
	 *
	 * @param array $uuids         The object UUIDs.
	 * @param bool  $_rbac         Apply register RBAC.
	 * @param bool  $_multitenancy Apply organisation scoping.
	 *
	 * @return array Per-UUID delete results.
	 */
	public function deleteObjects(
		array $uuids=[],
		bool $_rbac=true,
		bool $_multitenancy=true
	): array;

	/**
	 * The audit-trail rows for an object.
	 *
	 * @param string $uuid          The object UUID.
	 * @param array  $filters       Equality filters.
	 * @param bool   $_rbac         Apply register RBAC.
	 * @param bool   $_multitenancy Apply organisation scoping.
	 *
	 * @return array The audit-trail rows.
	 */
	public function getLogs(
		string $uuid,
		array $filters=[],
		bool $_rbac=true,
		bool $_multitenancy=true
	): array;

	/**
	 * REPLACE an existing object's data wholesale. This does NOT merge.
	 *
	 * `$data` becomes the object's data in full. It is PUT semantics: a property
	 * that is stored but absent from `$data` is NOT left alone — it is written
	 * away. Sending `['status' => 'withdrawn']` for an object that also holds a
	 * title, a summary and three dates stores an object with a status and
	 * nothing else, and returns successfully while doing it.
	 *
	 * This docblock previously read "apply a partial update", which is the
	 * opposite of what the method does. A caller who migrated a one-key update
	 * onto that description silently erased every field it did not send. If you
	 * want partial-update semantics, call `patchObject()` — it reads, merges and
	 * saves, and it is on this contract for exactly that reason.
	 *
	 * Replace semantics are deliberate and unchanged: existing callers pass a
	 * complete object and depend on an omitted property being cleared.
	 *
	 * @param string $objectId      The object UUID.
	 * @param array  $data          The object's COMPLETE new data. Anything omitted is dropped.
	 * @param bool   $_rbac         Apply register RBAC; false lifts it for this save, as with saveObject().
	 * @param bool   $_multitenancy Apply organisation scoping; false lifts it for this save, as with saveObject().
	 *
	 * @return ObjectEntityInterface The replaced object.
	 *
	 * @see self::patchObject() for the merging counterpart.
	 */
	public function updateObject(
		string $objectId,
		array $data,
		bool $_rbac=true,
		bool $_multitenancy=true
	): ObjectEntityInterface;

	/**
	 * MERGE a partial payload onto an existing object, leaving the rest intact.
	 *
	 * This is the PATCH-semantic counterpart to `updateObject()`, and the one a
	 * caller holding an incomplete payload wants. The read-merge-save cycle
	 * lives here, once, rather than being reimplemented by every consumer.
	 *
	 * MERGE RULES (RFC 7386 shaped):
	 *  - a key present with a non-null value overwrites the stored value;
	 *  - a key ABSENT from the payload leaves the stored value untouched;
	 *  - a key present with an explicit `null` clears the stored value, so
	 *    "unset this" stays expressible and distinct from "not mentioned";
	 *  - two associative arrays merge recursively on the same three rules;
	 *  - lists (JSON arrays) are replaced wholesale, never element-merged.
	 *
	 * The merged result goes through the same save path as `saveObject()`, so
	 * schema validation, the audit trail and event dispatch all still apply.
	 *
	 * @param ObjectPatch $patch         The object id, UUID or slug, the partial data to merge
	 *                                   (omitted keys are PRESERVED), the optional register and
	 *                                   schema scope, and the explicit acting user (null uses the
	 *                                   session; non-HTTP callers such as cron, flow runs and
	 *                                   imports should pass one to avoid a default-deny).
	 * @param bool        $_rbac         Apply register RBAC.
	 * @param bool        $_multitenancy Apply organisation scoping.
	 *
	 * @return ObjectEntityInterface The patched object.
	 *
	 * @see self::updateObject() for the replacing counterpart.
	 *
	 * @contract-shift announced — openregister#2543 sweeps every fleet app for
	 * `implements ObjectServiceInterface` and names the THREE test doubles that
	 * must declare this method or fatal at class load: pipelinq
	 * tests/Stubs/Service/ObjectService.php (with its paired
	 * tests/Stubs/Contract/ObjectServiceInterface.php), and shillinq
	 * tests/Unit/Service/Support/{InMemoryObjectServiceStub,DuckObjectServiceAdapter}.php.
	 * docudesk tests/stubs/OpenRegisterStubs.php wants the same for parity but
	 * implements nothing, so it cannot fatal. All 239 createMock() sites are
	 * unaffected — a generated mock tracks whatever the interface declares. The
	 * break lands on a `conduction/hydra-gates` RELEASE carrying this contract,
	 * not on this merge, because leaf apps read it from vendor/: land those
	 * three doubles before the release, or pin.
	 */
	public function patchObject(ObjectPatch $patch, bool $_rbac=true, bool $_multitenancy=true): ObjectEntityInterface;

	/**
	 * The objects this object refers to.
	 *
	 * @param string $objectId      The object UUID.
	 * @param array  $query         The search query.
	 * @param bool   $_rbac         Apply register RBAC.
	 * @param bool   $_multitenancy Apply organisation scoping.
	 *
	 * @return array The referenced objects.
	 */
	public function getObjectUses(
		string $objectId,
		array $query=[],
		bool $_rbac=true,
		bool $_multitenancy=true
	): array;

	/**
	 * The objects that refer to this object.
	 *
	 * @param string $objectId      The object UUID.
	 * @param array  $query         The search query.
	 * @param bool   $_rbac         Apply register RBAC.
	 * @param bool   $_multitenancy Apply organisation scoping.
	 *
	 * @return array The referring objects.
	 */
	public function getObjectUsedBy(
		string $objectId,
		array $query=[],
		bool $_rbac=true,
		bool $_multitenancy=true
	): array;

	/**
	 * Find objects that relate to a given search term.
	 *
	 * @param string $search       The term to match relations against.
	 * @param bool   $partialMatch Match relations partially.
	 *
	 * @return array The related objects.
	 */
	public function findByRelations(string $search, bool $partialMatch=true): array;

	/**
	 * Find an object without emitting audit or read events.
	 *
	 * Only for a read the audit trail already covers or that serves no one:
	 * a re-read inside a write that is itself audited, a system job, or a
	 * lookup that hands nothing on. A read whose object is served to a
	 * caller uses find(). Every caller in lib/ is listed, with its reason, in
	 * tests/Unit/Architecture/UnauditedReadCallersTest.php, which fails on a
	 * new one.
	 *
	 * @param string                 $id            Object id, UUID or slug.
	 * @param ObjectFindOptions|null $options       Register, schema, extend and files; render and audit are ignored.
	 * @param bool                   $_rbac         Apply register RBAC.
	 * @param bool                   $_multitenancy Apply organisation scoping.
	 *
	 * @return ObjectEntityInterface The object.
	 */
	public function findSilent(
		string $id,
		?ObjectFindOptions $options=null,
		bool $_rbac=true,
		bool $_multitenancy=true
	): ObjectEntityInterface;

	/**
	 * Count the objects a search query would return.
	 *
	 * @param array           $query         The search query.
	 * @param bool            $_rbac         Apply register RBAC.
	 * @param bool            $_multitenancy Apply organisation scoping.
	 * @param ObjectSelection $selection     The ids and uses to restrict the count to.
	 *
	 * @return int The number of matching objects.
	 */
	public function countSearchObjects(
		array $query=[],
		bool $_rbac=true,
		bool $_multitenancy=true,
		ObjectSelection $selection=new ObjectSelection()
	): int;

	/**
	 * Whether a sample record would be accepted, without saving it.
	 *
	 * Checks the sample against the schema and every save rule that decides
	 * acceptance (coded values, dependent values, unique fields, declared
	 * bounds, read-only fields), as a create, or with an id as an update of that
	 * object. Writes nothing and dispatches no object event. The sample is
	 * invalid exactly when a save of it would be refused for one of these rules.
	 *
	 * @param array      $object   The sample record.
	 * @param string|int $register The register (id, uuid or slug).
	 * @param string|int $schema   The schema (id, uuid or slug).
	 * @param ?string    $id       The object the sample updates, or null for a create.
	 *
	 * @return ObjectValidationVerdict `valid`, and one error per refused property with the rule that refused it.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-a-record-can-be-validated-without-saving-it
	 */
	public function validateObject(array $object, string|int $register, string|int $schema, ?string $id=null): ObjectValidationVerdict;

	/**
	 * The object currently held as context, if any.
	 *
	 * @return ?ObjectEntityInterface The context object, or null when none is set.
	 */
	public function getObject(): ?ObjectEntityInterface;
}
