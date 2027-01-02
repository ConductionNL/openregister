<?php

/**
 * OpenRegister ObjectService
 *
 * Service class for managing objects in the OpenRegister application.
 *
 * This service acts as a facade for the various object handlers,
 * coordinating operations between them and maintaining state.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Service\Objects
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Service\Object\ObjectServiceScope;
use OCA\OpenRegister\Service\Object\ObjectServiceState;
use OCA\OpenRegister\Kernel\Contracts\Objects\ObjectAccess;
use OCA\OpenRegister\Service\Object\PermissionCheckOptions;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Contract\ObjectFindOptions as PublishedObjectFindOptions;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use Exception;
use RuntimeException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\DeleteObject;
use OCA\OpenRegister\Service\Object\DeleteRowRules;
use OCA\OpenRegister\Service\Object\GetObject;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\Object\ObjectDeleteRequest;
use OCA\OpenRegister\Service\Object\ObjectFindRequest;
use OCA\OpenRegister\Service\Object\ObjectFindScope;
use OCA\OpenRegister\Service\Object\ObjectSaveRun;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Service\Object\RenderRequest;
use OCA\OpenRegister\Kernel\Contracts\RenderSelection;
use OCA\OpenRegister\Service\RegisterScopedSchemaResolver;
use OCA\OpenRegister\Exception\AppendOnlyException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Exception\WriteRuleRefusedException;
use OCA\OpenRegister\Exception\SchemaNotInRegisterException;
use OCA\OpenRegister\Service\Object\AccessFlags;
use OCP\AppFramework\Db\DoesNotExistException as OcpDoesNotExistException;
use OCA\OpenRegister\Service\Object\SaveAccessRequest;
use Closure;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectAccessServices;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectPlatformServices;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectQueryServices;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectWriteServices;
use TypeError;

/**
 * Primary Object Management Service for OpenRegister
 *
 * ARCHITECTURE OVERVIEW:
 * This is the main orchestration service that coordinates object operations across the application.
 * It acts as a high-level facade that delegates specific operations to specialized handlers while
 * managing application state, context, and cross-cutting concerns like RBAC, caching, and validation.
 *
 * KEY RESPONSIBILITIES:
 * - Object lifecycle management (find, create, update, delete operations)
 * - Bulk operations orchestration with performance optimizations
 * - Register and Schema context management
 * - RBAC and multi-tenancy enforcement
 * - Search, pagination, and faceting capabilities
 * - Event coordination and audit trail management
 *
 * HANDLER DELEGATION:
 * - Individual object CRUD → SaveObject handler
 * - Bulk operations → Internal optimized methods + SaveObject for complex cases
 * - Validation → ValidateObject handler
 * - Rendering → RenderObject handler
 * - File operations → FileService
 *
 * PERFORMANCE FEATURES:
 * - Comprehensive schema analysis and caching
 * - Memory-optimized bulk operations with pass-by-reference
 * - Single-pass inverse relation processing
 * - Batch database operations
 *
 * ⚠️ IMPORTANT: Do NOT confuse with SaveObject handler!
 * - ObjectService = High-level orchestration and bulk operations
 * - SaveObject = Individual object save/create/update logic with relations handling
 *
 * CODE METRICS JUSTIFICATION:
 * This service is intentionally larger (~2,500 lines) as it serves as the primary facade/coordinator
 * for 54+ public API methods. The size is appropriate because:
 * - It's a FACADE pattern - orchestrates calls to 17+ specialized handlers
 * - All business logic has been extracted to handlers (55% reduction from original)
 * - Remaining code is coordination logic, state management, and context handling
 * - Each public method is appropriately sized (<150 lines) for coordination
 * - Further reduction would require service splitting (architectural change vs refactoring)
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 *
 * @since 1.0.0 Initial ObjectService implementation
 * @since 1.5.0 Added bulk operations and performance optimizations
 * @since 2.0.0 Added comprehensive schema analysis and memory optimization
 * @since 2.1.0 Refactored to handler architecture, extracted business logic (55% reduction)
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)     Facade pattern for object operations requires comprehensive coordination
 * @SuppressWarnings(PHPMD.TooManyMethods)           Many methods required to expose full object management API
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)     Public API facade requires many public entry points
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Complex object lifecycle management
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Requires coordination with many specialized handlers
 * @SuppressWarnings(PHPMD.ExcessivePublicCount)     Public API requires many entry points
 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)      Boolean flags for RBAC and multitenancy
 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
 * @SuppressWarnings(PHPMD.LongVariable)
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-partial-object-updates-are-protected-against-lost-updates
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-declared-initial-lifecycle-state-applied-on-create
 */
class ObjectService implements ObjectOperationsInterface, ObjectServiceInterface, ObjectStreamingSaveInterface, ObjectHandlerAccessInterface
{

    use ObjectServiceBehaviours;

    /**
     * Why a transferred object refuses a write.
     */
    private const TRANSFERRED_MESSAGE = DeleteRowRules::TRANSFERRED_MESSAGE;

    use ObjectServiceScope;
    use ObjectServiceState;

    /**
     * The properties the write bundle fills. Not readonly: they are filled once, either by the constructor or
     * on first use from the deferred bundle ({@see self::__get()}), and never reassigned.
     */
    private const WRITE_PROPERTIES = [
        'removal',
        'saveHandler',
        'saveObjectsHandler',
        'validateHandler',
        'lockHandler',
        'validationHandler',
        'autoTransitions',
    ];

    /**
     * Builds the write bundle on the first use of a write property; null once built, or when it came built.
     *
     * @var Closure(): ObjectWriteServices|null
     */
    private ?Closure $deferredWrite = null;

    /**
     * Constructor for ObjectService.
     *
     * The collaborators arrive in four bundles; each is unpacked into its own
     * property here, except the caller bundle, which is kept whole. The write
     * bundle may arrive as a factory (the container registers one): its
     * properties are then filled on first use, so a read never builds the save,
     * removal and history handlers.
     *
     * @param ObjectWriteServices|Closure $write Save, removal and history handlers, or a factory of them.
     * @param ObjectQueryServices         $query    Read, search and shaping handlers.
     * @param ObjectAccessServices        $access   Caller identity and authorisation.
     * @param ObjectPlatformServices      $platform Mappers, storage and runtime services.
     */
    public function __construct(
        ObjectWriteServices|Closure $write,
        ObjectQueryServices $query,
        ObjectAccessServices $access,
        ObjectPlatformServices $platform
    ) {
        $this->takeWrite(write: $write);
        $this->takeQuery(query: $query);
        $this->takeAccess(access: $access);
        $this->takePlatform(platform: $platform);
        $this->finishConstruction();
    }//end __construct()

    /**
     * Keep the read, search and shaping collaborators of the query bundle.
     *
     * @param ObjectQueryServices $query The query collaborators.
     *
     * @return void
     */
    private function takeQuery(ObjectQueryServices $query): void
    {
        $this->read               = $query->read;
        $this->search             = $query->search;
        $this->utilityHandler     = $query->shaping->utilityHandler;
        $this->dateTimeNormalizer = $query->shaping->dateTimeNormalizer;
    }//end takeQuery()

    /**
     * Keep the permission, caller and organisation collaborators of the access bundle.
     *
     * @param ObjectAccessServices $access The access collaborators.
     *
     * @return void
     */
    private function takeAccess(ObjectAccessServices $access): void
    {
        $this->permissionHandler   = $access->authorisation->permissionHandler;
        $this->caller              = $access->caller;
        $this->organisationService = $access->authorisation->organisationService;
    }//end takeAccess()

    /**
     * Keep the storage, mappers, logger and container of the platform bundle.
     *
     * @param ObjectPlatformServices $platform The platform collaborators.
     *
     * @return void
     */
    private function takePlatform(ObjectPlatformServices $platform): void
    {
        $this->storage        = $platform->storage;
        $this->registerMapper = $platform->mappers->registerMapper;
        $this->schemaMapper   = $platform->mappers->schemaMapper;
        $this->objectMapper   = $platform->mappers->objectMapper;
        $this->logger         = $platform->runtime->logger;
        $this->container      = $platform->runtime->container;
    }//end takePlatform()

    /**
     * Fill the write properties now, or leave them unset until first use when the bundle is a factory.
     *
     * @param ObjectWriteServices|Closure $write The bundle, or a factory of it.
     *
     * @return void
     */
    private function takeWrite(ObjectWriteServices|Closure $write): void
    {
        if ($write instanceof ObjectWriteServices) {
            $this->assignWrite(write: $write);
            return;
        }

        // An unset typed property sends its first read to __get(), which builds the bundle.
        foreach (self::WRITE_PROPERTIES as $property) {
            unset($this->$property);
        }

        $this->deferredWrite = $write;
    }//end takeWrite()

    /**
     * The id of the register this service is set to, or null when none is set.
     *
     * @return string|null The register id.
     */
    private function currentRegisterId(): ?string
    {
        $id = $this->currentRegister?->getId();
        if ($id === null) {
            return null;
        }

        return (string) $id;
    }//end currentRegisterId()

    /**
     * Run a callable AS AN ANONYMOUS CALLER, whatever the session holds.
     *
     * The narrowing counterpart of runAs(): the subject is cleared instead of
     * replaced. Every reader of `IUserSession::getUser()` in the RBAC and
     * organisation layers then sees no user — no admin bypass, no `_owner`
     * grant, no group rules, no `inheritFromPublic` widening — and only the
     * `public` group's rules decide what comes back. The permission caches
     * are keyed by UID and so stay correct by construction, as with runAs().
     *
     * Clearing the subject is not enough on its own. Two guards trust a call
     * WITHOUT a user: the CLI bypass in the RBAC filters and
     * {@see SystemOperationContext}. Under occ or PHPUnit an empty session
     * would therefore be judged as the system, which is the opposite of what
     * is asked. {@see AnonymousEvaluationContext} closes both doors for the
     * duration of the call.
     *
     * A THIRD thing decides access without living on the session: the grant
     * an API token carries ({@see TokenGrantSource}, bound by
     * AuthorizationService before it sets a user). PermissionHandlerInterface consults
     * it ahead of even the admin and owner bypasses, so a request that
     * authenticated with a scoped token would be judged as nobody INTERSECTED
     * WITH THAT TOKEN'S GRANT — narrower than the public answer, and narrower
     * by something the public caller has no way to reproduce. Fail-closed, so
     * never a leak; but this endpoint's contract is that every caller gets the
     * SAME answer, and "same" is broken by narrowing just as surely as by
     * widening. The grant is therefore suspended for the duration too. It is a
     * ceiling on what its holder may do, and inside this scope there is no
     * holder for it to apply to.
     *
     * This exists for public endpoints whose contract is uniform visibility —
     * OpenCatalogi's `/api/search` (SCH-PFTS-001, WOO-536) — where a signed-in
     * administrator must see exactly what an anonymous caller sees. It is a
     * server-side primitive only: nothing in the request can switch it on or
     * off (WOO-578). It restores the previous subject in a `finally`, so
     * nesting composes and a throw never leaks the cleared identity forward.
     *
     * INCOGNITO MODE, NOT setVolatileActiveUser(null). In `Session::getUser()`,
     * a null active user means "not resolved yet", not "no user": the next
     * getUser() re-reads `user_id` from the PHP session and hands back the same
     * signed-in user, so the scope would be a no-op exactly where it must bite
     * (runAs() escapes this only because it writes a NON-null user).
     * `OC_User::isIncognitoMode()` is checked FIRST in getUser() and returns null
     * unconditionally; core uses it to serve a public link while a session exists
     * (ShareController, PublicAuth, BearerAuth). The volatile clear stays as well,
     * so the memoised copy does not survive the scope either. Both are ALWAYS
     * restored, including on a throw (see runAs()), to their PREVIOUS state rather
     * than switched off, so nesting inside a genuinely incognito request composes.
     *
     * @param callable $operation The operation to execute as an anonymous caller.
     *
     * @return mixed Whatever the callable returns.
     *
     * @spec openspec/specs/rbac-scopes/spec.md
     *
     * @SuppressWarnings(PHPMD.StaticAccess) Nextcloud offers incognito mode only through OC_User; there is no
     * public API for it.
     */
    #[\Override]
    public function runAsAnonymous(callable $operation)
    {
        $previousIncognito = \OC_User::isIncognitoMode();
        $previousUser      = $this->caller->userSession->getUser();

        \OC_User::setIncognitoMode(true);
        $this->caller->userSession->setVolatileActiveUser(null);

        try {
            return $this->runWithoutTokenGrant(operation: $operation);
        } finally {
            $this->caller->userSession->setVolatileActiveUser($previousUser);
            \OC_User::setIncognitoMode($previousIncognito);
        }
    }//end runAsAnonymous()

    /**
     * Set the current register context.
     *
     * @param Register|string|int $register The register object or its ID/UUID
     *
     * @return static Returns self for method chaining
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    #[\Override]
    public function setRegister(Register | string | int $register): static
    {
        if (is_string($register) === true || is_int($register) === true) {
            // Resolve the identifier through the mapper. RegisterMapper::find()
            // already provides request-scoped caching (findCache) and supports
            // numeric IDs, UUIDs, and slugs via orX(id, uuid, slug). RBAC and
            // multi-tenancy checks are bypassed: if the user has access to the
            // object, they should be able to access its register.
            $register = $this->registerMapper->find(
                id: $register,
                _rbac: false,
                _multitenancy: false
            );
        }

        $this->currentRegister = $register;

        // ORDER-INDEPENDENCE. `setSchema()` can only scope when a register is
        // already set, so the chain `setSchema($s)->setRegister($r)` resolved the
        // schema against the WHOLE INSTANCE and the register never functioned as a
        // boundary — while reading exactly like the correct order. That inversion
        // is not rare: it is the shape of the copy-pasted `validateObject()` helper
        // in ~24 link controllers and of every resolution in FilesController, i.e.
        // most of the endpoints that take a `{register}/{schema}` path.
        //
        // Re-resolving the pending ref here makes the boundary hold whichever way
        // round the two setters are called, in ONE place, instead of requiring
        // every call site to remember an ordering nothing enforces.
        $this->consumePendingSchemaRef(register: $register);

        return $this;
    }//end setRegister()

    /**
     * Re-resolve a pending schema ref inside the register that was just set.
     *
     * @param Register $register The register now in context.
     *
     * @return void
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function consumePendingSchemaRef(Register $register): void
    {
        if ($this->currentSchemaRef === null) {
            return;
        }

        // SINGLE USE. The pending ref belongs to the setSchema() call that
        // created it, and is consumed by the FIRST setRegister() that
        // follows. Clearing it here is what keeps this instance-level state
        // from leaking across unrelated operations: ObjectService is reused
        // for many calls in one process, so a ref left behind by an
        // operation that set a schema and never set a register would be
        // re-resolved against the NEXT caller's register and refuse it.
        // Measured on the shared instance after this scoping landed: a
        // pipelinq repair step seeding `trustConfiguration` was told
        // `posJournalEntryOutbound` is not carried by its register — a slug
        // from an entirely different operation.
        $pendingRef             = $this->currentSchemaRef;
        $this->currentSchemaRef = null;

        // A REF THAT DOES NOT BELONG HERE MUST NOT TAKE THIS CALLER DOWN.
        //
        // Single use bounded the damage to ONE victim. It did not stop the
        // victim being an app that never touched the ref: the pending slug
        // is handed to the first setRegister() that follows, whoever that
        // is, and re-resolving it inside a register that has never heard of
        // it THREW — out of a method whose caller only asked to name its own
        // register.
        //
        // Measured on the development instance 2026-08-27: every public
        // read of a portaliq portal failed with `Schema slug "application"
        // is not carried by register "portaliq"`. The portal served its
        // shell and answered 404 for its own site, menus, pages and
        // glossary — a whole app's public surface down, over a slug it does
        // not own and never asked for. The same failure is recorded above
        // for openconnector and for a pipelinq repair step, so this is the
        // third app to be taken out by a fourth app's leftovers.
        //
        // So a ref that cannot be resolved inside THIS register is dropped
        // rather than thrown on. What is NOT dropped is the consequence: the
        // schema context is cleared with it, so a caller that really did
        // chain `setSchema('typo')->setRegister($r)` still fails — at its
        // operation, with "no schema context", instead of silently reading
        // whichever table a stale context last pointed at. Substituting a
        // wrong-but-plausible schema is the one outcome worse than throwing.
        try {
            $this->currentSchema = $this->scopedSchemaResolver->resolveSchemaWithin(register: $register, schemaRef: $pendingRef);
        } catch (\Throwable $e) {
            $this->currentSchema = null;

            // `$pendingRef` is `int|string` here — `$currentSchemaRef` is
            // `int|string|null` and the null is already excluded above — so
            // the scalar test could only ever be true and the gettype()
            // fallback was unreachable. A defaulted read that can never
            // default reads as a handled edge case that does not exist.
            $this->logDiscardedSchemaRef(pendingRef: (string) $pendingRef, reason: $e);
        }
    }//end consumePendingSchemaRef()

    /**
     * Log a pending schema ref that the current register does not carry.
     *
     * @param string     $pendingRef The discarded ref.
     * @param \Throwable $reason     Why it did not resolve.
     *
     * @return void
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function logDiscardedSchemaRef(string $pendingRef, \Throwable $reason): void
    {
        $this->logger->warning(
            message: '[ObjectService] Discarded a pending schema ref that this register does not carry',
            context: [
                'pendingSchemaRef' => $pendingRef,
                'register'         => ($this->currentRegister?->getSlug() ?? (string) $this->currentRegister?->getId()),
                'reason'           => $reason->getMessage(),
                'note'             => 'The ref was left on this shared service by an earlier, unrelated call. '
                    .'If YOUR call chained setSchema()->setRegister(), the schema is now unset and your '
                    .'operation will fail with a missing schema context rather than read the wrong table.',
            ]
        );
    }//end logDiscardedSchemaRef()

    /**
     * Resolve a schema identifier inside the current register, or globally without one.
     *
     * REGISTER-SCOPED RESOLUTION. SchemaMapper::find() resolves a slug by
     * LOWER(slug) GLOBALLY across every register and app, returning whichever row
     * its tie-break orders first. Naming a register makes it a BOUNDARY: a caller
     * that supplied one must never be served a schema from outside it, so a scoped
     * miss throws instead of falling through. This used to fall back, and the
     * comment called that "transparent". It was not: measured 2026-08-16, register
     * `document` resolved the shared slug `anonymizationLink` to a schema with no
     * table under that register, so slug reads returned EMPTY while real rows sat
     * in the register's own table, indistinguishable from "no objects". The
     * boundary holds for EVERY identifier form (slug, numeric id, uuid) via the
     * shared RegisterScopedSchemaResolver; measured 2026-08-21, `TimeEntry` had
     * resolved to planix's schema instead of hrmq's by id. Callers with no
     * register still resolve globally.
     *
     * @param string|int $schemaRef The schema's id, uuid or slug.
     *
     * @return Schema The resolved schema.
     *
     * @throws \OCP\AppFramework\Db\DoesNotExistException When the schema does not exist.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function resolveSchemaRef(string|int $schemaRef): Schema
    {
        if ($this->currentRegister === null) {
            return $this->findSchemaGlobally(schemaRef: $schemaRef);
        }

        return $this->resolveSchemaInCurrentRegister(schemaRef: $schemaRef);
    }//end resolveSchemaRef()

    /**
     * Resolve a schema identifier inside the current register, and drop the pending ref.
     *
     * THE PENDING REF HAS ALREADY DONE ITS JOB HERE. It exists for exactly one
     * case: `setSchema($s)` called before any register is known, so that a LATER
     * `setRegister($r)` can re-resolve $s inside $r. Here a register was already
     * set and the resolution was scoped by it. Leaving the ref set leaks
     * instance-level state across unrelated operations: ObjectService is shared
     * for the whole request, so the NEXT caller's setRegister() re-resolved a
     * finished operation's slug inside a register that never heard of it, and
     * refused that caller. Measured 2026-08-27: buildiq's Application::boot()
     * left `application` pending on every request, so portaliq's PortalResolver
     * was told `Schema slug "application" is not carried by register "portaliq"`
     * and every public portal page 404'd (the same leak reached buildiq and
     * hermiq on the cron path). #2803 cleared the ref on the save path; this is
     * the read path.
     *
     * @param string|int $schemaRef The schema's id, uuid or slug.
     *
     * @return Schema The resolved schema.
     *
     * @throws \OCP\AppFramework\Db\DoesNotExistException When the register does not carry the schema.
     */
    private function resolveSchemaInCurrentRegister(string|int $schemaRef): Schema
    {
        $schema = $this->scopedSchemaResolver->resolveSchemaWithin(
            register: $this->currentRegister,
            schemaRef: $schemaRef
        );
        $this->currentSchemaRef = null;

        return $schema;
    }//end resolveSchemaInCurrentRegister()

    /**
     * Resolve a schema identifier across the whole instance.
     *
     * @param string|int $schemaRef The schema's id, uuid or slug.
     *
     * @return Schema The resolved schema.
     *
     * @throws \OCP\AppFramework\Db\DoesNotExistException When the schema does not exist.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function findSchemaGlobally(string|int $schemaRef): Schema
    {
        // Resolve the identifier through the mapper. SchemaMapper::find()
        // already provides request-scoped caching (findCache) and supports
        // numeric IDs, UUIDs, and slugs via orX(id, uuid, slug).
        try {
            // Stays global: reached only when no register is set; with one, resolveSchemaRef() scopes the slug
            // first.
            return $this->schemaMapper->find(
                id: $schemaRef,
                _rbac: false,
                _multitenancy: false
            );
        } catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
            $this->logSchemaNotFound(schemaRef: $schemaRef, reason: $e);

            // Rethrow the DoesNotExistException so NC's framework dispatcher
            // converts it to a 404 response. Wrapping in ValidationException
            // causes a 500 instead because ValidationException is generic.
            throw $e;
        }//end try
    }//end findSchemaGlobally()

    /**
     * Log a schema identifier that resolves to nothing.
     *
     * @param string|int $schemaRef The schema's id, uuid or slug.
     * @param \Throwable $reason    The lookup failure.
     *
     * @return void
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function logSchemaNotFound(string|int $schemaRef, \Throwable $reason): void
    {
        $this->logger->error(
            message: '[ObjectService] Schema not found during setSchema()',
            context: [
                'file'              => __FILE__,
                'line'              => __LINE__,
                'schema_identifier' => $schemaRef,
                'error'             => $reason->getMessage(),
                'trace'             => $reason->getTraceAsString(),
            ]
        );
    }//end logSchemaNotFound()

    /**
     * Drop any schema ref still pending from an earlier, unrelated call.
     *
     * WHY EVERY OPERATION MUST DO THIS FIRST.
     *
     * `setSchema()` leaves a raw ref so a LATER `setRegister()` can re-resolve
     * it inside the register the caller names. That makes the two setters
     * order-independent, which is the point — but the ref is instance state on
     * a service reused for many calls in one process, so it outlives the chain
     * that created it.
     *
     * Making it SINGLE-USE (#2792) bounded the damage to one victim instead of
     * many; it did not remove the victim. The ref is still handed to the FIRST
     * `setRegister()` that follows, whoever that turns out to be. Measured on
     * development 2026-08-22: a leaked `synchronization_contract` ref was
     * re-resolved inside a flow's own target register — a register that had
     * never heard of it — and failed `object-write` mid-run.
     *
     * A pending ref belongs to the fluent chain that created it. An operation
     * that supplies its own scope through its arguments is by definition a new
     * chain, so it starts by discarding whatever was left behind. Callers that
     * really do chain (`setSchema($s)->setRegister($r)`) are unaffected: no
     * operation runs between the two setters.
     *
     * @return void
     *
     * @spec exclude Context hygiene shared by every entry point; no business rule of its own.
     */
    private function discardPendingSchemaRef(): void
    {
        $this->currentSchemaRef = null;
    }//end discardPendingSchemaRef()

    /**
     * Put back the scope an entry point found, after it resolved its own.
     *
     * THE CONTRACT THIS ESTABLISHES.
     *
     * `setRegister()` / `setSchema()` are the CALLER'S way of anchoring this
     * shared service, and they are meant to persist: the fluent pattern
     * `setRegister($r)->setSchema($s)` followed by `findAll()` is how a dozen
     * controllers scope a read, and nothing here changes that.
     *
     * An entry point that takes `register:` / `schema:` ARGUMENTS is a different
     * thing. It is scoping ITSELF, for the duration of one operation, and the
     * scope belongs to that operation — not to whoever calls next. Leaving it
     * behind turns a write into an invisible `setRegister()`/`setSchema()` on a
     * service instance that is reused for the whole request (and, under `occ`,
     * for a whole `upgrade` run).
     *
     * WHY THIS IS NOT HYPOTHETICAL. `find()` has restored its context in a
     * `finally` since BUG-OBJ-13 (openregister#1520). `saveObject()` never did,
     * and openregister#3408 is what that costs: `ImportCredentialBrokerRegister`
     * saved two example objects through
     * `saveObject(register: credential-broker, schema: brokeredcredential)`, and
     * four repair steps later `MigrateRegisterFlowsToTable` — whose own read was
     * unscoped — inherited that pair and copied two `brokeredcredential`
     * examples into `openregister_flows` as flows. Deterministically, on every
     * install and every `occ upgrade`, with no error anywhere.
     *
     * That defect was fixed at its call site. This is the same fix at the source,
     * so the next unscoped reader after a write inherits NOTHING rather than
     * inheriting the write's scope.
     *
     * WHERE THIS IS CALLED FROM. Every entry point that resolves a scope from
     * its own arguments, in a `finally` so a throw restores too: `saveObject()`,
     * `saveObjects()`, `saveObjectsStreaming()`, `patchObject()`,
     * `deleteObject()` and `findSilent()`. `find()` predates this helper and
     * keeps its own inline restore, documented at BUG-OBJ-13.
     *
     * @param Register|null $register The register context to put back.
     * @param Schema|null   $schema   The schema context to put back.
     *
     * @return void
     *
     * @spec exclude Context hygiene shared by every scoping entry point; no business rule of its own.
     */
    private function restoreScopeContext(?Register $register, ?Schema $schema): void
    {
        $this->currentRegister = $register;
        $this->currentSchema   = $schema;
        // The pending ref is CLEARED rather than restored, exactly as find()
        // does: the restored schema is an already-resolved ENTITY, so a
        // surviving raw ref would only give the next setRegister() something
        // unrelated to re-resolve.
        $this->currentSchemaRef = null;
    }//end restoreScopeContext()

    /**
     * Run an operation and put the caller's register and schema back afterwards.
     *
     * @param callable $operation The operation to run.
     *
     * @return mixed Whatever the operation returns.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function preservingScope(callable $operation): mixed
    {
        $previousRegister = $this->currentRegister;
        $previousSchema   = $this->currentSchema;

        try {
            return $operation();
        } finally {
            $this->restoreScopeContext(register: $previousRegister, schema: $previousSchema);
        }
    }//end preservingScope()

    /**
     * Set whichever half of the register and schema context the caller named.
     *
     * @param Register|string|int|null $register The register, if named.
     * @param Schema|string|int|null   $schema   The schema, if named.
     *
     * @return void
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function applyScope(Register | string | int | null $register, Schema | string | int | null $schema): void
    {
        if ($register !== null) {
            $this->setRegister(register: $register);
        }

        if ($schema !== null) {
            $this->setSchema(schema: $schema);
        }
    }//end applyScope()

    /**
     * Get the register entity resolved by the last setRegister() call.
     *
     * Exposes the already-resolved entity so callers (e.g. controllers that
     * resolved slugs via setRegister()) can reuse it instead of re-fetching
     * the same register from the database.
     *
     * @return Register|null The current register entity, or null when no register context is set.
     *
     * @spec exclude Context getter exposing the entity resolved by setRegister(); no business rule.
     */
    #[\Override]
    public function getCurrentRegisterEntity(): ?Register
    {
        return $this->currentRegister;
    }//end getCurrentRegisterEntity()

    /**
     * Get the schema entity resolved by the last setSchema() call.
     *
     * Exposes the already-resolved entity so callers (e.g. controllers that
     * resolved slugs via setSchema()) can reuse it instead of re-fetching
     * the same schema from the database.
     *
     * @return Schema|null The current schema entity, or null when no schema context is set.
     *
     * @spec exclude Context getter exposing the entity resolved by setSchema(); no business rule.
     */
    #[\Override]
    public function getCurrentSchemaEntity(): ?Schema
    {
        return $this->currentSchema;
    }//end getCurrentSchemaEntity()

    /**
     * Set the current object context.
     *
     * @param ObjectEntity|string|int $object The object entity or its ID/UUID
     *
     * @return static Returns self for method chaining
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    #[\Override]
    public function setObject(ObjectEntity | string | int $object): static
    {
        if (is_string($object) === true || is_int($object) === true) {
            $object = $this->findInCurrentContext(identifier: $object);
        }

        $this->currentObject = $object;
        return $this;
    }//end setObject()

    /**
     * Get the current object context.
     *
     * @return ObjectEntity|null The current object entity or null if not set.
     *
     * @spec exclude Context getter returning the current object field; no business rule.
     */
    #[\Override]
    public function getObject(): ?ObjectEntity
    {
        // Return the current object context.
        return $this->currentObject;
    }//end getObject()

    /**
     * Find one object, check the caller may read it, and render it.
     *
     * BUG-OBJ-13 (openregister#1520): a read MUST NOT leave the shared
     * `currentRegister` / `currentSchema` state mutated for the next caller, so
     * any re-anchoring done for this call stays local to it. A caller that omits
     * register/schema gets MagicMapper's cross-table search, never a previous
     * caller's leftover schema.
     *
     * @param ObjectFindRequest $request What to find and how.
     * @param ObjectFindTarget  $target  The register and schema to find it in.
     *
     * @return ObjectEntity|null The rendered object.
     *
     * @spec exclude Private step of find(); read/RBAC/render behavior owned by object-interactions / rbac-scopes.
     */
    private function findRendered(ObjectFindRequest $request, ObjectFindTarget $target): ?ObjectEntity
    {
        return $this->preservingScope(
            operation: function () use ($request, $target): ObjectEntity {
                $object = $this->loadForFind(request: $request, target: $target);
                $this->assertFindAllowed(object: $object, request: $request);

                return $this->renderFoundObject(object: $object, request: $request);
            }
        );
    }//end findRendered()

    /**
     * Find one object and check the caller may read it, leaving the render to the caller.
     *
     * The caller is the render site itself (ObjectsController::show()): the read
     * path still runs, but the expensive render pass runs once, in the caller.
     * Scope is kept local as in findRendered().
     *
     * @param ObjectFindRequest $request What to find and how.
     * @param ObjectFindTarget  $target  The register and schema to find it in.
     *
     * @return ObjectEntity|null The raw entity.
     *
     * @spec exclude Private step of find(); read/RBAC behavior owned by object-interactions / rbac-scopes.
     */
    private function findUnrendered(ObjectFindRequest $request, ObjectFindTarget $target): ?ObjectEntity
    {
        return $this->preservingScope(
            operation: function () use ($request, $target): ObjectEntity {
                $object = $this->loadForFind(request: $request, target: $target);
                $this->assertFindAllowed(object: $object, request: $request);
                // AVG / GDPR per-access read logging still applies to the read.
                $this->logProcessingRead(object: $object);

                return $object;
            }
        );
    }//end findUnrendered()

    /**
     * Loads the object for find() and anchors the context to it.
     *
     * The pending schema ref is the other half of find()'s isolation: setSchema()
     * remembers its raw ref so a later setRegister() can re-resolve it, and the next
     * thing this method does is call setRegister(). A ref left behind by an unrelated
     * earlier caller would be re-resolved inside THIS call's register and fail on a
     * schema this call never mentioned. find() supplies its own scope through its
     * arguments, so it never inherits a pending one.
     *
     * @param ObjectFindRequest $request What the find() call asked for.
     * @param ObjectFindTarget  $target  The register and schema the call names.
     *
     * @return ObjectEntity The object as read.
     *
     * @spec exclude Private step of find(); read behaviour owned by object-interactions.
     */
    private function loadForFind(ObjectFindRequest $request, ObjectFindTarget $target): ObjectEntity
    {
        $this->discardPendingSchemaRef();

        $scope = $this->cachedFindScope(
            id: $request->id,
            scope: $this->callFindScope(target: $target)
        );

        [$object, $scope] = $this->retrieveForFind(request: $request, scope: $scope);

        $this->anchorToFoundObject(object: $object, scope: $scope);
        $this->rememberUuidScope(id: $request->id);

        return $object;
    }//end loadForFind()

    /**
     * Checks that the user may read this specific object (includes the object owner check).
     *
     * Publication visibility is handled by RBAC conditional rules with the $now variable.
     *
     * @param ObjectEntity      $object  The object as read.
     * @param ObjectFindRequest $request What the find() call asked for.
     *
     * @return void
     *
     * @spec exclude Private step of find(); the read rule itself lives in checkPermission().
     */
    private function assertFindAllowed(ObjectEntity $object, ObjectFindRequest $request): void
    {
        $this->permissionHandler->checkPermission(
            schema: $this->currentSchema,
            action: 'read',
            options: new PermissionCheckOptions(objectOwner: $object->getOwner(), object: $object),
            _rbac: $request->rbac
        );
    }//end assertFindAllowed()

    /**
     * The register and schema a find() call names, resolved through the setters.
     *
     * @param ObjectFindTarget $target The register and schema the call names.
     *
     * @return ObjectFindScope The call's scope; an omitted argument stays null.
     *
     * @spec exclude Part of the find() facade; read behaviour owned by object-interactions.
     */
    private function callFindScope(ObjectFindTarget $target): ObjectFindScope
    {
        $callRegister = null;
        $callSchema   = null;
        if ($target->register !== null) {
            $this->setRegister(register: $target->register);
            $callRegister = $this->currentRegister;
        }

        if ($target->schema !== null) {
            $this->setSchema(schema: $target->schema);
            $callSchema = $this->currentSchema;
        }

        return new ObjectFindScope(register: $callRegister, schema: $callSchema);
    }//end callFindScope()

    /**
     * The scope a uuid already resolved to earlier in this request, or the call's own scope.
     *
     * Targeting the uuid's true context directly avoids re-missing the scoped lookup (and
     * re-running the cross-table fallback) for every repeated relation resolution of the same
     * uuid under a stale URL scope.
     *
     * @param int|string      $id    The object ID or UUID.
     * @param ObjectFindScope $scope The call's own scope.
     *
     * @return ObjectFindScope The scope to retrieve in.
     *
     * @spec exclude Part of the find() facade; read behaviour owned by object-interactions.
     */
    private function cachedFindScope(int | string $id, ObjectFindScope $scope): ObjectFindScope
    {
        if (is_string($id) === false || isset($this->uuidScopeCache[$id]) === false) {
            return $scope;
        }

        $cachedScope  = $this->uuidScopeCache[$id];
        $callRegister = $scope->register;
        if ($cachedScope['register'] !== null) {
            $this->setRegister(register: $cachedScope['register']);
            $callRegister = $this->currentRegister;
        }

        $this->setSchema(schema: $cachedScope['schema']);

        return new ObjectFindScope(register: $callRegister, schema: $this->currentSchema);
    }//end cachedFindScope()

    /**
     * Retrieve the object, retrying without the schema when a uuid misses inside a stale or sibling schema.
     *
     * When the retry is taken, the returned scope is empty so the caller re-anchors to the
     * resolved object's own register and schema.
     *
     * @param ObjectFindRequest $request The find() call.
     * @param ObjectFindScope   $scope   The scope to retrieve in.
     *
     * @return array{0: ObjectEntity, 1: ObjectFindScope} The object and the scope it was found in.
     *
     * @throws OcpDoesNotExistException When the object is not found and no retry applies, or the retry misses too.
     *
     * @spec exclude Part of the find() facade; read behaviour owned by object-interactions.
     */
    private function retrieveForFind(ObjectFindRequest $request, ObjectFindScope $scope): array
    {
        try {
            return [$this->getForFind(request: $request, scope: $scope), $scope];
        } catch (OcpDoesNotExistException $e) {
            // A cached scope that no longer resolves (object deleted or moved
            // mid-request) must not pin future lookups to it.
            if (is_string($request->id) === true) {
                unset($this->uuidScopeCache[$request->id]);
            }

            if ($this->mayRetryWithoutSchema(request: $request, scope: $scope) === false) {
                throw $e;
            }

            return $this->retryWithoutSchema(request: $request, scope: $scope);
        }//end try
    }//end retrieveForFind()

    /**
     * Repeats the lookup without the schema, keeping the caller's register.
     *
     * Dropping the register too turns every legitimate miss into an instance-wide union
     * across all magic tables (measured 2026-07-29: ~1.9s of a ~3.0s create).
     *
     * @param ObjectFindRequest $request What the find() call asked for.
     * @param ObjectFindScope   $scope   The scope that missed.
     *
     * @return array{0: ObjectEntity, 1: ObjectFindScope} The object and an empty scope to anchor from.
     *
     * @throws OcpDoesNotExistException When the object does not exist in the register either.
     *
     * @spec exclude Private retry step of find(); read behaviour owned by object-interactions.
     */
    private function retryWithoutSchema(ObjectFindRequest $request, ObjectFindScope $scope): array
    {
        $object = $this->getForFind(
            request: $request,
            scope: new ObjectFindScope(register: $scope->register, schema: null)
        );

        return [$object, new ObjectFindScope(register: null, schema: null)];
    }//end retryWithoutSchema()

    /**
     * Whether a scoped miss may be retried without the schema.
     *
     * Relations reference their target by a globally-unique UUID while the URL or context
     * schema can be stale or a sibling, so only a scoped lookup for a UUID (collision-free,
     * unlike a slug or numeric id) is retried.
     *
     * @param ObjectFindRequest $request The find() call.
     * @param ObjectFindScope   $scope   The scope that missed.
     *
     * @return bool True when the retry applies.
     *
     * @spec exclude Part of the find() facade; read behaviour owned by object-interactions.
     */
    private function mayRetryWithoutSchema(ObjectFindRequest $request, ObjectFindScope $scope): bool
    {
        return (($scope->schema !== null || $scope->register !== null)
            && is_string($request->id) === true
            && $this->isUuidFormat(value: $request->id) === true);
    }//end mayRetryWithoutSchema()

    /**
     * Point the current schema / register at the found object's own context where the scope left it open.
     *
     * The ids come off the OBJECT ROW, which is ground truth: the row physically lives in
     * `oc_openregister_table_<register>_<schema>`. They are therefore NOT re-scoped against
     * `register->getSchemas()` the way a caller-supplied ref is, because a stale linkage list
     * would make an object that demonstrably exists unreadable. Hence the direct assignment
     * instead of setSchema()/setRegister(). find() undoes this in its `finally`.
     *
     * @param ObjectEntity    $object The found object.
     * @param ObjectFindScope $scope  The scope it was found in.
     *
     * @return void
     *
     * @spec exclude Part of the find() facade; read behaviour owned by object-interactions.
     */
    private function anchorToFoundObject(ObjectEntity $object, ObjectFindScope $scope): void
    {
        if ($scope->schema === null) {
            $this->anchorToFoundSchema(object: $object);
        }

        $registerRef = $object->getRegister();
        if ($scope->register === null && $registerRef !== null && $registerRef !== '') {
            $this->currentRegister = $this->registerMapper->find(
                id: $registerRef,
                _rbac: false,
                _multitenancy: false
            );
        }
    }//end anchorToFoundObject()

    /**
     * Make the found object's own schema the current one.
     *
     * @param ObjectEntity $object The found object.
     *
     * @return void
     */
    private function anchorToFoundSchema(ObjectEntity $object): void
    {
        $this->currentSchema    = $this->schemaMapper->find(
            id: $object->getSchema(),
            _rbac: false,
            _multitenancy: false
        );
        $this->currentSchemaRef = null;
    }//end anchorToFoundSchema()

    /**
     * Remember a uuid's resolved register and schema for the rest of the request.
     *
     * Only uuids are cached: they are globally unique, unlike slugs or numeric per-table ids.
     *
     * @param int|string $id The object ID or UUID.
     *
     * @return void
     *
     * @spec exclude Part of the find() facade; read behaviour owned by object-interactions.
     */
    private function rememberUuidScope(int | string $id): void
    {
        if (is_string($id) === true
            && $this->isUuidFormat(value: $id) === true
            && $this->currentSchema !== null
        ) {
            $this->uuidScopeCache[$id] = [
                'register' => $this->currentRegister,
                'schema'   => $this->currentSchema,
            ];
        }
    }//end rememberUuidScope()

    /**
     * Log the processing read and render the found object in its current register and schema.
     *
     * @param ObjectEntity      $object  The found object.
     * @param ObjectFindRequest $request The find() call.
     *
     * @return ObjectEntity The rendered object.
     *
     * @throws RuntimeException When no schema is set.
     *
     * @spec exclude Part of the find() facade; render behaviour owned by files-render-extension.
     */
    private function renderFoundObject(ObjectEntity $object, ObjectFindRequest $request): ObjectEntity
    {
        $renderRequest = $this->foundObjectRenderRequest(request: $request);

        // AVG / GDPR per-access read logging (verwerkingenlogging). Fail-soft and
        // gated on the schema's `x-openregister-processing` opt-in.
        $this->logProcessingRead(object: $object);

        return $this->read->renderHandler->render(
            entity: $object,
            request: $renderRequest,
            _rbac: $request->rbac,
            _multitenancy: $request->multitenancy
        );
    }//end renderFoundObject()

    /**
     * The find request the options describe, with both access checks on.
     *
     * @param int|string                 $id      The object ID or UUID.
     * @param PublishedObjectFindOptions $options What to retrieve with it.
     *
     * @return ObjectFindRequest
     */
    private function findRequest(int|string $id, PublishedObjectFindOptions $options): ObjectFindRequest
    {
        return new ObjectFindRequest(
            id: $id,
            extend: $options->extend,
            files: $options->files,
            rbac: true,
            multitenancy: true,
            audit: $options->audit
        );
    }//end findRequest()

    /**
     * The same find request with a string id and without an audit entry.
     *
     * @param ObjectFindRequest $request The request as the caller made it.
     *
     * @return ObjectFindRequest
     */
    private function unaudited(ObjectFindRequest $request): ObjectFindRequest
    {
        return new ObjectFindRequest(
            id: (string) $request->id,
            extend: $request->extend,
            files: $request->files,
            rbac: $request->rbac,
            multitenancy: $request->multitenancy,
            audit: false
        );
    }//end unaudited()

    /**
     * Find all objects matching the configuration.
     *
     * @param array $config        Configuration array containing:
     *                             - limit: Maximum number of
     *                             objects to return - offset:
     *                             Number of objects to skip -
     *                             filters: Filter criteria -
     *                             sort: Sort criteria - search:
     *                             Search term - extend:
     *                             Properties to extend - files:
     *                             Whether to include file
     *                             information - uses: Filter by
     *                             object usage - register:
     *                             Optional register to filter by
     *                             - schema: Optional schema to
     *                             filter by - unset: Fields to
     *                             unset from results - fields:
     *                             Fields to include in results -
     *                             ids: Array of IDs or UUIDs to
     *                             filter by
     * @param bool  $_rbac         Whether to apply RBAC checks (default: true).
     * @param bool  $_multitenancy Whether to apply multitenancy filtering (default: true).
     *
     * @return array Array of objects matching the configuration
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     * @SuppressWarnings(PHPMD.CyclomaticComplexity)  Complex configuration handling requires multiple branches
     * @SuppressWarnings(PHPMD.NPathComplexity)       Many configuration options create many execution paths
     *
     * @spec exclude Facade preparing config then delegating to the GetObject handler; list/search behavior owned by zoeken-filteren.
     */
    #[\Override]
    public function findAll(array $config=[], bool $_rbac=true, bool $_multitenancy=true): array
    {
        return $this->findAllRendered(config: $config, access: new AccessFlags(rbac: $_rbac, multitenancy: $_multitenancy));
    }//end findAll()

    /**
     * Load the rows of one findAll() call and render them.
     *
     * @param array       $config The findAll() configuration (filters, limit, offset, extend, ...).
     * @param AccessFlags $access The caller's RBAC and multitenancy flags.
     *
     * @return array The rendered objects.
     *
     * @spec exclude Private step of findAll(); list/render behaviour owned by the render handler.
     */
    private function findAllRendered(array $config, AccessFlags $access): array
    {
        $this->discardPendingSchemaRef();
        // Prepare configuration and set context.
        $config = $this->prepareFindAllConfig(config: $config);

        // Render via renderRows, which batch-preloads ALL related objects in
        // one query before the per-row render (optimize-object-render-hot-path).
        // A previous code path pre-resolved registers/schemas and looped
        // renderEntity() per row, causing an N+1 on any `?_extend=` list.
        // renderRows() performs the identical per-row renderEntity() rendering,
        // only with the relation/file caches pre-warmed, so output is unchanged;
        // registers/schemas were a pre-resolution optimization renderEntity()
        // reproduces internally, not a correctness input.
        // The selection keeps findAll()'s mapping as it was: `unset` reaches the filter slot.
        $selection = RenderSelection::fromQuery(
            query: ['_filter' => ($config['unset'] ?? null), '_fields' => ($config['fields'] ?? null)],
            extend: ($config['extend'] ?? [])
        );
        return $this->read->renderHandler->renderRows(
            entities: $this->loadFindAllRows(config: $config, access: $access),
            selection: $selection,
            _rbac: $access->rbac,
            _multitenancy: $access->multitenancy
        );
    }//end findAllRendered()

    /**
     * Prepare findAll configuration and set context.
     *
     * @param array $config Configuration array
     *
     * @return array Prepared configuration
     */
    private function prepareFindAllConfig(array $config): array
    {
        // Convert extend to an array if it's a string.
        if (($config['extend'] ?? null) !== null && is_string($config['extend']) === true) {
            $config['extend'] = explode(',', $config['extend']);
        }

        $this->applyScope(
            register: $this->scalarFilter(config: $config, key: 'register'),
            schema: $this->scalarFilter(config: $config, key: 'schema')
        );

        return $config;
    }//end prepareFindAllConfig()

    /**
     * Read a filter that names one register or schema, not a list and not empty.
     *
     * @param array  $config The findAll() configuration.
     * @param string $key    The filter name.
     *
     * @return mixed The filter value, or null when it names nothing.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     * @see  https://github.com/ConductionNL/openregister/issues/2426
     */
    private function scalarFilter(array $config, string $key): mixed
    {
        // Where a caller may name the register or schema, most specific first:
        // `filters`, then `filters.@self` (pipelinq's POS line lookups), then the
        // top-level key findAll()'s docblock documents. Without the last read a
        // documented `findAll(['schema' => 7])` ran unscoped and matched nothing.
        $candidates = [
            ($config['filters'][$key] ?? null),
            ($config['filters']['@self'][$key] ?? null),
            ($config[$key] ?? null),
        ];
        foreach ($candidates as $value) {
            if (is_array($value) === false && empty($value) === false) {
                return $value;
            }
        }

        return null;
    }//end scalarFilter()

    /**
     * Counts the number of objects matching the given criteria.
     *
     * @param array $config Configuration array containing:
     *                      - limit: Maximum number of objects to return
     *                      - offset: Number of objects to skip
     *                      - filters: Filter criteria
     *                      - sort: Sort criteria
     *                      - search: Search term
     *                      - extend: Properties to extend
     *                      - files: Whether to include file information
     *                      - uses: Filter by object usage
     *                      - register: Optional register to filter by
     *                      - schema: Optional schema to filter by
     *                      - unset: Fields to unset from results
     *                      - fields: Fields to include in results
     *                      - ids: Array of IDs or UUIDs to filter by
     *
     * @return int The number of matching objects.
     *
     * @throws \Exception If register or schema is not set
     *
     * @spec exclude Facade injecting register/schema context then delegating to ObjectMapper::countAll(); count behavior owned by zoeken-filteren.
     */
    #[\Override]
    public function count(
        array $config=[]
    ): int {
        $this->discardPendingSchemaRef();
        // Scope the count to the current register/schema context (set via
        // setRegister()/setSchema()) by passing them to the mapper as typed
        // params. Without them MagicMapper::countAll() sums EVERY register/schema
        // table — i.e. the whole instance — so a context-scoped caller would get
        // the global object total instead of its own. Any extra ad-hoc filters
        // travel in $config['filters'] and are applied within the scoped table(s).
        unset($config['limit']);

        $named = $this->countNamedTable(config: $config);
        if ($named !== null) {
            return $named;
        }

        return $this->objectMapper->countAll(
            _filters: $config['filters'] ?? [],
            schema: $this->currentSchema,
            register: $this->currentRegister
        );
    }//end count()

    /**
     * Count the one table a count's filters name, as findAll() reads it.
     *
     * Without it a count whose filters name one register and one schema, but that
     * set no context, probed every magic table (pipelinq's blast list: 0.6 s for 3 rows).
     * The caller's context is put back afterwards.
     *
     * @param array $config The count() configuration.
     *
     * @return int|null The count, or null when the filters do not name one resolvable table.
     *
     * @spec openspec/specs/object-interactions/spec.md
     */
    private function countNamedTable(array $config): ?int
    {
        $register = $this->scalarFilter(config: $config, key: 'register');
        $schema   = $this->scalarFilter(config: $config, key: 'schema');
        if ($register === null || $schema === null) {
            return null;
        }

        try {
            return $this->preservingScope(operation: fn (): int => $this->countInConfigScope(config: $config));
        } catch (OcpDoesNotExistException | SchemaNotInRegisterException $e) {
            return null;
        }
    }//end countNamedTable()

    /**
     * Scope to the config's register and schema, then count the objects that match its filters.
     *
     * The caller has checked that both are named; scalarFilter() reads only the config.
     *
     * @param array $config The count config; its `filters` narrow the count.
     *
     * @return int
     */
    private function countInConfigScope(array $config): int
    {
        $this->applyScope(
            register: $this->scalarFilter(config: $config, key: 'register'),
            schema: $this->scalarFilter(config: $config, key: 'schema')
        );
        return $this->objectMapper->countAll(
            _filters: ($config['filters'] ?? []),
            schema: $this->currentSchema,
            register: $this->currentRegister
        );
    }//end countInConfigScope()

    /**
     * Find objects by their relations.
     *
     * @param string $search       The URI or UUID to search for in relations
     * @param bool   $partialMatch No effect: every lookup matches the UUID anywhere in a row. Kept for callers.
     *
     * @return \OCA\OpenRegister\Db\ObjectEntity[]
     *
     * @psalm-return list<\OCA\OpenRegister\Db\ObjectEntity>
     *
     * @spec exclude One-line delegation to ObjectMapper::findByRelation(); relation lookup owned by nextcloud-entity-relations.
     */
    #[\Override]
    public function findByRelations(string $search, bool $partialMatch=true): array
    {
        // Use the findByRelation method from MagicMapper to find objects by their relations.
        return $this->objectMapper->findByRelation(uuid: $search);
    }//end findByRelations()

    /**
     * Get logs for an object.
     *
     * @param string $uuid          The UUID of the object
     * @param array  $filters       Optional filters to apply
     * @param bool   $_rbac         Whether to apply RBAC checks (default: true).
     * @param bool   $_multitenancy Whether to apply multitenancy filtering (default: true).
     *
     * @return \OCA\OpenRegister\Db\AuditTrail[] Array of log entries
     *
     * @psalm-return array<\OCA\OpenRegister\Db\AuditTrail>
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     *
     * @spec exclude Find-then-delegate to GetObject::findLogs(); audit-log read owned by audit-trail-immutable.
     */
    #[\Override]
    public function getLogs(string $uuid, array $filters=[], bool $_rbac=true, bool $_multitenancy=true): array
    {
        return $this->read->getHandler->findLogs(object: $this->logsSubject(uuid: $uuid, filters: $filters), filters: $filters);
    }//end getLogs()

    /**
     * The object whose trail getLogs() reads.
     *
     * Looked up in one table when the caller names it (the filters' register and
     * schema, else the pair set on this service), instead of across every magic
     * table. A miss there falls back to the scan: a moved object keeps its uuid.
     *
     * @param string $uuid    The object's uuid.
     * @param array  $filters The getLogs() filters.
     *
     * @return ObjectEntity The object.
     *
     * @throws OcpDoesNotExistException When no table holds it.
     */
    private function logsSubject(string $uuid, array $filters): ObjectEntity
    {
        try {
            [$register, $schema] = $this->logsContext(filters: $filters);
            if ($register !== null && $schema !== null) {
                return $this->objectMapper->find(identifier: $uuid, register: $register, schema: $schema);
            }
        } catch (OcpDoesNotExistException) {
            // Not in the named table (or no such table): scan below.
        }

        return $this->objectMapper->find($uuid);
    }//end logsSubject()

    /**
     * The register and schema the logs filters name, both looked up without
     * access checks; the current ones when the filters do not name both.
     *
     * @param array $filters The logs filters.
     *
     * @throws OcpDoesNotExistException When a named register or schema does not exist.
     *
     * @return array{0: Register|null, 1: Schema|null} The register and the schema.
     */
    private function logsContext(array $filters): array
    {
        if (is_scalar($filters['register'] ?? null) === false || is_scalar($filters['schema'] ?? null) === false) {
            return [$this->currentRegister, $this->currentSchema];
        }

        return [
            $this->registerMapper->find(id: (string) $filters['register'], _rbac: false, _multitenancy: false),
            $this->schemaMapper->find(id: (string) $filters['schema'], _rbac: false, _multitenancy: false),
        ];
    }//end logsContext()

    /**
     * Saves an object from an array or ObjectEntity.
     *
     * @param array|ObjectEntity       $object   The object data to save or ObjectEntity instance.
     * @param array|null               $extend   Properties to extend the object with.
     * @param Register|string|int|null $register The register object or its ID/UUID.
     * @param Schema|string|int|null   $schema   The schema object or its ID/UUID.
     * @param string|null              $uuid     The UUID of the object to update (if updating).
     * @param bool                     $_rbac     Whether to apply RBAC checks (default: true).
     * @param bool                     $_multitenancy    Whether to apply multitenancy filtering (default: true).
     *
     * @return ObjectEntity The saved object.
     *
     * @throws Exception If there is an error during save
     * @throws \OCA\OpenRegister\Exception\ObjectExistsException When $failIfExists is true and the identifier is already taken.
     */

    /**
     * Runs one save inside the automatic-transition boundary, with its scope kept local.
     *
     * A SAVE SCOPES ITSELF; IT DOES NOT SCOPE THE NEXT CALLER. See restoreScopeContext()
     * for the contract and for openregister#3408, the defect this leak produced. A caller
     * that anchored the service with setRegister()/setSchema() and then saves WITHOUT
     * naming a scope is unaffected: the snapshot and the restore are the same context.
     *
     * Leaving the OUTERMOST boundary is the first moment at which this write is finished
     * in every sense that matters: the object row, its audit row, and the second update a
     * file-bearing save makes from an in-memory entity. A move applied any earlier is lost
     * to that second write. See AutoTransitionPass.
     *
     * @param array|ObjectEntity $object  The object to save.
     * @param array              $options The arguments of the saveObject() call.
     *
     * @phpstan-param array<array-key, mixed>|ObjectEntity $object
     * @phpstan-param array<string, mixed>                 $options
     * @psalm-param   array<array-key, mixed>|ObjectEntity $object
     * @psalm-param   array<string, mixed>                 $options
     *
     * @return ObjectEntity The rendered object, or the automatic move's result when one applied.
     *
     * @spec exclude Private step of saveObject(); write behaviour owned by the save handler.
     */
    private function saveAtTransitionBoundary(array | ObjectEntity $object, array $options): ObjectEntity
    {
        $this->autoTransitions?->enter();

        try {
            $result = $this->preservingScope(
                operation: fn (): ObjectEntity => $this->saveWithinScope(object: $object, options: $options)
            );
        } finally {
            // Always in a `finally`, never conditionally: an unbalanced enter
            // would leave the pass believing a boundary is still open, and
            // nothing in this request would ever drain again.
            $automatic = ($this->autoTransitions?->leave() ?? []);
        }

        if ($this->autoTransitions === null) {
            return $result;
        }

        return $this->autoTransitions->preferAutomatic(saved: $result, applied: $automatic);
    }//end saveAtTransitionBoundary()

    /**
     * Run one save inside the scope saveObject() opened: check, prepare, persist, invalidate, render.
     *
     * @param array|ObjectEntity $object  The object data or entity to save.
     * @param array              $options The saveObject() arguments other than the object, by name.
     *
     * @return ObjectEntity The saved and rendered object
     *
     * @throws Exception If there is an error during save
     *
     * @SuppressWarnings(PHPMD.StaticAccess) WritePhaseProbe marks are static timing probes
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function saveWithinScope(array | ObjectEntity $object, array $options): ObjectEntity
    {
        $run = $this->openSaveRun(object: $object, options: $options);
        $this->authoriseSaveTarget(run: $run);
        $this->cascadeAndPrepareSave(run: $run);

        return $this->renderSave(run: $run, saved: $this->persistSave(run: $run));
    }//end saveWithinScope()

    /**
     * Sets the context of one save and reads its identifier.
     *
     * The folder-access revalidation cache is bound to this single save call (not the
     * whole FileService/request lifetime), so a cascade save that moves or trashes a
     * folder mid-request can't be waved through on a stale "accessible" verdict from an
     * earlier write.
     *
     * @param array|ObjectEntity $object  The object to save.
     * @param array              $options The arguments of the saveObject() call.
     *
     * @phpstan-param array<array-key, mixed>|ObjectEntity $object
     * @phpstan-param array<string, mixed>                 $options
     * @psalm-param   array<array-key, mixed>|ObjectEntity $object
     * @psalm-param   array<string, mixed>                 $options
     *
     * @return ObjectSaveRun The save, with its normalised object and identifier.
     *
     * @spec exclude Private step of saveObject(); write behaviour owned by the save handler.
     *
     * @SuppressWarnings(PHPMD.StaticAccess) WritePhaseProbe is a process-wide diagnostics probe, a no-op unless armed.
     */
    private function openSaveRun(array | ObjectEntity $object, array $options): ObjectSaveRun
    {
        $this->discardPendingSchemaRef();
        $this->storage->fileService->resetFolderAccessRevalidationCache();

        (new WritePhaseProbe())->mark('start');

        $this->setContextFromParameters(register: $options['register'], schema: $options['schema']);
        [$object, $uuid] = $this->extractUuidAndNormalizeObject(object: $object, uuid: $options['uuid']);

        (new WritePhaseProbe())->mark('pc:context+uuid');

        return new ObjectSaveRun(object: $object, uuid: $uuid, options: $options);
    }//end openSaveRun()

    /**
     * Checks the caller's rights on the save target and settles what the write may do.
     *
     * The write continues with the row the permission check ran on. The save looks its
     * identifier up again without the caller's scope, where the same identifier can name
     * another row (an id that is another row's uuid, a slug that is another row's id).
     *
     * @param ObjectSaveRun $run The save.
     *
     * @return void
     *
     * @spec exclude Private step of saveObject(); the rules live in checkSavePermissions() and guardWriteTarget().
     *
     * @SuppressWarnings(PHPMD.StaticAccess) WritePhaseProbe is a process-wide diagnostics probe, a no-op unless armed.
     */
    private function authoriseSaveTarget(ObjectSaveRun $run): void
    {
        $this->bindSaveToCheckedRow(run: $run);

        (new WritePhaseProbe())->mark('pc:permissions.check');

        $run->options['failIfExists'] = $this->guardWriteTarget(
            uuid: $run->uuid,
            failIfExists: $run->options['failIfExists'],
            stored: $run->stored
        );

        // A null identifier here is what tells a create from a user-provided UUID.
        $run->isCreate = ($run->uuid === null);

        (new WritePhaseProbe())->mark('pc:permissions');
    }//end authoriseSaveTarget()

    /**
     * Runs the permission check and points the save at the row it ran on.
     *
     * @param ObjectSaveRun $run The save.
     *
     * @return void
     *
     * @spec exclude Private step of saveObject(); the rules live in checkSavePermissions().
     */
    private function bindSaveToCheckedRow(ObjectSaveRun $run): void
    {
        $checked = $this->checkSavePermissions(run: $run);
        if ($checked !== null) {
            $run->uuid = $checked;
        } else if ($run->uuid !== null && $run->options['_rbac'] === true && $this->currentSchema !== null) {
            // Nothing the caller may see answers to this identifier: the write may only insert.
            $run->options['failIfExists'] = true;
        }
    }//end bindSaveToCheckedRow()

    /**
     * Runs the cascade, prepares the object and clears what the top-level save must not inherit.
     *
     * @param ObjectSaveRun $run The save.
     *
     * @return void
     *
     * @spec exclude Private step of saveObject(); write behaviour owned by the save handler.
     */
    private function cascadeAndPrepareSave(ObjectSaveRun $run): void
    {
        $this->cascadeSave(run: $run);

        $run->object = $this->prepareObjectForSave(
            object: $run->object,
            write: ['uuid' => $run->uuid, 'isCreate' => $run->isCreate, 'stored' => $run->stored]
        );

        $this->settleSaveFolder(run: $run);
    }//end cascadeAndPrepareSave()

    /**
     * Checks the object's folder and clears what the top-level save must not inherit.
     *
     * Request-scoped caches are cleared before a new top-level save operation, so cascade
     * operations benefit from caching while stale data is avoided.
     *
     * @param ObjectSaveRun $run The save.
     *
     * @return void
     *
     * @spec exclude Private step of saveObject(); the folder rule lives in ensureObjectFolder().
     *
     * @SuppressWarnings(PHPMD.StaticAccess) WritePhaseProbe is a process-wide diagnostics probe, a no-op unless armed.
     */
    private function settleSaveFolder(ObjectSaveRun $run): void
    {
        (new WritePhaseProbe())->mark('folder.readonly');
        $this->ensureObjectFolder(
            uuid: $run->uuid,
            currentUser: $run->options['currentUser'],
            stored: $run->stored
        );
        (new WritePhaseProbe())->mark('folder.ensure');

        $this->saveHandler->clearAllCaches();
        (new WritePhaseProbe())->mark('folder');
    }//end settleSaveFolder()

    /**
     * Saves the nested objects of this save.
     *
     * Nested objects the cascade creates are checked for create rights unless this save
     * runs with RBAC off.
     *
     * @param ObjectSaveRun $run The save.
     *
     * @return void
     *
     * @spec exclude Private step of saveObject(); the create rule lives in the save handler.
     */
    private function cascadeSave(ObjectSaveRun $run): void
    {
        $this->saveHandler->enterCascadeScope(_rbac: $run->options['_rbac']);
        try {
            [$run->object, $run->uuid] = $this->handleCascadingWithContextPreservation(
                object: $run->object,
                uuid: $run->uuid
            );
        } finally {
            $this->saveHandler->leaveCascadeScope();
        }
    }//end cascadeSave()

    /**
     * Renders the saved object for the caller.
     *
     * @param ObjectSaveRun $run   The save.
     * @param ObjectEntity  $saved The saved object.
     *
     * @return ObjectEntity The rendered object.
     *
     * @spec exclude Private step of saveObject(); render behaviour owned by RenderObject.
     *
     * @SuppressWarnings(PHPMD.StaticAccess) WritePhaseProbe is a process-wide diagnostics probe, a no-op unless armed.
     */
    private function renderSave(ObjectSaveRun $run, ObjectEntity $saved): ObjectEntity
    {
        $renderedObject = $this->read->renderHandler->render(
            entity: $saved,
            request: self::saveRenderRequest(run: $run),
            _rbac: $run->options['_rbac'],
            _multitenancy: $run->options['_multitenancy']
        );
        (new WritePhaseProbe())->mark('render');
        (new WritePhaseProbe())->flush();

        return $renderedObject;
    }//end renderSave()

    /**
     * Refuse a write the target does not take, and say whether the write must insert only.
     *
     * A type backed by a saved view lists the view's rows and takes no write
     * (405, like append-only). A transferred object (archiefstatus overgebracht)
     * is read-only. On an append-only schema an existing object refuses the
     * update; a uuid that does not exist yet is an insert with a caller-chosen
     * id (xAPI stores a statement under its own id), made insert-only all the
     * way down so a concurrent insert of the same uuid loses at the `_uuid`
     * unique constraint with a 409 instead of being applied as an update.
     *
     * @param string|null $uuid         The uuid being written, or null for a create.
     * @param bool        $failIfExists Whether the caller asked for an insert-only write.
     * @param ObjectEntity|null $stored The row the permission check of this save found, if any.
     *
     * @return bool Whether the write must insert only.
     *
     * @throws Exception When the target refuses the write.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function guardWriteTarget(?string $uuid, bool $failIfExists, ?ObjectEntity $stored=null): bool
    {
        if ($uuid === null) {
            $this->rejectIfViewBacked(operation: 'create');
            return $failIfExists;
        }

        $this->rejectIfViewBacked(operation: 'update');
        $this->rejectIfTransferred(uuid: $uuid, access: new AccessFlags(rbac: true, multitenancy: true), stored: $stored);
        $appendOnly = $this->appendOnlySchema();
        if ($appendOnly === null) {
            return $failIfExists;
        }

        $this->rejectIfAppendOnlyTargetExists(appendOnly: $appendOnly, uuid: $uuid, stored: $stored);

        return true;
    }//end guardWriteTarget()

    /**
     * Refuse an update of an object that already exists in an append-only schema.
     *
     * @param Schema            $appendOnly The append-only schema the write targets
     * @param string            $uuid       The object being written
     * @param ObjectEntity|null $stored     The already loaded object, when the caller has it
     *
     * @return void
     *
     * @throws AppendOnlyException When the target already exists
     */
    private function rejectIfAppendOnlyTargetExists(Schema $appendOnly, string $uuid, ?ObjectEntity $stored=null): void
    {
        if ($this->appendOnlyTargetExists(uuid: $uuid, stored: $stored) === true) {
            throw new AppendOnlyException(
                schemaIdentifier: ($appendOnly->getSlug() ?? (string) $appendOnly->getId()),
                operation: 'update'
            );
        }
    }//end rejectIfAppendOnlyTargetExists()

    /**
     * The current schema when it is append-only, else null.
     *
     * @return Schema|null The append-only schema.
     */
    private function appendOnlySchema(): ?Schema
    {
        if ($this->currentSchema === null || $this->currentSchema->isAppendOnly() === false) {
            return null;
        }

        return $this->currentSchema;
    }//end appendOnlySchema()

    /**
     * Apply defaults and run every check that comes before the write.
     *
     * Defaults come before validation, so a computed or derived property can
     * override an invalid incoming value, and a property that is both required
     * and derived can be created. Expression defaults and the lifecycle seed
     * apply on CREATE only. Dates are normalised (a datetime for a date field is
     * cast to the date) so validation passes. An update that sends back the mask
     * of an explicit-reveal value keeps the stored value. The declared bounds
     * hold on every write, before the validator, so the caller reads that
     * sentence rather than a JSON-pointer complaint. After validation, readOnly
     * holds on UPDATE and a lens takes no value on any write.
     *
     * @param array $object The object data.
     * @param array $write  The uuid and whether the write is a create.
     *
     * @return array The object data ready to save.
     *
     * @throws ValidationException When the schema is not resolved or a check fails.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     *
     * @SuppressWarnings(PHPMD.StaticAccess) WritePhaseProbe is a process-wide diagnostics probe, a no-op unless armed.
     */
    private function prepareObjectForSave(array $object, array $write): array
    {
        $this->assertSaveSchemaResolved();
        $this->enforceSystemOwned(object: $object, write: $write);
        $object = $this->applySaveDefaults(object: $object, isCreate: $write['isCreate']);

        (new WritePhaseProbe())->mark('prepare+cascade');
        if ($write['isCreate'] === false) {
            $object = $this->restoreMaskedReveals(object: $object, uuid: $write['uuid'], stored: ($write['stored'] ?? null));
        }

        $this->assertSaveIsValid(object: $object, write: $write);
        return $object;
    }//end prepareObjectForSave()

    /**
     * Refuse a save whose schema could not be resolved from the request.
     *
     * It is a structured 400 here, not a raw TypeError 500 in the steps after it.
     *
     * @return void
     *
     * @throws ValidationException When no schema is set.
     *
     * @spec exclude Private step of prepareObjectForSave(); the guard itself.
     */
    private function assertSaveSchemaResolved(): void
    {
        if ($this->currentSchema === null) {
            throw new ValidationException(
                message: 'Schema could not be resolved for this object; provide a valid register/schema.'
            );
        }
    }//end assertSaveSchemaResolved()

    /**
     * Fills the defaults of the current schema and normalises date values.
     *
     * @param array $object   The object data.
     * @param bool  $isCreate Whether this save creates the object.
     *
     * @phpstan-param array<array-key, mixed> $object
     * @psalm-param   array<array-key, mixed> $object
     *
     * @return array The object data with its defaults.
     *
     * @phpstan-return array<array-key, mixed>
     * @psalm-return   array<array-key, mixed>
     *
     * @spec exclude Private step of saveObject(); defaults owned by the save handler.
     */
    private function applySaveDefaults(array $object, bool $isCreate): array
    {
        $object = $this->saveHandler->applyAlwaysDefaults(schema: $this->currentSchema, data: $object);
        if ($isCreate === true) {
            $object = $this->saveHandler->applyExpressionDefaults(schema: $this->currentSchema, data: $object);
        }

        $object = $this->normalizeDateValues(object: $object);
        if ($isCreate === true) {
            $object = $this->saveHandler->seedLifecycleFieldOnCreate(schema: $this->currentSchema, data: $object);
        }

        return $object;
    }//end applySaveDefaults()

    /**
     * Refuses data the schema does not allow on this write.
     *
     * @param array $object The object data.
     * @param array $write  The `uuid` and `isCreate` of this write.
     *
     * @phpstan-param array<array-key, mixed>                $object
     * @phpstan-param array{uuid: ?string, isCreate: bool}   $write
     * @psalm-param   array<array-key, mixed>                $object
     * @psalm-param   array{uuid: ?string, isCreate: bool}   $write
     *
     * @return void
     *
     * @spec exclude Private step of saveObject(); the rules live in the enforce and validate units it calls.
     *
     * @SuppressWarnings(PHPMD.StaticAccess) WritePhaseProbe is a process-wide diagnostics probe, a no-op unless armed.
     */
    private function assertSaveIsValid(array $object, array $write): void
    {
        $this->enforceDeclaredShapes(object: $object);

        $updateUuid = $write['uuid'];
        if ($write['isCreate'] === true) {
            $updateUuid = null;
        }

        $this->validateObjectIfRequired(object: $object, uuid: $updateUuid, stored: ($write['stored'] ?? null));
        (new WritePhaseProbe())->mark('validate');

        $this->enforceReadOnlyOnUpdate(object: $object, uuid: $write['uuid'], stored: ($write['stored'] ?? null));
        $this->enforceLensesAreReadOnly(object: $object);
    }//end assertSaveIsValid()

    /**
     * Set register and schema context from parameters.
     *
     * @param Register|string|int|null $register Register parameter
     * @param Schema|string|int|null   $schema   Schema parameter
     *
     * @return void
     */
    private function setContextFromParameters(
        Register | string | int | null $register,
        Schema | string | int | null $schema
    ): void {
        // A CALLER THAT NAMES BOTH CANNOT INHERIT A PENDING REF FROM ANYWHERE.
        //
        // `setRegister()` re-resolves `$currentSchemaRef` so the chain
        // `setSchema($s)->setRegister($r)` still scopes. That ref is instance
        // state, and ObjectService is reused for many operations in one process,
        // so an operation that set a schema and never set a register leaves one
        // behind. The NEXT caller's `setRegister()` then consumes it — and is
        // refused with a slug it never asked for.
        //
        // #2792 made the ref single-use, which stops it being consumed twice. It
        // does not stop it being consumed ONCE by the wrong operation, and that
        // is the failure still live on `development`:
        //
        //   POST /apps/docudesk/api/templates
        //   Failed to create template: Schema slug "application" is not carried
        //   by register "docudesk" (id 19) …
        //
        // Docudesk asked for register 19 / schema 18 (`template`). `application`
        // is openbuild's schema, from an unrelated earlier call on the same
        // instance. Measured on buildiq E2E 2026-08-22 12:26 UTC, which is after
        // #2792 landed at 11:09.
        //
        // When BOTH are supplied there is nothing to inherit: the caller has
        // named the pair outright, so any pending ref is by definition stale.
        // Dropping it here leaves the setSchema()/setRegister() order-independence
        // intact for callers that genuinely use that chain, and keeps the register
        // boundary exactly as strict — the schema below is still resolved inside
        // the register named here.
        if ($register !== null && $schema !== null) {
            $this->clearPendingSchemaRef();
        }

        $this->applyScope(register: $register, schema: $schema);
    }//end setContextFromParameters()

    /**
     * Drop a pending schema ref left behind by an earlier operation.
     *
     * Named rather than inlined so the one place that owns this state is
     * greppable: `$currentSchemaRef` is written by setSchema(), consumed by
     * setRegister(), and discarded here.
     *
     * @return void
     */
    private function clearPendingSchemaRef(): void
    {
        $this->currentSchemaRef = null;

    }//end clearPendingSchemaRef()

    /**
     * Extract UUID and normalize object to array format.
     *
     * @param array|ObjectEntity $object Input object
     * @param string|null        $uuid   Provided UUID
     *
     * @return array{0: array, 1: string|null} [normalized object array, extracted UUID]
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function extractUuidAndNormalizeObject(array | ObjectEntity $object, ?string $uuid): array
    {
        // Handle ObjectEntity input - extract UUID and convert to array.
        if ($object instanceof ObjectEntity === true) {
            // If no UUID was passed, use the UUID from the existing object.
            $uuid ??= $object->getUuid();
            $object = $object->getObject();
        }

        // Else an ID provided in the object data.
        $uuid ??= $this->providedObjectId(object: $object);

        return [$object, $uuid];
    }//end extractUuidAndNormalizeObject()

    /**
     * Check permissions for save operation (CREATE or UPDATE).
     *
     * @param ObjectSaveRun $run The save: its uuid (null for CREATE, set for UPDATE), the incoming
     *                           object data a create rule's match reads, and its `_rbac` and
     *                           `_multitenancy` options.
     *
     * @return string|null The uuid of the stored row the update check ran on, or null for a create
     *                     check or when there is no schema to check against.
     *
     * @throws Exception If permission check fails
     */
    private function checkSavePermissions(ObjectSaveRun $run): ?string
    {
        if ($this->currentSchema === null) {
            return null;
        }

        // A create rule may carry a `match` on the object being created, so the
        // create question is asked about the incoming data (openregister#4094).
        return $this->authoriseSave(
            run: $run,
            request: new SaveAccessRequest(
                uuid: $run->uuid,
                rbac: $run->options['_rbac'],
                incoming: $this->buildIncomingObjectForCreateCheck(object: $run->object),
                multitenancy: $run->options['_multitenancy']
            )
        );
    }//end checkSavePermissions()

    /**
     * Ask the permission a save needs: create without a uuid, otherwise by what the uuid resolves to.
     *
     * @param SaveAccessRequest $request What the save asks for.
     * @param ObjectSaveRun $run The save; keeps the stored row the check judged.
     *
     * @return string|null The uuid of the stored row the write lands on, null for a create.
     *
     * @throws Exception If permission check fails
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function authoriseSave(SaveAccessRequest $request, ObjectSaveRun $run): ?string
    {
        // No UUID provided, this is a CREATE operation.
        if ($request->uuid === null) {
            $this->assertMayCreate(request: $request);
            return null;
        }

        // UUID provided - check if object exists to determine CREATE vs UPDATE.
        //
        // Scope the lookup to the register and schema being written to. Left
        // unscoped, this resolved the UUID by UNION-ing every magic table on the
        // instance. It was also the wrong question: the permission being checked
        // is "may I write THIS object in THIS schema", so an object of the same
        // UUID living in another register/schema must not supply the owner the
        // check is made against. Not finding it here means the same thing it has
        // always meant — treat the write as a create with a caller-chosen UUID.
        try {
            $run->stored = $this->assertMayUpdateStored(request: $request);
            return $run->stored->getUuid();
        } catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
            return $this->authoriseUnseenWrite(request: $request);
        }
    }//end authoriseSave()

    /**
     * Authorise a write to a uuid this schema has no visible row for.
     *
     * A row hidden from the caller is refused or returned; a new object's uuid
     * must not be numeric or upper case.
     *
     * @param SaveAccessRequest $request The write being authorised.
     *
     * @return string|null The stored uuid when a hidden row takes the write, else null (a create).
     *
     * @spec exclude Private step of authoriseSave(); the not-found branch.
     */
    private function authoriseUnseenWrite(SaveAccessRequest $request): ?string
    {
        $stored = $this->assertMayWriteUnseen(request: $request);
        if ($stored === null) {
            $this->refuseANumericUuidForANewObject(uuid: $request->uuid, _rbac: $request->rbac);
            $this->refuseAnUpperCaseUuidForANewObject(uuid: $request->uuid, _rbac: $request->rbac);
        }

        return $stored;
    }//end authoriseUnseenWrite()

    /**
     * Refuse a new object whose caller-chosen uuid is only digits.
     *
     * An identifier of digits also names a row by its id, and a uuid wins over
     * an id when an identifier is resolved. A new object stored under such a uuid
     * would later answer for the object that gets that id. Skipped with RBAC off:
     * an administrator, a job or an import is judged by its caller.
     *
     * @param string $uuid  The uuid the save names, which no stored row holds.
     * @param bool   $_rbac Whether the write is judged for the signed-in caller.
     *
     * @return void
     *
     * @throws ValidationException When the uuid is only digits.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function refuseANumericUuidForANewObject(string $uuid, bool $_rbac): void
    {
        if ($_rbac === false || ctype_digit(trim($uuid)) === false) {
            return;
        }

        throw new ValidationException(
            message: 'An identifier of only digits names a stored object by its id and cannot be the uuid of a new object.'
        );
    }//end refuseANumericUuidForANewObject()

    /**
     * Refuse a new object whose caller-chosen uuid is a UUID with upper-case letters.
     *
     * A uuid is matched without regard to case on some databases and with it on
     * others, so two spellings of one UUID could name two rows. New objects take
     * the lower-case form. Skipped with RBAC off, as for the digits-only refusal.
     *
     * @param string $uuid  The uuid the save names, which no stored row holds.
     * @param bool   $_rbac Whether the write is judged for the signed-in caller.
     *
     * @return void
     *
     * @throws ValidationException When the uuid is a UUID that is not lower case.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function refuseAnUpperCaseUuidForANewObject(string $uuid, bool $_rbac): void
    {
        if ($_rbac === false || $uuid === strtolower($uuid)) {
            return;
        }

        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $uuid) !== 1) {
            return;
        }

        throw new ValidationException(
            message: 'The uuid of a new object is written in lower case: use "'.strtolower($uuid).'".'
        );
    }//end refuseAnUpperCaseUuidForANewObject()

    /**
     * Find the row a uuid names for this caller and ask the update permission on it.
     *
     * @param SaveAccessRequest $request What the save asks for.
     *
     * @return ObjectEntity The stored row the caller may update.
     *
     * @throws \OCP\AppFramework\Db\DoesNotExistException When the caller does not see such a row.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function assertMayUpdateStored(SaveAccessRequest $request): ObjectEntity
    {
        $existingObject = $this->objectMapper->find(
            identifier: $request->uuid,
            register: $this->currentRegister,
            schema: $this->currentSchema
        );

        $this->refuseACrossingUpdate(stored: $existingObject, request: $request);
        $this->assertMayUpdate(stored: $existingObject, _rbac: $request->rbac);

        return $existingObject;
    }//end assertMayUpdateStored()

    /**
     * Refuse an update of a row of another organisation that no marked update rule allows.
     *
     * The caller sees the row, possibly through a read rule that reaches across
     * organisations, and the update rule it is judged by next does not look at
     * organisations. So a row inside the caller's organisations, or with no
     * organisation, is left to the update rule; any other row only to an update
     * rule marked `crossOrganisation: true`. Skipped when the write does not keep
     * to the caller's organisations or RBAC is off (an administrator, a job).
     *
     * @param ObjectEntity      $stored  The stored row the caller sees.
     * @param SaveAccessRequest $request What the save asks for.
     *
     * @return void
     *
     * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When no marked update rule reaches the row.
     *
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    private function refuseACrossingUpdate(ObjectEntity $stored, SaveAccessRequest $request): void
    {
        if ($request->rbac === false || $request->multitenancy === false || $this->updateStaysInReach(stored: $stored) === true) {
            return;
        }

        throw new NotAuthorizedException(message: 'You may not change this object.');
    }//end refuseACrossingUpdate()

    /**
     * Whether an update of a stored row stays within the caller's organisations:
     * the row has none, the caller's organisations hold it, or the update
     * crosses none.
     *
     * @param ObjectEntity $stored The stored row.
     *
     * @return bool True when the update may go ahead.
     */
    private function updateStaysInReach(ObjectEntity $stored): bool
    {
        return trim((string) $stored->getOrganisation()) === ''
            || $this->objectMapper->callerOrganisationsHold(row: $stored) === true
            || $this->permissionHandler->updateCrossesOrganisations(schema: $this->currentSchema, row: $stored) === true;
    }//end updateStaysInReach()

    /**
     * Ask the permissions of a write to a uuid the caller does not see: new, or stored and hidden.
     *
     * @param SaveAccessRequest $request What the save asks for.
     *
     * @return string|null The hidden row's uuid, null for a create with a caller-chosen uuid.
     *
     * @throws Exception If permission check fails
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function assertMayWriteUnseen(SaveAccessRequest $request): ?string
    {
        $hidden = $this->hiddenStoredRow(uuid: $request->uuid, _rbac: $request->rbac);

        $this->assertMayCreate(request: $request);
        if ($hidden === null) {
            return null;
        }

        // Stored but hidden: the write lands on that row, so it must keep to
        // the caller's organisations and pass the update rule against it. The
        // draft refusal comes after the create, append-only and organisation
        // refusals, so its own answer is only given inside the caller's
        // organisations and does not tell which uuids hold a draft elsewhere.
        $this->refuseAWriteOntoAnAppendOnlyRow();
        $this->refuseAnotherOrganisationsRow(hidden: $hidden, _multitenancy: $request->multitenancy);
        $this->refuseSomebodyElsesDraft(stored: $hidden);
        $this->assertMayUpdate(stored: $hidden, _rbac: $request->rbac);

        return $hidden->getUuid();
    }//end assertMayWriteUnseen()

    /**
     * Refuse a write onto a stored row the caller cannot read when the schema is append-only.
     *
     * Every write onto a stored row of an append-only schema gets one answer from
     * guardWriteTarget(), visible or not. Answering a hidden row the same
     * way before the organisation refusal and the update rule are asked keeps
     * them from telling which rows belong to another organisation.
     *
     * @return void
     *
     * @throws AppendOnlyException When the schema is append-only.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function refuseAWriteOntoAnAppendOnlyRow(): void
    {
        if ($this->currentSchema?->isAppendOnly() !== true) {
            return;
        }

        throw new AppendOnlyException(
            schemaIdentifier: ($this->currentSchema->getSlug() ?? (string) $this->currentSchema->getId()),
            operation: 'update'
        );
    }//end refuseAWriteOntoAnAppendOnlyRow()

    /**
     * Refuse a write by uuid onto a stored row outside the caller's organisations.
     *
     * The caller's own lookup did not find the row, and the update rule it is
     * judged by next does not look at organisations. So the row's organisation
     * is compared with the caller's organisation scope directly, without the
     * read rules: a `public` read rule that lifts the organisation filter for
     * reading must not let a write land on another organisation's row. A row
     * the read rules hide inside the caller's organisations is left to the
     * update rule, as before. Skipped when the write does not keep to the
     * caller's organisations (an administrator, a job).
     *
     * @param ObjectEntity $hidden        The stored row the caller cannot read.
     * @param bool         $_multitenancy Whether the write keeps to the caller's organisations.
     *
     * @return void
     *
     * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the row belongs to another organisation.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function refuseAnotherOrganisationsRow(ObjectEntity $hidden, bool $_multitenancy): void
    {
        if ($_multitenancy === false || $this->objectMapper->callerOrganisationsHold(row: $hidden) === true) {
            return;
        }

        throw new NotAuthorizedException(message: 'You may not change this object.');
    }//end refuseAnotherOrganisationsRow()

    /**
     * The stored row a uuid names past the read rule, for a write the caller's own lookup did not find.
     *
     * A draft answers to its owner only (decision 180), and that rule lives in
     * the read query. The caller's lookup therefore does not find somebody
     * else's draft, and the write went on as a create under a chosen uuid,
     * judged by the schema's create rule, and was then stored over the draft.
     * Found on a live instance, 12 October 2026.
     *
     * So the uuid is looked up once more, past the read rule, and only for
     * the refusals of a write onto a hidden row. Skipped with RBAC off: an
     * administrator, a job and a scope-value owner (decision 195) are judged
     * by their caller.
     *
     * @param string $uuid  The uuid the caller's own lookup did not find.
     * @param bool   $_rbac Whether the write is judged for the signed-in caller.
     *
     * @return ObjectEntity|null The stored row the caller cannot read, null when there is none or RBAC is off.
     *
     * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-not-be-changed-by-somebody-who-cannot-read-it
     */
    private function hiddenStoredRow(string $uuid, bool $_rbac): ?ObjectEntity
    {
        if ($_rbac === false || $this->currentSchema === null) {
            return null;
        }

        try {
            return $this->findStoredRowUnfiltered(uuid: $uuid);
        } catch (\OCP\AppFramework\Db\DoesNotExistException) {
            return null;
        }
    }//end hiddenStoredRow()

    /**
     * Build the transient object a create rule's `match` is evaluated against.
     *
     * The data is the incoming request body without its `@self` block, so a
     * caller cannot supply the metadata a match reads. The organisation is the
     * caller's active organisation, which is the one the save assigns. The owner
     * stays empty: the permission handler grants an owner every action, so a
     * caller-chosen owner would bypass the rule.
     *
     * @param array $object The incoming object data.
     *
     * @return ObjectEntity The transient object, never persisted.
     *
     * @spec openspec/specs/rbac-zaaktype/spec.md
     */
    private function buildIncomingObjectForCreateCheck(array $object): ObjectEntity
    {
        unset($object['@self']);
        // Underscore-prefixed keys name metadata, which the system sets: a body
        // key such as `_owner` must not answer a create rule's match.
        $object = array_filter($object, static fn ($key): bool => str_starts_with((string) $key, '_') === false, ARRAY_FILTER_USE_KEY);

        $incoming = new ObjectEntity();
        $incoming->setObject($object);
        $incoming->setOrganisation($this->permissionHandler->getActiveOrganisationForContext());

        return $incoming;
    }//end buildIncomingObjectForCreateCheck()

    /**
     * Handle cascading relations while preserving context.
     *
     * @param array       $object Object data
     * @param string|null $uuid   Object UUID
     *
     * @return ((array|mixed|string)[]|null|string)[] [processed object, updated UUID]
     *
     * @throws ValidationException When the save resolved no schema.
     *
     * @psalm-return list{array<array|mixed|string>, null|string}
     */
    private function handleCascadingWithContextPreservation(array $object, ?string $uuid): array
    {
        // Store the parent object's register and schema context before cascading.
        // This prevents nested object creation from corrupting the main object's context.
        // A save that resolved no schema (a bare uuid whose row is soft-deleted) is
        // refused as a ValidationException here, not as a TypeError in the cascade.
        $parentRegister = $this->currentRegister;
        $parentSchema   = $this->schemaToValidateAgainst();

        // Pre-validation cascading: Handle inversedBy properties BEFORE validation.
        // This creates related objects and replaces them with UUIDs so validation sees UUIDs, not objects.
        // Note: If currentRegister is NULL (e.g., for seedData objects), pass NULL as registerId.
        $cascadeResult = $this->removal->cascadingHandler->handlePreValidationCascading(
            object: $object,
            schema: $parentSchema,
            uuid: $uuid,
            currentRegister: $this->currentRegister?->getId()
        );
        // The handler returns an [array $object, ?string $uuid] tuple; offset 0
        // always exists, offset 1 may be null — keep the current uuid then.
        $object = $cascadeResult[0];
        $uuid   = ($cascadeResult[1] ?? $uuid);

        $this->restoreParentContext(register: $parentRegister, schema: $parentSchema);

        return [$object, $uuid];
    }//end handleCascadingWithContextPreservation()

    /**
     * Restore the parent object's register and schema context after cascading.
     *
     * Entities, already resolved: clear the pending ref for the same reason
     * as the restore in find().
     *
     * @param Register|null $register The parent's register.
     * @param Schema        $schema   The parent's schema.
     *
     * @return void
     *
     * @spec exclude Private step of handleCascadingWithContextPreservation(); the context restore.
     */
    private function restoreParentContext(?Register $register, Schema $schema): void
    {
        $this->currentRegister  = $register;
        $this->currentSchema    = $schema;
        $this->currentSchemaRef = null;
    }//end restoreParentContext()

    /**
     * The stored object, for deciding whether an update keeps a draft; null when the payload says.
     *
     * Only looked up when the payload names no status and the write is an
     * update, so an ordinary create costs nothing.
     *
     * @param array       $object The payload.
     * @param string|null $uuid   The uuid on an update.
     * @param ObjectEntity|null $stored The row the permission check of this save found, if any.
     *
     * @return ObjectEntity|null The stored object, or null.
     */
    private function existingForDraftCheck(array $object, ?string $uuid, ?ObjectEntity $stored=null): ObjectEntity|null
    {
        if ($uuid === null || $this->carriesExplicitStatus(object: $object) === true) {
            return null;
        }

        return $this->storedInContextOrNull(uuid: $uuid, stored: $stored);
    }//end existingForDraftCheck()

    /**
     * Whether the payload names its own status, so the stored object need not be read.
     *
     * @param array $object The object being written
     *
     * @return bool True when `@self.status` is a string
     */
    private function carriesExplicitStatus(array $object): bool
    {
        return is_string($object['@self']['status'] ?? null);
    }//end carriesExplicitStatus()

    /**
     * The stored object in the current register and schema, looked up without
     * access checks; null when the lookup fails.
     *
     * @param string $uuid The object's UUID.
     * @param ObjectEntity|null $stored The row the permission check of this save found, if any.
     *
     * @return ObjectEntity|null The stored object.
     */
    private function storedInContextOrNull(string $uuid, ?ObjectEntity $stored=null): ?ObjectEntity
    {
        // The row this save's permission check found is the row this identifier
        // names in the same register and schema (openregister#21028).
        $known = $this->storedRowFor(uuid: $uuid, stored: $stored);
        if ($known !== null) {
            return $known;
        }

        return $this->findInCurrentScopeOrNull(uuid: $uuid);
    }//end storedInContextOrNull()

    /**
     * The object with this identifier in the current register and schema, without access checks, or null.
     *
     * @param string $uuid The object identifier.
     *
     * @return ObjectEntity|null
     */
    private function findInCurrentScopeOrNull(string $uuid): ?ObjectEntity
    {
        try {
            return $this->objectMapper->find(
                $uuid,
                register: $this->currentRegister,
                schema: $this->currentSchema,
                _rbac: false,
                _multitenancy: false
            );
        } catch (\Throwable) {
            return null;
        }
    }//end findInCurrentScopeOrNull()

    /**
     * The stored row a masked update is compared with, or null for a create.
     *
     * @param string|null       $uuid   The object's uuid, null on a create.
     * @param ObjectEntity|null $stored The row the permission check of this save found, if any.
     *
     * @return ObjectEntity|null The stored row.
     */
    private function revealBaseline(?string $uuid, ?ObjectEntity $stored): ?ObjectEntity
    {
        if ($uuid === null) {
            return null;
        }

        return $this->storedInContextOrNull(uuid: $uuid, stored: $stored);
    }//end revealBaseline()

    /**
     * Enforce the declared repeating groups and the not-supplied record.
     *
     * Runs on CREATE as well as UPDATE, and whether or not the schema has hard
     * validation switched on. Both are declarations about what the register
     * holds rather than opt-in conveniences: a group with a maximum of three
     * that accepts four rows on the schemas whose administrator left hard
     * validation off is a bound that does not bind.
     *
     * The refusal names the row and the member, which is the whole difference
     * between an authorable repeating group and an array (D-2).
     *
     * @param array $object The candidate object body.
     *
     * @return void
     *
     * @throws ValidationException When a group or the not-supplied record is refused.
     *
     * @spec openspec/specs/runtime-schema-api/spec.md
     */
    private function enforceDeclaredShapes(array $object): void
    {
        if ($this->currentSchema === null) {
            return;
        }

        $violations = $this->declaredShapeViolations(object: $object);
        $messages   = $this->declaredShapeMessages(violations: $violations);
        if ($messages === []) {
            return;
        }

        $this->refuseDeclaredShapes(messages: $messages, violations: $violations);
    }//end enforceDeclaredShapes()

    /**
     * The refusal messages for declared-shape violations: completeness first, then groups, then geometries.
     *
     * @param array{groups: array, incompleteness: array, geometries: array} $violations The violations.
     *
     * @return array
     */
    private function declaredShapeMessages(array $violations): array
    {
        return array_merge(
            $this->violationMessages(violations: $violations['incompleteness']),
            $this->violationMessages(violations: $violations['groups']),
            $this->geometryMessages(geometries: $violations['geometries'])
        );
    }//end declaredShapeMessages()

    /**
     * Log and refuse a write whose repeating groups, not-supplied record or geometries are invalid.
     *
     * @param string[]             $messages   The refusal messages, in order.
     * @param array<string, array> $violations The groups, incompleteness and geometries findings.
     *
     * @return never
     *
     * @throws ValidationException Always.
     */
    private function refuseDeclaredShapes(array $messages, array $violations): never
    {
        $this->logger->info(
            message: '[ObjectService] repeating-group / not-supplied / geometry enforcement rejected the write',
            context: [
                'file'           => __FILE__,
                'line'           => __LINE__,
                'schemaId'       => $this->currentSchema?->getId(),
                'groups'         => $violations['groups'],
                'incompleteness' => $violations['incompleteness'],
                'geometries'     => $violations['geometries'],
            ]
        );

        throw new ValidationException(message: implode(' ', $messages));
    }//end refuseDeclaredShapes()

    /**
     * The messages of a list of shape violations, in order.
     *
     * @param array<int, array{message: string}> $violations The violations.
     *
     * @return string[]
     */
    private function violationMessages(array $violations): array
    {
        $messages = [];
        foreach ($violations as $violation) {
            $messages[] = $violation['message'];
        }

        return $messages;
    }//end violationMessages()

    /**
     * The violations of one rule, as WriteRuleRefusedException carries them.
     *
     * @param array<int, array{property: string, message: string}> $violations The violations.
     * @param string                                               $rule       The rule they broke.
     *
     * @return list<array{property: string, rule: string, message: string}>
     *
     * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-refused-write-rule-names-its-property-and-rule
     */
    private static function ruleViolations(array $violations, string $rule): array
    {
        return array_values(
            array_map(
                static fn (array $violation): array => [
                    'property' => (string) $violation['property'],
                    'rule'     => $rule,
                    'message'  => (string) $violation['message'],
                ],
                $violations
            )
        );
    }//end ruleViolations()

    /**
     * The message of an update refused by readOnly or immutable rules.
     *
     * @param array $readOnly  The readOnly violations.
     * @param array $immutable The immutable violations.
     *
     * @return string The message.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function describeWriteRuleRefusal(array $readOnly, array $immutable): string
    {
        $parts = [];
        if ($readOnly !== []) {
            $parts[] = $this->describeViolations(violations: $readOnly, verb: 'modify readOnly');
        }

        if ($immutable !== []) {
            $parts[] = $this->describeViolations(violations: $immutable, verb: 'change immutable');
        }

        return implode('. ', $parts);
    }//end describeWriteRuleRefusal()

    /**
     * Load the stored business data the write rules compare against.
     *
     * Returns null when this is not a true UPDATE. Anything that prevents the
     * load (not found, RBAC reject, multitenancy filter) means the engine's
     * normal CREATE path will run, and neither `readOnly` nor `immutable`
     * applies to a record that does not exist yet.
     *
     * Passes the already-resolved register and schema so `find()` takes the
     * scoped register/schema-table path directly. Omitting them leaves it to
     * rely on the request's URL scope; under a stale scope it falls back to the
     * deliberate cross-table search (openregister#1520). We are on the save
     * path with both resolved, so there is no reason to risk that fallback.
     *
     * @param array       $object The incoming payload, read only for its `id` key.
     * @param string      $uuid   The object being updated.
     * @param ObjectEntity|null $stored The row the permission check of this save found, if any.
     *
     * @return array|null The stored business data, or null when this is not an update.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function storedDataForWriteRules(array $object, string $uuid, ?ObjectEntity $stored=null): array|null
    {
        $existing = $this->storedInContextOrNull(uuid: $uuid, stored: $stored);
        if ($existing === null) {
            return null;
        }

        $existingData = $existing->getObject();

        // Drop the synthesised `id` key getObject() prepends — the rules apply
        // to schema properties, not to the engine-stamped identifier.
        if (isset($existingData['id']) === true && isset($object['id']) === false) {
            unset($existingData['id']);
        }

        return $existingData;
    }//end storedDataForWriteRules()

    /**
     * Name the properties a write rule refused, in one sentence.
     *
     * Extracted so `enforceReadOnlyOnUpdate()` reads as two rules and a
     * message rather than two rules and two copies of the same pluralisation.
     * The copies were also what pushed that method's NPath complexity past the
     * threshold when the second rule arrived.
     *
     * @param array $violations The violation rows, each carrying a `property`.
     * @param string $verb What the caller tried to do, for the message.
     *
     * @return string The sentence.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function describeViolations(array $violations, string $verb): string
    {
        $properties = array_map(static fn (array $v): string => $v['property'], $violations);

        return $this->describeRefusedProperties(properties: $properties, verb: $verb);
    }//end describeViolations()

    /**
     * Log a refused lens write with the schema and the properties it named.
     *
     * @param array<int,string> $named The lens properties the payload named.
     *
     * @return void
     *
     * @spec openspec/specs/linked-entity-types/spec.md
     */
    private function logRefusedLensWrite(array $named): void
    {
        $this->logger->info(
            message: '[ObjectService] lens write refused',
            context: [
                'file'       => __FILE__,
                'line'       => __LINE__,
                'schemaId'   => $this->currentSchema?->getId(),
                'properties' => $named,
            ]
        );
    }//end logRefusedLensWrite()

    /**
     * Whether an object's folder column holds a binding to a folder id.
     *
     * The `_folder` column is `varchar(255)` — every populated
     * value is a string. The earlier `is_string($folder) === true`
     * clause matched ANY non-empty string and so triggered an
     * auto-create on every update, overwriting valid folder
     * bindings with freshly-generated auto-folders under the
     * register's storage tree. The intent of the string branch
     * was to handle LEGACY non-numeric string paths that
     * pre-date the integer-id storage convention; restrict the
     * check to that case.
     *
     * @param mixed $folder The stored folder value.
     *
     * @return bool True for a numeric folder id.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function hasFolderBinding(mixed $folder): bool
    {
        return $folder !== null && (is_string($folder) === false || is_numeric($folder) === true);
    }//end hasFolderBinding()

    /**
     * Open the scope of one delete: drop a pending schema reference and apply the caller's register and schema.
     *
     * A DELETE SCOPES ITSELF; IT DOES NOT SCOPE THE NEXT CALLER. deleteObject() runs this inside
     * preservingScope(), the same contract as find() and saveObject(); see restoreScopeContext().
     *
     * @param Register|string|int|null $register The register object or its ID/UUID.
     * @param Schema|string|int|null   $schema   The schema object or its ID/UUID.
     *
     * @return void
     *
     * @spec openspec/specs/archival-annotation-vocabulary/spec.md
     */
    private function enterDeleteScope(Register | string | int | null $register, Schema | string | int | null $schema): void
    {
        $this->discardPendingSchemaRef();
        $this->applyDeleteScope(register: $register, schema: $schema);
    }//end enterDeleteScope()

    /**
     * Run one delete inside the scope deleteObject() opened: refuse, dispatch to an object
     * source, or resolve the permitted target and delete it.
     *
     * @param ObjectDeleteRequest $request   The delete and its policy flags.
     * @param bool                $permanent Whether to remove the row for good; a draft always is.
     *
     * @return bool Whether the deletion was successful.
     *
     * @throws \Exception If the delete is refused or fails.
     *
     * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Mirrors deleteObject()'s own permanent flag.
     */
    private function deleteWithinScope(ObjectDeleteRequest $request, bool $permanent): bool
    {
        // A schema served by an object source keeps no rows in a magic table,
        // so the MagicMapper lookups below can only miss, and a scoped miss
        // would be rethrown as "not found" before the delete handler's
        // provider dispatch runs.
        $sourcedSchema = $this->sourcedCurrentSchema();

        $this->rejectRefusedDelete(request: $request, sourcedSchema: $sourcedSchema);

        if ($sourcedSchema !== null) {
            return $this->deleteFromObjectSource(schema: $sourcedSchema, request: $request);
        }

        return $this->deleteStoredRow(request: $request, permanent: $permanent);
    }//end deleteWithinScope()

    /**
     * Delete the permitted stored row the request names, for good when it is a draft.
     *
     * @param ObjectDeleteRequest $request   The delete request.
     * @param bool                $permanent Whether the caller asked for a permanent delete.
     *
     * @return bool
     */
    private function deleteStoredRow(ObjectDeleteRequest $request, bool $permanent): bool
    {
        $objectToDelete = $this->resolvePermittedDeleteTarget(request: $request);

        // A draft is removed for good, with its files: a tombstone of
        // unsent input serves nobody, and on an archival schema the
        // purge would refuse it for ever (decisions 180 and 216).
        if ($objectToDelete !== null && $objectToDelete->isDraft() === true) {
            $permanent = true;
        }

        $this->refuseDeletingSomebodyElsesDraft(request: $request, object: $objectToDelete);

        // Only a scoped delete hands its row on: the handler pairs it with the
        // register in context, which an unscoped lookup may not have found it in.
        return $this->removal->deleteHandler->deleteObject(
            request: $this->deletionRequest(request: $request, permanent: $permanent, row: $this->handedRow(request: $request, row: $objectToDelete)),
            _rbac: $request->rbac,
            _multitenancy: $request->multitenancy
        );
    }//end deleteStoredRow()

    /**
     * The row a delete hands on to the handler: only a scoped delete does, because the handler pairs it with
     * the register in context, which an unscoped lookup may not have found it in.
     *
     * @param ObjectDeleteRequest $request The delete request.
     * @param ObjectEntity|null   $row     The resolved row.
     *
     * @return ObjectEntity|null
     */
    private function handedRow(ObjectDeleteRequest $request, ?ObjectEntity $row): ?ObjectEntity
    {
        if ($request->scoped === true) {
            return $row;
        }

        return null;
    }//end handedRow()

    /**
     * The current schema when an object source serves it; null otherwise.
     *
     * @return Schema|null
     */
    private function sourcedCurrentSchema(): ?Schema
    {
        if ($this->currentSchema !== null && $this->currentSchema->getObjectSource() !== null) {
            return $this->currentSchema;
        }

        return null;
    }//end sourcedCurrentSchema()

    /**
     * Resolve a delete call's register and schema onto the current context.
     *
     * Downstream context (permission checks, audit-trail recording) then sees the
     * API-supplied scope, not a stale leftover from a previous call on this service.
     *
     * @param Register|string|int|null $register The register object or its ID/UUID.
     * @param Schema|string|int|null   $schema   The schema object or its ID/UUID.
     *
     * @return void
     *
     * @spec openspec/specs/archival-annotation-vocabulary/spec.md
     *
     * @SuppressWarnings(PHPMD.StaticAccess) WritePhaseProbe is a process-wide diagnostics probe, a no-op unless armed.
     */
    private function applyDeleteScope(
        Register | string | int | null $register,
        Schema | string | int | null $schema
    ): void {
        if ($register !== null) {
            $this->setRegister(register: $register);
        }

        if ($schema !== null) {
            $this->setSchema(schema: $schema);
        }

        (new WritePhaseProbe())->stamp('del.scope');
    }//end applyDeleteScope()

    /**
     * Refuse a delete the object or its schema does not allow, before anything is looked up for it.
     *
     * In order: a transferred object (looked up with the caller's flags; an external row has
     * no retention block, so a sourced schema skips it), a view-backed type, an append-only
     * schema, and an archival schema unless the retention sweep calls or the object is a
     * stored draft (a draft is not yet a record, decisions 180 and 216).
     *
     * @param ObjectDeleteRequest $request       The delete call.
     * @param Schema|null         $sourcedSchema The current schema when an object source serves it.
     *
     * @return void
     *
     * @throws \OCP\AppFramework\Db\DoesNotExistException When the object is transferred.
     * @throws AppendOnlyException When the schema is append-only.
     *
     * @spec openspec/specs/archival-annotation-vocabulary/spec.md
     */
    private function rejectRefusedDelete(ObjectDeleteRequest $request, ?Schema $sourcedSchema): void
    {
        $this->rejectDeleteOfLeftObject(request: $request, sourced: $sourcedSchema !== null);

        $this->rejectIfViewBacked(operation: 'delete');

        if ($this->currentSchema !== null) {
            $this->rejectDeleteOnSchema(request: $request, schema: $this->currentSchema);
        }
    }//end rejectRefusedDelete()

    /**
     * Refuse deleting shared master data, and an object that was transferred away.
     *
     * @param ObjectDeleteRequest $request The delete call.
     * @param bool                $sourced Whether an object source serves the current schema.
     *
     * @return void
     *
     * @throws \OCP\AppFramework\Db\DoesNotExistException When the object is transferred.
     *
     * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The flag says where the rows live.
     *
     * @SuppressWarnings(PHPMD.StaticAccess) WritePhaseProbe is a process-wide diagnostics probe, a no-op unless armed.
     */
    private function rejectDeleteOfLeftObject(ObjectDeleteRequest $request, bool $sourced): void
    {
        if ($request->scoped === true || $sourced === true) {
            $this->rejectSharedDelete(request: $request);
        }

        if ($sourced === false) {
            $this->rejectTransferredDelete(request: $request);
        }

        (new WritePhaseProbe())->stamp('del.transferred');
    }//end rejectDeleteOfLeftObject()

    /**
     * Refuse deleting shared master data when the delete answers to the caller's organisation.
     *
     * @param ObjectDeleteRequest $request The delete call.
     *
     * @return void
     */
    private function rejectSharedDelete(ObjectDeleteRequest $request): void
    {
        if ($this->deleteAnswersToOrganisation(rbac: $request->rbac, multitenancy: $request->multitenancy) === true) {
            $this->rejectSharedMasterDataDelete(registerId: $this->currentRegister?->getId(), schemaId: $this->currentSchema?->getId());
        }
    }//end rejectSharedDelete()

    /**
     * Refuse a delete its schema does not allow: append-only, or archival unless the object is a deletable draft.
     *
     * @param ObjectDeleteRequest $request The delete call.
     * @param Schema              $schema  The current schema.
     *
     * @return void
     *
     * @throws AppendOnlyException When the schema is append-only.
     */
    private function rejectDeleteOnSchema(ObjectDeleteRequest $request, Schema $schema): void
    {
        if ($schema->isAppendOnly() === true) {
            throw $this->appendOnlyDeleteRefusal(schema: $schema);
        }

        $draft = $this->isDeletableDraft(request: $request);
        if ($draft === false) {
            $this->rejectIfArchivalImmutable(schema: $schema, retentionSweep: $request->retentionSweep);
        }
    }//end rejectDeleteOnSchema()

    /**
     * The refusal of a delete on an append-only schema.
     *
     * @param Schema $schema The append-only schema.
     *
     * @return AppendOnlyException
     *
     * @SuppressWarnings(PHPMD.StaticAccess) DeleteRowRules is a stateless helper over its arguments; there is nothing to inject.
     */
    private function appendOnlyDeleteRefusal(Schema $schema): AppendOnlyException
    {
        return DeleteRowRules::appendOnlyRefusal(schema: $schema);
    }//end appendOnlyDeleteRefusal()

    /**
     * The register a row says it lives in.
     *
     * @param ObjectEntity|null $row The row.
     *
     * @return int|null The register id, or null when the row names none.
     */
    private function rowRegisterId(?ObjectEntity $row): ?int
    {
        $registerId = $row?->getRegister();
        if (is_numeric($registerId) === false) {
            return null;
        }

        return (int) $registerId;
    }//end rowRegisterId()

    /**
     * Find the object to delete (soft-deleted rows included) and check the acting user may delete it.
     *
     * The lookup uses the caller's flags, which the delete handler honours too. When the caller
     * supplied register and schema the lookup is scoped to that one table and a miss is
     * authoritative (#1638). An unscoped miss checks the schema's delete right without an owner
     * and leaves the not-found answer to the delete handler.
     *
     * @param ObjectDeleteRequest $request The delete call.
     *
     * @return ObjectEntity|null The object, or null after an unscoped miss.
     *
     * @throws \OCP\AppFramework\Db\DoesNotExistException When a scoped lookup misses.
     * @throws \Exception When the acting user may not delete.
     *
     * @spec openspec/specs/archival-annotation-vocabulary/spec.md
     */
    private function resolvePermittedDeleteTarget(ObjectDeleteRequest $request): ?ObjectEntity
    {
        try {
            $objectToDelete = $this->findDeleteTarget(request: $request);
            $this->assertMayDeleteRow(request: $request, row: $objectToDelete);

            return $objectToDelete;
        } catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
            if ($request->scoped === true) {
                throw $e;
            }

            $this->assertMayDeleteFromSchema(request: $request);

            return null;
        }
    }//end resolvePermittedDeleteTarget()

    /**
     * Check the acting user may delete a found row.
     *
     * @param ObjectDeleteRequest $request The delete call.
     * @param ObjectEntity        $row     The row.
     *
     * @return void
     *
     * @throws \Exception When the acting user may not delete.
     *
     * WritePhaseProbe is a process-wide diagnostics probe, a no-op unless armed.
     */
    private function assertMayDeleteRow(ObjectDeleteRequest $request, ObjectEntity $row): void
    {
        // The read filter admits the Default Organisation's shipped configuration
        // from any organisation; deleting it stays with that organisation.
        if ((new OrganisationContext())->multitenancy(requested: $request->multitenancy) === true
            && $this->objectMapper->readsOnlyAsShippedConfiguration(row: $row) === true
        ) {
            throw new NotAuthorizedException(message: 'You may not delete this object.');
        }

        $this->checkDeletePermission(request: $request, row: $row);

        (new WritePhaseProbe())->stamp('del.permitted');
    }//end assertMayDeleteRow()

    /**
     * Find the row to delete and settle the scope from it.
     *
     * @param ObjectDeleteRequest $request The delete call.
     *
     * @return ObjectEntity The object.
     *
     * @throws \OCP\AppFramework\Db\DoesNotExistException When the lookup misses.
     */
    private function findDeleteTarget(ObjectDeleteRequest $request): ObjectEntity
    {
        $objectToDelete = $this->knownDeleteRow(request: $request) ?? $this->objectMapper->find(
            identifier: $request->uuid,
            register: $this->scopedDeleteRegister(request: $request),
            schema: $this->scopedDeleteSchema(request: $request),
            includeDeleted: true,
            _rbac: $request->rbac,
            _multitenancy: $request->multitenancy
        );

        $this->adoptDeleteRowScope(request: $request, row: $objectToDelete);

        return $objectToDelete;
    }//end findDeleteTarget()

    /**
     * The row the transfer and draft checks already found for this delete, when it still applies.
     *
     * A scoped delete looks in the register and schema in context, as the
     * transfer and draft checks did: reuse their row (openregister#21028).
     *
     * @param ObjectDeleteRequest $request The delete request.
     *
     * @return ObjectEntity|null The row, or null when a lookup is needed.
     *
     * @spec exclude Refactoring: split out of findDeleteTarget() for unit size, no behaviour change.
     */
    private function knownDeleteRow(ObjectDeleteRequest $request): ?ObjectEntity
    {
        if ($request->scoped === true && $request->rowScope === $this->deleteRowScope()) {
            return $request->row;
        }

        return null;
    }//end knownDeleteRow()

    /**
     * Settle the scope from the row found: its schema when none was provided, then its register.
     *
     * @param ObjectDeleteRequest $request The delete call.
     * @param ObjectEntity        $row     The row.
     *
     * @return void
     *
     * @SuppressWarnings(PHPMD.StaticAccess) WritePhaseProbe is a process-wide diagnostics probe, a no-op unless armed.
     */
    private function adoptDeleteRowScope(ObjectDeleteRequest $request, ObjectEntity $row): void
    {
        if ($this->currentSchema === null) {
            $this->setSchema(schema: $row->getSchema());
        }

        $this->scopeUnscopedDeleteToRow(request: $request, row: $row);

        (new WritePhaseProbe())->stamp('del.found');
    }//end adoptDeleteRowScope()

    /**
     * The register a delete lookup is scoped to.
     *
     * @param ObjectDeleteRequest $request The delete call.
     *
     * @return Register|null The register, null for an unscoped call.
     */
    private function scopedDeleteRegister(ObjectDeleteRequest $request): ?Register
    {
        if ($request->scoped === true) {
            return $this->currentRegister;
        }

        return null;
    }//end scopedDeleteRegister()

    /**
     * The schema a delete lookup is scoped to.
     *
     * @param ObjectDeleteRequest $request The delete call.
     *
     * @return Schema|null The schema, null for an unscoped call.
     */
    private function scopedDeleteSchema(ObjectDeleteRequest $request): ?Schema
    {
        if ($request->scoped === true) {
            return $this->currentSchema;
        }

        return null;
    }//end scopedDeleteSchema()

    /**
     * Answer "not found" when the object is somebody else's draft, whatever the lookup let through.
     *
     * Like the save path (refuseSomebodyElsesDraft) it is not announced. The deleter is the
     * explicit acting user, or else the session user.
     *
     * @param ObjectDeleteRequest $request The delete call.
     * @param ObjectEntity|null   $object  The object to delete, or null after an unscoped miss.
     *
     * @return void
     *
     * @throws OcpDoesNotExistException When the draft is kept from the deleter.
     *
     * @spec openspec/specs/archival-annotation-vocabulary/spec.md
     */
    private function refuseDeletingSomebodyElsesDraft(ObjectDeleteRequest $request, ?ObjectEntity $object): void
    {
        $deleter = ($request->currentUser ?? $this->caller->userSession->getUser());
        if ($request->rbac === true && $object !== null && $this->draftKeptFrom(object: $object, user: $deleter) === true) {
            throw new OcpDoesNotExistException('Object not found');
        }
    }//end refuseDeletingSomebodyElsesDraft()

    /**
     * Check whether a schema declares an `x-openregister-archival` annotation.
     *
     * Used by the deleteObject() immutability gate to short-circuit
     * user-driven deletes before any DB work. Delegates to
     * {@see Schema::hasArchivalAnnotation()}, which is the single definition of
     * the rule: DeletedController's purge gate asks the same question of the
     * same method, so the two delete routes cannot drift apart.
     *
     * @param Schema $schema Schema to inspect.
     *
     * @return bool True when the schema carries a valid archival annotation.
     *
     * @spec openspec/specs/archival-annotation-vocabulary/spec.md
     */
    private function schemaHasArchivalAnnotation(Schema $schema): bool
    {
        return $schema->hasArchivalAnnotation();
    }//end schemaHasArchivalAnnotation()

    /**
     * Whether the delete targets a stored draft on a schema whose archival gate would refuse it.
     *
     * Only asked when the gate would otherwise refuse (an archival schema, not
     * the retention sweep), so a delete on any other schema costs no lookup.
     * Looked up with the caller's flags and in the register and schema in
     * context, like the transferred-object guard: an object the caller cannot
     * reach is not their draft, and the gate refuses as before.
     *
     * @param ObjectDeleteRequest $request The delete call: the object, whether it is the archival
     *                                     retention sweep (which the gate lets through anyway), and the
     *                                     RBAC and tenant flags of the lookup.
     *
     * @return bool True when the object is stored in status `draft`.
     *
     * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-be-deletable-on-every-schema-and-its-delete-must-be-permanent
     */
    private function isDeletableDraft(ObjectDeleteRequest $request): bool
    {
        if ($request->retentionSweep === true || $this->currentSchema === null
            || $this->schemaHasArchivalAnnotation(schema: $this->currentSchema) === false
        ) {
            return false;
        }

        try {
            return ($this->deleteRowInContext(request: $request)?->isDraft() ?? false);
        } catch (\Throwable) {
            return false;
        }
    }//end isDeletableDraft()

    /**
     * Refuse the delete of an object transferred to the e-Depot.
     *
     * @param ObjectDeleteRequest $request The delete call.
     *
     * @return void
     *
     * @throws OcpDoesNotExistException When the object was transferred.
     *
     * @spec exclude Performance: the transfer check of a delete reads the row the delete found (openregister#21028), no behaviour change.
     */
    private function rejectTransferredDelete(ObjectDeleteRequest $request): void
    {
        $row = $this->deleteRowInContext(request: $request);
        if ($row !== null && $this->isTransferred(object: $row) === true) {
            throw new OcpDoesNotExistException('OBJECT_TRANSFERRED: '.self::TRANSFERRED_MESSAGE);
        }
    }//end rejectTransferredDelete()

    /**
     * The row a delete names in the register and schema in context, found once per delete.
     *
     * Deleted rows count; the caller's RBAC and multitenancy flags apply. A miss
     * is remembered as null.
     *
     * @param ObjectDeleteRequest $request The delete call.
     *
     * @return ObjectEntity|null The row, or null when the identifier names none.
     *
     * @spec exclude Performance: one lookup of the deleted object per delete (openregister#21028), no behaviour change.
     */
    private function deleteRowInContext(ObjectDeleteRequest $request): ?ObjectEntity
    {
        $scope = $this->deleteRowScope();
        if ($request->rowScope === $scope) {
            return $request->row;
        }

        $row = $this->findInContext(uuid: $request->uuid, rbac: $request->rbac, multitenancy: $request->multitenancy);

        $request->row      = $row;
        $request->rowScope = $scope;

        return $row;
    }//end deleteRowInContext()

    /**
     * The row an identifier names in the register and schema in context, deleted rows included.
     *
     * @param string $uuid         The object identifier.
     * @param bool   $rbac         Whether RBAC applies to the lookup.
     * @param bool   $multitenancy Whether multitenancy applies to the lookup.
     *
     * @return ObjectEntity|null The row, or null when the identifier names none.
     *
     * @spec exclude Refactoring: shared by deleteRowInContext() and appendOnlyTargetExists() for unit size, no behaviour change.
     */
    private function findInContext(string $uuid, bool $rbac, bool $multitenancy): ?ObjectEntity
    {
        try {
            return $this->objectMapper->find(
                identifier: $uuid,
                register: $this->currentRegister,
                schema: $this->currentSchema,
                includeDeleted: true,
                _rbac: $rbac,
                _multitenancy: $multitenancy
            );
        } catch (OcpDoesNotExistException) {
            return null;
        }
    }//end findInContext()

    /**
     * Reject an operation if the object has been transferred to e-Depot.
     *
     * Objects with archiefstatus 'overgebracht' are read-only. The authoritative
     * copy resides in the e-Depot and this system copy MUST NOT be modified.
     *
     * @param string      $uuid   The object UUID to check.
     * @param AccessFlags $access Whether RBAC and the tenant scope apply to the lookup.
     * @param ObjectEntity|null $stored The row the permission check of this save found, if any.
     *
     * @return void
     *
     * @throws \OCP\AppFramework\Db\DoesNotExistException When the object has been
     *         transferred to e-Depot and is therefore read-only.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function rejectIfTransferred(string $uuid, AccessFlags $access, ?ObjectEntity $stored=null): void
    {
        // The row the permission check found is this row: the identifier is unique
        // within the register and schema, deleted or not (openregister#21028).
        $known = ($this->storedRowFor(uuid: $uuid, stored: $stored) ?? $this->transferCandidate(uuid: $uuid, access: $access));
        if ($known !== null && $this->isTransferred(object: $known) === true) {
            throw new OcpDoesNotExistException('OBJECT_TRANSFERRED: '.self::TRANSFERRED_MESSAGE);
        }
    }//end rejectIfTransferred()

    /**
     * The object a transfer check reads when this save found no row of its own.
     *
     * Scoped to the register and schema currently in context: the only object whose
     * transfer status can block this write is the one being written. Unscoped, this
     * UNION-ed every magic table on the instance.
     *
     * @param string      $uuid   The identifier the check is about.
     * @param AccessFlags $access The RBAC and multitenancy switches of the lookup.
     *
     * @return ObjectEntity|null The object, deleted or not, or null for a new object.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function transferCandidate(string $uuid, AccessFlags $access): ?ObjectEntity
    {
        try {
            return $this->objectMapper->find(
                identifier: $uuid,
                register: $this->currentRegister,
                schema: $this->currentSchema,
                includeDeleted: true,
                _rbac: $access->rbac,
                _multitenancy: $access->multitenancy
            );
        } catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
            return null;
        }
    }//end transferCandidate()

    /**
     * Whether an object has been transferred to the e-Depot.
     *
     * Both vocabularies count: stored data is not migrated, so an install that
     * transferred a record before GAP A4 holds `overgebracht`.
     *
     * @param ObjectEntity $object The object.
     *
     * @return bool
     *
     * @SuppressWarnings(PHPMD.StaticAccess) DeleteRowRules is a stateless helper over its arguments; there is nothing to inject.
     */
    private function isTransferred(ObjectEntity $object): bool
    {
        return DeleteRowRules::isTransferred(object: $object);
    }//end isTransferred()

    /**
     * Whether a write with this uuid on an append-only schema would touch a stored object.
     *
     * Asked with RBAC and multitenancy OFF and soft-deleted rows included: the
     * save handler resolves the uuid the same unfiltered way, so an object the
     * caller cannot see (another tenant's) would otherwise be the one it
     * updates. The refusal the caller gets is the same whether the stored row
     * is visible to them or not, so it says no more than the `_uuid` unique
     * constraint would. Scoped to the register and schema being written to,
     * like the permission lookup.
     *
     * @param string $uuid The uuid the write carries.
     * @param ObjectEntity|null $stored The row the permission check of this save found, if any.
     *
     * @return bool True when an object with this identifier is stored.
     *
     * @spec exclude bug fix: append-only refused every insert carrying a caller-chosen uuid
     */
    private function appendOnlyTargetExists(string $uuid, ?ObjectEntity $stored=null): bool
    {
        if ($this->storedRowFor(uuid: $uuid, stored: $stored) !== null) {
            return true;
        }

        return $this->findInContext(uuid: $uuid, rbac: false, multitenancy: false) !== null;
    }//end appendOnlyTargetExists()

    /**
     * The stored row this save already found, when it is the row the identifier names.
     *
     * @param string            $uuid   The identifier the check is about.
     * @param ObjectEntity|null $stored The row the permission check of this save found, if any.
     *
     * @return ObjectEntity|null The row, or null when the check must look the identifier up itself.
     *
     * @spec exclude Performance: one lookup of the written object per save (openregister#21028), no behaviour change.
     */
    private function storedRowFor(string $uuid, ?ObjectEntity $stored): ?ObjectEntity
    {
        if ($stored === null || $this->isReusableRow(uuid: $uuid, stored: $stored) === false) {
            return null;
        }

        return $stored;
    }//end storedRowFor()

    /**
     * Whether a stored row is the one the identifier names, in the register and schema the later
     * lookups of this save scope to.
     *
     * @param string       $uuid   The identifier the check is about.
     * @param ObjectEntity $stored The row the permission check of this save found.
     *
     * @return bool True when the row has that identifier and lies in the register and schema in context.
     *
     * @spec exclude Performance: one lookup of the written object per save (openregister#21028), no behaviour change.
     */
    private function isReusableRow(string $uuid, ObjectEntity $stored): bool
    {
        return $stored->getUuid() === $uuid
            && $this->sameIdAs(current: $this->currentRegister, id: $stored->getRegister()) === true
            && $this->sameIdAs(current: $this->currentSchema, id: $stored->getSchema()) === true;
    }//end isReusableRow()

    /**
     * Whether a stored id is the id of the register or schema in context; no context matches any id.
     *
     * @param Register|Schema|null $current The register or schema the later lookups scope to.
     * @param mixed                $id      The id the stored row carries.
     *
     * @return bool True when there is no context or the ids are the same.
     *
     * @spec exclude Performance: one lookup of the written object per save (openregister#21028), no behaviour change.
     */
    private function sameIdAs(Register|Schema|null $current, mixed $id): bool
    {
        return $current === null || (string) $id === (string) $current->getId();
    }//end sameIdAs()

    /**
     * Build a search query from request parameters for faceting-enabled methods
     *
     * This method builds a query structure compatible with the searchObjectsPaginated method
     * which supports faceting, facetable field discovery, and all other search features.
     *
     * @param array           $requestParams Request parameters from the controller
     * @param int|string|null $register      Optional register identifier (should be resolved numeric ID)
     * @param int|string|null $schema        Optional schema identifier (should be resolved numeric ID)
     * @param array|null      $ids           Optional array of specific IDs to filter
     *
     * @psalm-param   array<string, mixed> $requestParams
     * @phpstan-param array<string, mixed> $requestParams
     *
     * @return array<string, mixed> Query array containing:
     *                               - @self: Metadata filters (register, schema, etc.)
     *                               - Direct keys: Object field filters
     *                               - _limit: Maximum number of items per page
     *                               - _offset: Number of items to skip
     *                               - _page: Current page number
     *                               - _order: Sort parameters
     *                               - _search: Search term
     *                               - _extend: Properties to extend
     *                               - _fields: Fields to include
     *                               - _filter/_unset: Fields to exclude
     *                               - _facets: Facet configuration
     *                               - _facetable: Include facetable field discovery
     *                               - _ids: Specific IDs to filter
     *
     * @psalm-return   array<string, mixed>
     * @phpstan-return array<string, mixed>
     *
     * A reference that names no register or schema is REFUSED here rather than
     * answered with an empty page, which is what the int-cast used to do
     * (openregister#3990). The published contract in lib/Contract/ is mirrored
     * in hydra-gates and is left untouched on purpose: changing it means
     * changing both copies in one change (ADR-084).
     *
     * @throws \OCA\OpenRegister\Exception\RegisterNotFoundException When the register reference names no register.
     * @throws \OCA\OpenRegister\Exception\SchemaNotFoundException When the schema reference names no schema.
     *
     * @spec exclude One-line delegation to SearchQueryHandler::buildSearchQuery(); query-building owned by zoeken-filteren.
     */
    #[\Override]
    public function buildSearchQuery(
        array $requestParams,
        int | string | array | null $register=null,
        int | string | array | null $schema=null,
        ?array $ids=null
    ): array {
        return $this->search->searchQueryHandler->buildSearchQuery(
            requestParams: $requestParams,
            register: $register,
            schema: $schema,
            ids: $ids
        );
    }//end buildSearchQuery()

    /**
     * Find the register of a slug search.
     *
     * @param string      $slug   The register slug.
     * @param AccessFlags $access Whether RBAC and multitenancy apply.
     *
     * @return Register The register.
     *
     * @throws OcpDoesNotExistException When the slug is missing.
     *
     * @spec openspec/specs/zoeken-filteren/spec.md
     */
    private function registerForSlugSearch(string $slug, AccessFlags $access): Register
    {
        // The caller's own register first: slugs are unique per organisation,
        // and find() takes the oldest row, so an unscoped lookup alone could
        // resolve an older foreign register with the same slug.
        $register = $this->findRegisterBySlug(slug: $slug, access: $access);
        if ($register !== null || $access->multitenancy === false) {
            return $register ?? throw new OcpDoesNotExistException(
                'searchObjectsBySlug: register slug not found: '.$slug
            );
        }

        // Then across organisations. The register is configuration, not
        // tenant data: an app's register is stamped with the organisation
        // that was active when it was imported (the Default Organisation on
        // a fresh install), so a scoped lookup alone refused every slug search
        // by a user of any other organisation, while the same search by
        // numeric ID went through. The objects stay scoped: the caller's
        // multitenancy flag still reaches searchObjects().
        return $this->findRegisterBySlug(
            slug: $slug,
            access: new AccessFlags(rbac: $access->rbac, multitenancy: false)
        ) ?? throw new OcpDoesNotExistException('searchObjectsBySlug: register slug not found: '.$slug);
    }//end registerForSlugSearch()

    /**
     * Find a register by slug under the given access flags, or null.
     *
     * @param string      $slug   The register slug.
     * @param AccessFlags $access Whether RBAC and multitenancy apply.
     *
     * @return Register|null The register, or null when none matches.
     *
     * @spec openspec/specs/zoeken-filteren/spec.md
     */
    private function findRegisterBySlug(string $slug, AccessFlags $access): ?Register
    {
        try {
            return $this->registerMapper->find(
                id: $slug,
                _rbac: $access->rbac,
                _multitenancy: $access->multitenancy
            );
        } catch (OcpDoesNotExistException $e) {
            return null;
        }
    }//end findRegisterBySlug()

    /**
     * The schema a slug, numeric id or UUID names among a register's schemas.
     *
     * A slug is tried first. A numeric id or a UUID of a schema the register carries is just as
     * unambiguous inside the register as a slug. Apps keep schema ids in
     * their config and pass them with a register slug (dossiq#1361); the
     * lookup stays register-scoped, so an id the register does not carry is
     * still refused.
     *
     * @param string            $identifier The schema identifier the caller gave.
     * @param array<int|string> $schemaIds  The ids of the register's schemas.
     *
     * @return Schema|null The schema, or null when the identifier names none of them.
     *
     * @spec exclude Refactoring: split out of schemaWithinRegister() for unit size, no behaviour change.
     */
    private function schemaAmongIds(string $identifier, array $schemaIds): ?Schema
    {
        $schema = $this->schemaMapper->findBySlugInIds(slug: $identifier, schemaIds: $schemaIds);
        if ($schema !== null || $this->isSchemaIdOrUuid(identifier: $identifier) === false) {
            return $schema;
        }

        return $this->schemaMapper->findInIds(id: $identifier, schemaIds: $schemaIds);
    }//end schemaAmongIds()

    /**
     * Add the current register and schema to a query that does not name its own.
     *
     * Array keys are checked with array_key_exists, so an explicit null disables the
     * default. A cross-schema search never gets the current register, because each
     * schema resolves to its own owning register downstream.
     *
     * @param array<string, mixed> $query The search query.
     *
     * @return array<string, mixed> The query with `_register` and `_schema` defaults.
     *
     * @spec openspec/specs/zoeken-filteren/spec.md
     */
    private function scopeQueryToContext(array $query): array
    {
        if ($this->mayScopeToRegister(query: $query) === true) {
            $query['_register'] = $this->currentRegister->getId();
        }

        if ($this->mayScopeToSchema(query: $query) === true) {
            $query['_schema'] = $this->currentSchema->getId();
        }

        return $query;
    }//end scopeQueryToContext()

    /**
     * Whether a search takes the context's register: one is set and the query names none.
     *
     * @param array $query The search query.
     *
     * @return bool True when the register applies.
     *
     * @spec openspec/specs/zoeken-filteren/spec.md
     */
    private function mayScopeToRegister(array $query): bool
    {
        return $this->currentRegister !== null
            && array_key_exists('_register', $query) === false
            && $this->isMultiSchemaSearch(query: $query) === false;
    }//end mayScopeToRegister()

    /**
     * Whether a search takes the context's schema: one is set and the query names none.
     *
     * @param array $query The search query.
     *
     * @return bool True when the schema applies.
     *
     * @spec openspec/specs/zoeken-filteren/spec.md
     */
    private function mayScopeToSchema(array $query): bool
    {
        return $this->currentSchema !== null
            && array_key_exists('_schema', $query) === false
            && array_key_exists('_schemas', $query) === false;
    }//end mayScopeToSchema()

    /**
     * Whether a query searches many schemas: a non-empty `@self.schema` array, `_schemas` or `@self.schemas`.
     *
     * @param array<string, mixed> $query The search query.
     *
     * @return bool True for a cross-schema search.
     *
     * @spec openspec/specs/zoeken-filteren/spec.md
     */
    private function isMultiSchemaSearch(array $query): bool
    {
        $selfSchema = ($query['@self']['schema'] ?? null);

        return (is_array($selfSchema) === true && count($selfSchema) > 0)
            || array_key_exists('_schemas', $query) === true
            || (isset($query['@self']['schemas']) === true);
    }//end isMultiSchemaSearch()

    /**
     * The multitenancy flag a paginated search runs with.
     *
     * A current schema whose read rule lists `public` is visible to every
     * organisation for an anonymous caller and an admin, so multitenancy is
     * switched off for them. A signed-in caller keeps it and reads other
     * organisations only through rules marked `crossOrganisation: true`.
     *
     * @param bool $multitenancy The caller's multitenancy flag.
     *
     * @return bool The effective flag.
     *
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    private function searchMultitenancy(bool $multitenancy): bool
    {
        if ($multitenancy === false || $this->currentSchema === null) {
            return $multitenancy;
        }

        $schemaAuth = $this->currentSchema->getAuthorization();
        $readGroups = $schemaAuth['read'] ?? [];

        if (in_array('public', $readGroups, true) === false) {
            return true;
        }

        return $this->objectMapper->publicReadLiftsOrganisationFilter(schema: $this->currentSchema) === false;
    }//end searchMultitenancy()

    /**
     * Add the `_extend` objects and the `_names` map to a paginated search result.
     *
     * @param array<string, mixed> $result The search result.
     * @param array<string, mixed> $query  The query the search ran with.
     *
     * @return array<string, mixed> The result with its extensions.
     *
     * @spec openspec/specs/zoeken-filteren/spec.md
     */
    private function extendSearchResult(array $result, array $query): array
    {
        // Normalize _extend to array (handles comma-separated string from URL).
        $extend = $query['_extend'] ?? [];
        if (is_string($extend) === true) {
            $extend = array_filter(array_map('trim', explode(',', $extend)));
        }

        if (empty($extend) === false) {
            $result['@self']['objects'] = $this->getExtendedObjects();
        }

        if (is_array($extend) === true && in_array('_names', $extend, true) === true) {
            $result = $this->attachResultNames(result: $result);
        }

        return $result;
    }//end extendSearchResult()

    /**
     * Log a failed `_names` lookup and record it on the result: an empty map in
     * `@self.names` and the message in `@self.names_error`.
     *
     * @param array<string, mixed> $result The search result.
     * @param \Throwable           $error  The failure.
     *
     * @return array<string, mixed> The result with the empty map and the error.
     *
     * @spec openspec/specs/zoeken-filteren/spec.md
     */
    private function withNamesError(array $result, \Throwable $error): array
    {
        $errFile = $error->getFile();
        $errLine = $error->getLine();
        $this->logger->error(
            message: '[ObjectService] _names extension failed: '.$error->getMessage()." at {$errFile}:{$errLine}",
            context: ['file' => __FILE__, 'line' => __LINE__]
        );
        $result['@self']['names']       = [];
        $result['@self']['names_error'] = $error->getMessage();

        return $result;
    }//end withNamesError()

    /**
     * Build a paginated result from the current schema's object-source provider,
     * or null when the current schema is not served from an external source.
     *
     * Mirrors the `{ results, total, '@self' }` shape that the index/database
     * search backends return, so the controller renders virtual objects exactly
     * like native ones. When the schema declares a source whose provider is
     * missing/disabled, returns an empty paginated result (never the DB).
     *
     * @param array $query The search query (filters/limit/offset).
     * @param bool  $_rbac Whether to enforce RBAC checks.
     *
     * @return array|null The paginated result, or null when not source-backed.
     *
     * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the acting user lacks read access to the schema.
     *
     * @spec openspec/specs/dbal-virtual-registers/spec.md
     */
    private function paginateObjectSource(array $query, bool $_rbac=true): ?array
    {
        $schema = $this->currentSchema;
        if ($schema === null) {
            return null;
        }

        if ($schema->getObjectSource() === null) {
            return null;
        }

        $page = $this->readPermittedObjectSourcePage(query: $query, _rbac: $_rbac);

        return $page;
    }//end paginateObjectSource()

    /**
     * Original database search logic - extracted to avoid code duplication.
     *
     * @param array<string, mixed> $query     The search query array
     * @param bool                 $_rbac      Whether to apply RBAC checks (default: true)
     * @param bool                 $_multitenancy     Whether to apply multitenancy filtering (default: true)
     * @param bool                 $deleted   Whether to include deleted objects (default: false)
     * @param array|null           $ids       Optional array of object IDs to filter by
     * @param string|null          $uses      Optional uses parameter for filtering
     *
     * @return array<string, mixed> Search results with pagination
     */

    // From this point on only deprecated functions for backwards compatibility with OpenConnector.
    // To remove after OpenConnector refactor.

    /**
     * Returns the current schema
     *
     * @deprecated
     *
     * @return int The current schema
     *
     * @spec exclude Deprecated context getter returning the current schema id; no business rule.
     */
    #[\Override]
    public function getSchema(): int
    {
        if ($this->currentSchema === null) {
            throw new RuntimeException('Schema not set in ObjectService.');
        }

        return $this->currentSchema->getId();
    }//end getSchema()

    /**
     * Returns the current register
     *
     * @deprecated
     *
     * @return int
     *
     * @spec exclude Deprecated context getter returning the current register id; no business rule.
     */
    #[\Override]
    public function getRegister(): int
    {
        if ($this->currentRegister === null) {
            throw new RuntimeException('Register not set in ObjectService.');
        }

        return $this->currentRegister->getId();
    }//end getRegister()

    /**
     * Returns all registers with their schemas expanded.
     *
     * @return array List of registers, each with a 'schemas' array of schema objects.
     *
     * @spec exclude Read-only lister returning registers with their schemas inlined; no business rule.
     */
    #[\Override]
    public function getRegisters(): array
    {
        $result = [];

        foreach ($this->registerMapper->findAll(_multitenancy: false) as $register) {
            $registerArr            = $register->jsonSerialize();
            $registerArr['schemas'] = $this->serializedSchemasOf(register: $register);
            $result[] = $registerArr;
        }

        return $result;
    }//end getRegisters()

    /**
     * Serialize the schemas of a register, skipping ids that no longer resolve.
     *
     * @param Register $register The register.
     *
     * @return array<int, array<string, mixed>> The serialized schemas.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function serializedSchemasOf(Register $register): array
    {
        $schemas = [];

        foreach ($register->getSchemas() as $schemaId) {
            $serialized = $this->serializedSchemaOrNull(schemaId: $schemaId);
            if ($serialized !== null) {
                $schemas[] = $serialized;
            }
        }

        return $schemas;
    }//end serializedSchemasOf()

    /**
     * One register schema serialised, or null (logged) when it cannot be loaded.
     *
     * @param int|string $schemaId The schema id the register lists.
     *
     * @return array<string, mixed>|null The serialised schema, or null to skip it.
     *
     * @spec exclude Refactoring: split out of serializedSchemasOf() for unit size, no behaviour change.
     */
    private function serializedSchemaOrNull(int|string $schemaId): ?array
    {
        try {
            return $this->schemaMapper->find(id: (int) $schemaId, _multitenancy: false)->jsonSerialize();
        } catch (\Exception $e) {
            // Skip schemas that cannot be found.
            $this->logger->debug(
                message: '[ObjectService] Skipping a register schema that cannot be loaded',
                context: ['schemaId' => $schemaId, 'exception' => $e->getMessage()]
            );
            return null;
        }
    }//end serializedSchemaOrNull()

    /**
     * Renders the rendered object.
     *
     * A top-level render: depth 0, nothing preloaded.
     *
     * @param ObjectEntity         $entity        The entity to be rendered
     * @param RenderSelection|null $selection     The extend, filter, fields and unset lists; null renders the plain object
     * @param bool                 $_rbac         Whether to apply RBAC checks (default: true)
     * @param bool                 $_multitenancy Whether to apply multitenancy filtering (default: true)
     * @param ObjectAccess|null    $access        Which access checks apply; when given it is used instead of the two flags
     *
     * @return array Rendered entity data
     *
     * @spec exclude Facade delegating object rendering to the render handler;
     *   render contract owned by files-render-extension / schema-driven-read-coercion.
     *
     * @SuppressWarnings(PHPMD.StaticAccess) RenderRequest is a stateless helper over its arguments; there is nothing to inject.
     */
    #[\Override]
    public function renderEntity(
        ObjectEntity $entity,
        ?RenderSelection $selection=null,
        bool $_rbac=true,
        bool $_multitenancy=true,
        ?ObjectAccess $access=null
    ): array {
        $access    ??= ObjectAccess::fromFlags(rbac: $_rbac, multitenancy: $_multitenancy);
        $selection ??= new RenderSelection(extend: [], filter: [], fields: [], unset: []);
        return $this->read->renderHandler->render(
            entity: $entity,
            request: RenderRequest::page(selection: $selection),
            _rbac: $access->checksRbac(),
            _multitenancy: $access->scopesTenancy()
        )->jsonSerialize();
    }//end renderEntity()

    /**
     * Get the objects cache containing all extended/related objects indexed by UUID.
     *
     * This method returns all objects that were loaded during rendering (via _extend).
     * Objects are indexed by their UUID for easy lookup by the frontend.
     * Should be called after renderEntity() to get the extended objects.
     *
     * @return array<string, array> Objects indexed by UUID
     */
    #[\Override]
    public function getExtendedObjects(): array
    {
        return $this->read->renderHandler->getObjectsCache();
    }//end getExtendedObjects()

    /**
     * Transform objects from serialized format to database format
     *
     * Moves everything except '@self' into the 'object' property and moves
     * '@self' contents to the root level.
     *
     * @param array $objects Array of objects in serialized format
     *
     * @psalm-param   array<int, array<string, mixed>> $objects
     * @phpstan-param array<int, array<string, mixed>> $objects
     *
     * @return array Array of transformed objects in database format
     *
     * @psalm-return   array<int, array<string, mixed>>
     * @phpstan-return array<int, array<string, mixed>>
     */

    /**
     * Perform bulk delete operations on objects by UUID
     *
     * EVERY DELETE HERE IS A SOFT DELETE. This docblock used to claim the loop
     * escalated to a hard delete for a row already carrying a deleted timestamp;
     * it does not, and never did — it calls `DeleteObject::deleteObject()` without
     * `permanent: true`, which is the only thing that destroys a row. The claim
     * was unfalsifiable while the loop ran zero iterations. Deleting a trashed row
     * again re-tombstones it and reports success. Destroying a row for good is
     * `DELETE /api/deleted/{uuid}` or `occ openregister:objects:purge`, both of
     * which refuse an archival record (openregister#3428).
     *
     * EVERY REQUESTED UUID LANDS IN EXACTLY ONE OUTCOME BUCKET: the union of
     * 'deleted_uuids' and 'skipped_uuids' is the submitted set. It used not to be
     * — a UUID the permission filter removed, and a UUID whose handler answered
     * false rather than throwing, left the loop in neither — so a caller could be
     * told `requested 1, deleted 0, skipped 0` about a row that is still there.
     *
     * @param array $uuids         Array of object UUIDs to delete
     * @param bool  $_rbac         Whether to apply RBAC filtering
     * @param bool  $_multitenancy Whether to apply multi-organization filtering
     *
     * @return array Associative array with 'deleted_uuids', 'skipped_uuids',
     *               'skipped_reasons' and 'cascade_count' keys.
     *               'deleted_uuids' contains UUIDs of successfully deleted objects.
     *               'skipped_uuids' contains UUIDs skipped by a gate, a RESTRICT
     *               constraint or an error; it is the complement of 'deleted_uuids'.
     *               'skipped_reasons' maps each skipped UUID to a structured
     *               {error, message} pair, so an archival refusal is legible as
     *               something other than a RESTRICT block.
     *               'cascade_count' contains total count of objects affected by cascade operations.
     *
     * @phpstan-param  array<int, string> $uuids
     * @psalm-param    array<int, string> $uuids
     * @phpstan-return array{
     *     deleted_uuids: array<int, string>,
     *     skipped_uuids: array<int, string>,
     *     skipped_reasons: array<string, array<string, mixed>>,
     *     cascade_count: int
     * }
     * @psalm-return array{
     *     deleted_uuids: array<int, string>,
     *     skipped_uuids: array<int, string>,
     *     skipped_reasons: array<string, array<string, mixed>>,
     *     cascade_count: int
     * }
     *
     * @spec exclude Bulk-delete loop over deleteHandler->deleteObject(); per-object RESTRICT/CASCADE behavior owned by referential-integrity.
     */
    #[\Override]
    public function deleteObjects(array $uuids=[], bool $_rbac=true, bool $_multitenancy=true): array
    {
        return $this->deleteUuids(uuids: $uuids, flags: new AccessFlags(rbac: $_rbac, multitenancy: $_multitenancy));
    }//end deleteObjects()

    /**
     * Delete each permitted object of a bulk delete on its own, and report what was deleted and skipped.
     *
     * @param array       $uuids The UUIDs of the objects to delete.
     * @param AccessFlags $flags The caller's RBAC and multitenancy flags.
     *
     * @phpstan-param array<int, string> $uuids
     * @psalm-param   array<int, string> $uuids
     *
     * @return array The bulk delete report (see deleteObjects()).
     *
     * @spec exclude Private step of deleteObjects(); per-object RESTRICT/CASCADE behavior owned by referential-integrity.
     */
    private function deleteUuids(array $uuids, AccessFlags $flags): array
    {
        $this->discardPendingSchemaRef();
        if (empty($uuids) === true) {
            return $this->bulkDeleteReport(run: ['deleted' => [], 'skipped' => [], 'skippedReasons' => [], 'cascadeCount' => 0]);
        }

        $filteredUuids = $this->uuidsPermittedForDelete(uuids: $uuids, flags: $flags);
        $run           = $this->openBulkDelete(uuids: $filteredUuids, flags: $flags);
        $this->skipRefusedUuids(refused: array_diff($uuids, $filteredUuids), run: $run);

        // Each object goes through the delete handler on its own, so referential
        // integrity rules (CASCADE, SET_NULL, SET_DEFAULT, RESTRICT) are enforced
        // per object, and a refused object does not abort the rest.
        foreach ($filteredUuids as $uuid) {
            $this->deleteBulkRow(uuid: $uuid, run: $run);
        }

        $this->bulkCacheInvalidator()->afterBulkDelete(run: $run);

        return $this->bulkDeleteReport(run: $run);
    }//end deleteUuids()

    /**
     * Keeps the uuids this caller may delete, when RBAC or multi-organization filtering is on.
     *
     * @param array       $uuids The requested uuids.
     * @param AccessFlags $flags The caller's RBAC and multitenancy switches.
     *
     * @phpstan-param array<int, mixed> $uuids
     * @psalm-param   array<int, mixed> $uuids
     *
     * @return array The uuids that stay in the delete.
     *
     * @spec exclude Private step of deleteObjects(); the delete rules live in the units it calls.
     */
    private function uuidsPermittedForDelete(array $uuids, AccessFlags $flags): array
    {
        if ($flags->rbac === false && (new OrganisationContext())->multitenancy(requested: $flags->multitenancy) === false) {
            return $uuids;
        }

        return $this->permissionHandler->filterUuidsForPermissions(
            uuids: $uuids,
            _rbac: $flags->rbac,
            _multitenancy: $flags->multitenancy
        );
    }//end uuidsPermittedForDelete()

    /**
     * The state of one bulk delete.
     *
     * PERF: the scope AND the entity of every UUID resolve with ONE batched cross-table
     * lookup instead of a full magic-table scan per UUID. The register and schema caches
     * materialise each distinct pair at most once.
     *
     * @param array       $uuids The uuids the filter kept.
     * @param AccessFlags $flags The caller's RBAC and multitenancy switches.
     *
     * @phpstan-param array<int, mixed> $uuids
     * @psalm-param   array<int, mixed> $uuids
     *
     * @return array The run the delete steps share.
     *
     * @spec exclude Private step of deleteObjects(); the delete rules live in the units it calls.
     */
    private function openBulkDelete(array $uuids, AccessFlags $flags): array
    {
        return [
            '_rbac'          => $flags->rbac,
            '_multitenancy'  => $flags->multitenancy,
            'preResolved'    => $this->batchResolveDeleteScopes(uuids: $uuids),
            'registerCache'  => [],
            'schemaCache'    => [],
            'deleted'        => [],
            'skipped'        => [],
            'skippedReasons' => [],
            'cascadeCount'   => 0,
            'pairs'          => [],
        ];
    }//end openBulkDelete()

    /**
     * Reports the uuids the filter removed as skipped.
     *
     * EVERY REQUESTED UUID MUST LAND IN EXACTLY ONE OUTCOME BUCKET. A UUID the filter
     * removes is a row the caller asked to delete and still believes it deleted: it is
     * reported with the reason, so `requested = deleted + skipped` holds.
     *
     * @param array $refused The uuids the filter removed.
     * @param array $run     The run the delete steps share.
     *
     * @phpstan-param array<int, mixed> $refused
     * @psalm-param   array<int, mixed> $refused
     *
     * @return void
     *
     * @spec exclude Private step of deleteObjects(); the delete rules live in the units it calls.
     */
    private function skipRefusedUuids(array $refused, array &$run): void
    {
        foreach ($refused as $refusedUuid) {
            $run['skippedReasons'][$refusedUuid] = [
                'error'   => 'OBJECT_NOT_PERMITTED',
                'message' => 'Object is not visible to this user, or does not exist.',
            ];
        }

        $run['skipped'] = array_keys($run['skippedReasons']);
    }//end skipRefusedUuids()

    /**
     * The answer of one bulk delete.
     *
     * @param array $run The run the delete steps share.
     *
     * @return array{deleted_uuids: array, skipped_uuids: array, skipped_reasons: array, cascade_count: int}
     *
     * @spec exclude Private step of deleteObjects(); the delete rules live in the units it calls.
     */
    private function bulkDeleteReport(array $run): array
    {
        return [
            'deleted_uuids'   => $run['deleted'],
            'skipped_uuids'   => $run['skipped'],
            'skipped_reasons' => $run['skippedReasons'],
            'cascade_count'   => $run['cascadeCount'],
        ];
    }//end bulkDeleteReport()

    /**
     * Delete one row of a bulk delete, recording it as deleted or skipped with a reason.
     *
     * @param mixed $uuid The requested identifier, as the caller passed it.
     * @param array      $run  The bulk delete run: flags, pre-resolved rows, caches and outcome buckets.
     *
     * @return void
     *
     * @spec exclude Bulk-delete loop over deleteHandler->deleteObject(); per-object RESTRICT/CASCADE behavior owned by referential-integrity.
     */
    private function deleteBulkRow(mixed $uuid, array &$run): void
    {
        $reason = $this->bulkDeleteOutcome(uuid: $uuid, run: $run);
        if ($reason !== null) {
            $run['skipped'][]             = $uuid;
            $run['skippedReasons'][$uuid] = $reason;
        }
    }//end deleteBulkRow()

    /**
     * Delete one row of a bulk delete and say why it was skipped, if it was.
     *
     * @param mixed $uuid The requested identifier, as the caller passed it.
     * @param array      $run  The bulk delete run.
     *
     * @return array|null The skip reason, or null when the row was deleted.
     *
     * @spec exclude Bulk-delete loop over deleteHandler->deleteObject(); per-object RESTRICT/CASCADE behavior owned by referential-integrity.
     */
    private function bulkDeleteOutcome(mixed $uuid, array &$run): ?array
    {
        try {
            return $this->deleteBulkTarget(uuid: $uuid, run: $run);
        } catch (\OCA\OpenRegister\Exception\ReferentialIntegrityException $e) {
            // RESTRICT blocks should not abort the entire bulk operation.
            return $this->restrictedBulkDelete(uuid: $uuid, error: $e);
        } catch (\Exception $e) {
            // Other failures (transaction rollback, etc.) are logged and skipped.
            return $this->failedBulkDelete(uuid: $uuid, error: $e);
        }
    }//end bulkDeleteOutcome()

    /**
     * Logs a bulk-delete row that a RESTRICT constraint blocked and gives its skip reason.
     *
     * @param mixed                                                $uuid  The requested identifier, as the caller passed it.
     * @param \OCA\OpenRegister\Exception\ReferentialIntegrityException $error The RESTRICT refusal.
     *
     * @return array The skip reason.
     *
     * @spec exclude Private step of deleteObjects(); per-object RESTRICT/CASCADE behavior owned by referential-integrity.
     */
    private function restrictedBulkDelete(mixed $uuid, \OCA\OpenRegister\Exception\ReferentialIntegrityException $error): array
    {
        $this->logger->info(
            message: '[ObjectService] Bulk delete skipped object due to RESTRICT constraint',
            context: [
                'uuid'     => $uuid,
                'blockers' => count($error->getAnalysis()->blockers),
            ]
        );
        return ['error' => 'REFERENTIAL_INTEGRITY_RESTRICT', 'message' => $error->getMessage()];
    }//end restrictedBulkDelete()

    /**
     * Logs a bulk-delete row whose delete failed and gives its skip reason.
     *
     * @param mixed      $uuid  The requested identifier, as the caller passed it.
     * @param \Exception $error The failure.
     *
     * @return array The skip reason.
     *
     * @spec exclude Private step of deleteObjects(); the delete rules live in the units it calls.
     */
    private function failedBulkDelete(mixed $uuid, \Exception $error): array
    {
        $this->logger->warning(
            message: '[ObjectService] Bulk delete failed for object',
            context: ['uuid' => $uuid, 'error' => $error->getMessage()]
        );
        return ['error' => 'DELETE_FAILED', 'message' => $error->getMessage()];
    }//end failedBulkDelete()

    /**
     * Asks the refusals about one row, then deletes it.
     *
     * The handler reports some refusals by RETURN VALUE rather than by throwing: a
     * read-only object source declines this way, and so does its own catch when the
     * inner delete fails.
     *
     * @param mixed $uuid The uuid to delete.
     * @param array $run  The run the delete steps share.
     *
     * @return array|null The reason this row was skipped, or null when it was deleted.
     *
     * @spec exclude Private step of deleteObjects(); the delete rules live in the units it calls.
     */
    private function deleteBulkTarget(mixed $uuid, array &$run): ?array
    {
        $scope   = $this->resolveBulkDeleteScope(uuid: $uuid, run: $run);
        $refusal = $this->bulkDeleteRefusal(scope: $scope, run: $run);
        if ($refusal !== null) {
            return $refusal;
        }

        if ($this->callDeleteHandler(scope: $scope, run: $run) === true) {
            $this->recordBulkDeleted(scope: $scope, run: $run);
            return null;
        }

        return $this->refusedBulkDelete(uuid: $uuid);
    }//end deleteBulkTarget()

    /**
     * Logs a bulk-delete row the delete handler declined and gives its skip reason.
     *
     * @param mixed $uuid The uuid the handler declined.
     *
     * @return array The skip reason.
     *
     * @spec exclude Private step of deleteObjects(); the delete rules live in the units it calls.
     */
    private function refusedBulkDelete(mixed $uuid): array
    {
        $this->logger->warning(
            message: '[ObjectService] Bulk delete handler refused object',
            context: ['uuid' => $uuid]
        );
        return ['error' => 'DELETE_REFUSED', 'message' => 'The delete handler did not delete this object.'];
    }//end refusedBulkDelete()

    /**
     * Resolve a bulk-delete row's register, schema and entity before deleting it.
     *
     * The delete handler returns only a bool, so the scope is read first: from
     * the batch resolution, or else from a per-uuid mapper find (no read audit
     * trail) that also matches non-uuid identifier shapes. Both include
     * soft-deleted rows. A batch-resolved row hands its entity and concrete
     * scope to the handler, so it skips its own cross-table re-find; when the
     * scope entities cannot be materialised the current scope is used.
     *
     * @param mixed $uuid The requested identifier, as the caller passed it.
     * @param array      $run  The bulk delete run.
     *
     * @return array The scope: uuid, registerId, schemaId, row, the register and schema for the
     *               handler, the pre-resolved entity it may reuse, and whether the row is a draft.
     *
     * @spec exclude Bulk-delete loop over deleteHandler->deleteObject(); per-object RESTRICT/CASCADE behavior owned by referential-integrity.
     */
    private function resolveBulkDeleteScope(mixed $uuid, array &$run): array
    {
        $scope = $this->initialBulkDeleteScope(uuid: $uuid, run: $run);
        if ($scope['row'] === null) {
            $scope = $this->findBulkDeleteRow(scope: $scope, run: $run);
        }

        $scope = self::withRowScopeIds(scope: $scope);
        if (isset($run['preResolved'][$uuid]) === true) {
            $scope = $this->anchorBulkDeleteScope(scope: $scope, run: $run);
        }

        $scope['draft'] = ($scope['row'] !== null && $scope['row']->isDraft() === true);
        return $scope;
    }//end resolveBulkDeleteScope()

    /**
     * The scope of a bulk-delete row before it is resolved: the batch-resolved row, if
     * any, on the current register and schema.
     *
     * @param mixed $uuid The requested identifier, as the caller passed it.
     * @param array $run  The bulk delete run.
     *
     * @return array The scope, with no register or schema id yet.
     *
     * @spec exclude Private step of deleteObjects(); the delete rules live in the units it calls.
     */
    private function initialBulkDeleteScope(mixed $uuid, array $run): array
    {
        return [
            'uuid'        => $uuid,
            'registerId'  => null,
            'schemaId'    => null,
            'row'         => ($run['preResolved'][$uuid] ?? null),
            'register'    => $this->currentRegister,
            'schema'      => $this->currentSchema,
            'preResolved' => null,
        ];
    }//end initialBulkDeleteScope()

    /**
     * Copies a found row's register and schema ids into its scope.
     *
     * @param array $scope The row's scope so far.
     *
     * @return array The scope, with the ids when it has a row.
     *
     * @spec exclude Private step of deleteObjects(); the delete rules live in the units it calls.
     */
    private static function withRowScopeIds(array $scope): array
    {
        if ($scope['row'] !== null) {
            $scope['registerId'] = $scope['row']->getRegister();
            $scope['schemaId']   = $scope['row']->getSchema();
        }

        return $scope;
    }//end withRowScopeIds()

    /**
     * Points a pre-resolved row at its own register and schema, when both load.
     *
     * @param array $scope The row and its register and schema.
     * @param array $run   The run the delete steps share.
     *
     * @return array The scope.
     *
     * @spec exclude Private step of deleteObjects(); the delete rules live in the units it calls.
     */
    private function anchorBulkDeleteScope(array $scope, array &$run): array
    {
        $scopeEntities = $this->loadDeleteScopeEntities(scope: $scope, run: $run);
        if ($scopeEntities !== null) {
            [$scope['register'], $scope['schema']] = $scopeEntities;
            $scope['preResolved'] = $scope['row'];
        }

        return $scope;
    }//end anchorBulkDeleteScope()

    /**
     * Find a bulk-delete row the batch resolution missed, with the caller's flags.
     *
     * A row that cannot be found (already gone or not visible) is logged and
     * keeps no scope.
     *
     * @param array $scope The row's scope so far.
     * @param array $run   The bulk delete run.
     *
     * @return array The scope with the found row, if any.
     *
     * @spec exclude Bulk-delete loop over deleteHandler->deleteObject(); per-object RESTRICT/CASCADE behavior owned by referential-integrity.
     */
    private function findBulkDeleteRow(array $scope, array $run): array
    {
        try {
            $scope['row'] = $this->findBulkDeleteEntity(uuid: $scope['uuid'], run: $run);
        } catch (\Throwable $resolveError) {
            $this->logger->warning(
                message: '[ObjectService] Bulk delete could not resolve register/schema scope for cache invalidation',
                context: [
                    'uuid'  => $scope['uuid'],
                    'error' => $resolveError->getMessage(),
                ]
            );
        }

        return $scope;
    }//end findBulkDeleteRow()

    /**
     * Reads one bulk-delete row on the current register and schema, soft-deleted rows
     * included, with the caller's flags.
     *
     * @param mixed $uuid The requested identifier, as the caller passed it.
     * @param array $run  The bulk delete run.
     *
     * @return ObjectEntity The row.
     *
     * @throws \Throwable When the row cannot be found; findBulkDeleteRow() logs it.
     *
     * @spec exclude Private step of deleteObjects(); the delete rules live in the units it calls.
     */
    private function findBulkDeleteEntity(mixed $uuid, array $run): ObjectEntity
    {
        return $this->objectMapper->find(
            identifier: $uuid,
            register: $this->currentRegister,
            schema: $this->currentSchema,
            includeDeleted: true,
            _rbac: $run['_rbac'],
            _multitenancy: $run['_multitenancy']
        );
    }//end findBulkDeleteEntity()

    /**
     * Why a bulk-delete row may not be deleted, or null when it may.
     *
     * The bulk loop calls the delete handler directly, so it asks deleteObject()'s
     * questions itself, of the ROW's OWN schema (a bulk delete spans magic tables):
     * a row whose schema cannot be resolved is refused, another user's draft is
     * refused (decisions 180 and 216), and a non-draft row on an archival schema
     * is refused. A draft is removed for good and is not an archival record.
     *
     * @param array $scope The row's scope.
     * @param array $run   The bulk delete run.
     *
     * @return array|null The skip reason, or null when the row may be deleted.
     *
     * @spec exclude Bulk-delete loop over deleteHandler->deleteObject(); per-object RESTRICT/CASCADE behavior owned by referential-integrity.
     */
    private function bulkDeleteRefusal(array $scope, array &$run): ?array
    {
        $scope['gateSchema'] = $this->loadRowSchema(schemaId: $scope['schemaId'], schemaCache: $run['schemaCache']);
        if ($scope['gateSchema'] === null) {
            return [
                'error'   => 'SCHEMA_UNRESOLVED',
                'message' => 'The schema of this object could not be resolved, '
                    .'so its archival status could not be established.',
            ];
        }

        return ($this->draftDeleteRefusal(scope: $scope, run: $run)
            ?? $this->sharedDataDeleteRefusal(scope: $scope, run: $run)
            ?? $this->bulkDeleteStateRefusal(row: $scope['row'], schema: $scope['gateSchema'])
            ?? $this->archivalDeleteRefusal(scope: $scope));
    }//end bulkDeleteRefusal()

    /**
     * Why a bulk-delete row may not go whatever its draft status, or null.
     *
     * The same two refusals deleteObject() gives, asked of the row and its own schema.
     *
     * @param ObjectEntity $row    The stored row.
     * @param Schema       $schema The row's schema.
     *
     * @return array|null The skip reason, or null.
     */
    private function bulkDeleteStateRefusal(ObjectEntity $row, Schema $schema): ?array
    {
        if ($this->isTransferred(object: $row) === true) {
            return ['error' => 'OBJECT_TRANSFERRED', 'message' => self::TRANSFERRED_MESSAGE];
        }

        if ($schema->isAppendOnly() === true) {
            return $this->appendOnlyDeleteRefusal(schema: $schema)->toResponseBody();
        }

        return null;
    }//end bulkDeleteStateRefusal()

    /**
     * Record a deleted bulk-delete row, its cascade count and its scope pair for cache invalidation.
     *
     * The handler resets its cascade count at the start of every root delete,
     * so it is read exactly once per successful delete. CacheHandler expects
     * int ids; entity getters return string ids.
     *
     * @param array $scope The deleted row's scope.
     * @param array $run   The bulk delete run.
     *
     * @return void
     *
     * @spec exclude Bulk-delete loop over deleteHandler->deleteObject(); per-object RESTRICT/CASCADE behavior owned by referential-integrity.
     */
    private function recordBulkDeleted(array $scope, array &$run): void
    {
        $run['deleted'][]     = $scope['uuid'];
        $run['cascadeCount'] += $this->removal->deleteHandler->getLastCascadeCount();
        self::recordBulkDeletedPair(scope: $scope, run: $run);
    }//end recordBulkDeleted()

    /**
     * Record a deleted row's register and schema pair for cache invalidation, when it has a schema.
     *
     * @param array $scope The deleted row's scope.
     * @param array $run   The bulk delete run.
     *
     * @return void
     *
     * @spec exclude Bulk-delete loop over deleteHandler->deleteObject(); per-object RESTRICT/CASCADE behavior owned by referential-integrity.
     */
    private static function recordBulkDeletedPair(array $scope, array &$run): void
    {
        if ($scope['schemaId'] === null || $scope['schemaId'] === '') {
            return;
        }

        $registerIdInt = self::bulkDeletedRegisterId(scope: $scope);
        $schemaIdInt   = (int) $scope['schemaId'];
        $run['pairs'][($registerIdInt ?? 'null').':'.$schemaIdInt] = [
            'registerId' => $registerIdInt,
            'schemaId'   => $schemaIdInt,
        ];
    }//end recordBulkDeletedPair()

    /**
     * A deleted row's register id as an int, or null when the scope has none.
     *
     * @param array $scope The deleted row's scope.
     *
     * @return int|null The register id.
     *
     * @spec exclude Bulk-delete loop over deleteHandler->deleteObject(); per-object RESTRICT/CASCADE behavior owned by referential-integrity.
     */
    private static function bulkDeletedRegisterId(array $scope): ?int
    {
        if ($scope['registerId'] !== null && $scope['registerId'] !== '') {
            return (int) $scope['registerId'];
        }

        return null;
    }//end bulkDeletedRegisterId()

    /**
     * Batch-resolve the entities (and thus register/schema scopes) for a set of UUIDs.
     *
     * One cross-table lookup for the whole set (uuid-column matches only).
     * Includes soft-deleted rows so deleting a trashed object still resolves
     * its scope. A total lookup failure logs and returns an empty map — every
     * uuid then falls back to the legacy per-uuid resolution.
     *
     * @param array $uuids The UUIDs to resolve.
     *
     * @return array<string, \OCA\OpenRegister\Db\ObjectEntity> Resolved entities keyed by uuid.
     *
     * @phpstan-param array<int, string> $uuids
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function batchResolveDeleteScopes(array $uuids): array
    {
        $resolved = [];
        try {
            $resolved = self::entitiesByUuid(
                entities: $this->objectMapper->findStoredAcrossAllMagicTablesIncludingDeleted(uuids: $uuids)
            );
        } catch (\Throwable $batchError) {
            $this->logger->warning(
                message: '[ObjectService] Bulk delete batch scope resolution failed; falling back to per-uuid lookups',
                context: ['error' => $batchError->getMessage()]
            );
        }

        return $resolved;
    }//end batchResolveDeleteScopes()

    /**
     * Key entities by their uuid, leaving out those without one.
     *
     * @param iterable $entities The entities the batch lookup found.
     *
     * @return array<string, \OCA\OpenRegister\Db\ObjectEntity> The entities keyed by uuid.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private static function entitiesByUuid(iterable $entities): array
    {
        $resolved = [];
        foreach ($entities as $entity) {
            $entityUuid = $entity->getUuid();
            if ($entityUuid !== null && $entityUuid !== '') {
                $resolved[$entityUuid] = $entity;
            }
        }

        return $resolved;
    }//end entitiesByUuid()

    /**
     * Materialise the Register + Schema entities for a resolved delete scope.
     *
     * Uses per-bulk-operation caches (passed by reference) so each distinct
     * pair is loaded at most once; RegisterMapper/SchemaMapper add their own
     * request-scoped caching underneath. Returns null when either entity
     * cannot be loaded — the caller then keeps the legacy delete call.
     *
     * @param array $scope The row, with the register and schema ids it names.
     * @param array $run   The run the delete steps share, holding the caches.
     *
     * @return array{0: \OCA\OpenRegister\Db\Register, 1: \OCA\OpenRegister\Db\Schema}|null
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function loadDeleteScopeEntities(array $scope, array &$run): ?array
    {
        if (is_numeric($scope['registerId']) === false || is_numeric($scope['schemaId']) === false) {
            return null;
        }

        $registerKey = (int) $scope['registerId'];
        $schemaKey   = (int) $scope['schemaId'];

        try {
            return $this->cachedDeleteScopeEntities(registerKey: $registerKey, schemaKey: $schemaKey, run: $run);
        } catch (\Throwable $scopeError) {
            $this->logUnloadedDeleteScope(registerKey: $registerKey, schemaKey: $schemaKey, error: $scopeError);
            return null;
        }
    }//end loadDeleteScopeEntities()

    /**
     * The register and schema of a delete scope, from the run's caches or loaded into them.
     *
     * @param int   $registerKey The register id.
     * @param int   $schemaKey   The schema id.
     * @param array $run         The run the delete steps share, holding the caches.
     *
     * @return array{0: \OCA\OpenRegister\Db\Register, 1: \OCA\OpenRegister\Db\Schema} The pair.
     *
     * @throws \Throwable When either cannot be loaded; loadDeleteScopeEntities() logs it.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function cachedDeleteScopeEntities(int $registerKey, int $schemaKey, array &$run): array
    {
        return [
            $this->cachedDeleteRegister(registerKey: $registerKey, registerCache: $run['registerCache']),
            $this->cachedDeleteSchema(schemaKey: $schemaKey, schemaCache: $run['schemaCache']),
        ];
    }//end cachedDeleteScopeEntities()

    /**
     * Log a delete scope whose register or schema could not be loaded.
     *
     * @param int        $registerKey The register id.
     * @param int        $schemaKey   The schema id.
     * @param \Throwable $error       Why the load failed.
     *
     * @return void
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function logUnloadedDeleteScope(int $registerKey, int $schemaKey, \Throwable $error): void
    {
        $this->logger->warning(
            message: '[ObjectService] Bulk delete could not materialise scope entities',
            context: [
                'registerId' => $registerKey,
                'schemaId'   => $schemaKey,
                'error'      => $error->getMessage(),
            ]
        );
    }//end logUnloadedDeleteScope()

    /**
     * The register of a key, read once per bulk delete.
     *
     * @param int   $registerKey   The register id.
     * @param array $registerCache Cache of Register entities keyed by int id.
     *
     * @return Register The register.
     *
     * @spec exclude Private step of deleteObjects(); the delete rules live in the units it calls.
     */
    private function cachedDeleteRegister(int $registerKey, array &$registerCache): Register
    {
        $registerCache[$registerKey] ??= $this->registerMapper->find(
            $registerKey,
            _rbac: false,
            _multitenancy: false
        );

        return $registerCache[$registerKey];
    }//end cachedDeleteRegister()

    /**
     * The schema of a key, read once per bulk delete.
     *
     * @param int   $schemaKey   The schema id.
     * @param array $schemaCache Cache of Schema entities keyed by int id.
     *
     * @return Schema The schema.
     *
     * @spec exclude Private step of deleteObjects(); the delete rules live in the units it calls.
     */
    private function cachedDeleteSchema(int $schemaKey, array &$schemaCache): Schema
    {
        $schemaCache[$schemaKey] ??= $this->schemaMapper->find(
            $schemaKey,
            _rbac: false,
            _multitenancy: false
        );

        return $schemaCache[$schemaKey];
    }//end cachedDeleteSchema()

    /**
     * Materialise the Schema a bulk-delete candidate actually belongs to.
     *
     * Separate from {@see loadDeleteScopeEntities()} because the archival gate
     * needs the row's schema on BOTH delete paths, including the legacy one
     * that hands the handler no pre-resolved entity — there the register may be
     * unknown while the schema is not, and refusing the delete because the
     * register did not materialise would be a refusal for the wrong reason.
     *
     * Shares the caller's per-operation schema cache, so a batch of rows on one
     * schema costs one lookup. Returns null when the id is absent or does not
     * resolve; the caller decides what that means.
     *
     * @param string|int|null $schemaId    The schema id carried by the resolved row.
     * @param array           $schemaCache Cache of Schema entities keyed by int id.
     *
     * @return Schema|null The schema, or null when it cannot be established.
     *
     * @spec openspec/specs/archival-annotation-vocabulary/spec.md
     */
    private function loadRowSchema(string | int | null $schemaId, array &$schemaCache): ?Schema
    {
        if (is_numeric($schemaId) === false) {
            return null;
        }

        $schemaKey = (int) $schemaId;

        try {
            return $this->cachedDeleteSchema(schemaKey: $schemaKey, schemaCache: $schemaCache);
        } catch (\Throwable $schemaError) {
            $this->logUnresolvedRowSchema(schemaKey: $schemaKey, error: $schemaError);
            return null;
        }
    }//end loadRowSchema()

    // =========================================================================
    // NEW HANDLER DELEGATION METHODS
    // =========================================================================

    /**
     * Get object contracts
     *
     * @param string $objectId Object ID or UUID
     * @param array  $filters  Filters for pagination
     *
     * @return (array|int|mixed)[] Contracts data
     *
     * @psalm-return array{results: array|mixed, total: int<0, max>, limit: 30|mixed, offset: 0|mixed}
     */
    #[\Override]
    public function getObjectContracts(string $objectId, array $filters=[]): array
    {
        return $this->read->relationHandler->getContracts(objectId: $objectId, filters: $filters);
    }//end getObjectContracts()

    // =========================================================================
    // CRUD HANDLER DELEGATION METHODS
    // =========================================================================

    /**
     * List objects with filtering and pagination
     *
     * @param array $query         Search query parameters
     * @param bool  $_rbac         Apply RBAC filters
     * @param bool  $_multitenancy Apply multitenancy filters
     *
     * @return \OCA\OpenRegister\Db\ObjectEntity[]|int
     *
     * @throws \Exception If listing fails
     *
     * @psalm-return int<0, max>|list<\OCA\OpenRegister\Db\ObjectEntity>
     *
     * @spec exclude Facade alias delegating to searchObjects(); listing behavior owned by zoeken-filteren.
     */
    #[\Override]
    public function listObjects(array $query=[], bool $_rbac=true, bool $_multitenancy=true): array|int
    {
        // REFACTORED: Removed CrudHandler (was unimplemented stub causing circular dependency).
        // Use searchObjects() for actual object listing.
        return $this->searchObjects(
            query: $query,
            _rbac: $_rbac,
            _multitenancy: $_multitenancy
        );
    }//end listObjects()

    /**
     * Create new object
     *
     * @param array $data          Object data
     * @param bool  $_rbac         Apply RBAC checks
     * @param bool  $_multitenancy Apply multitenancy filtering
     *
     * @return ObjectEntity Created object entity
     *
     * @throws \Exception If creation fails
     *
     * @spec exclude Facade delegating to saveObject(); create behavior owned by object-interactions / object-lifecycle.
     */
    #[\Override]
    public function createObject(array $data, bool $_rbac=true, bool $_multitenancy=true): ObjectEntity
    {
        // REFACTORED: Removed CrudHandler (was unimplemented stub). Use saveObject() instead.
        return $this->saveObject(object: $data, _rbac: $_rbac, _multitenancy: $_multitenancy);
    }//end createObject()

    /**
     * Records that string-typed values could not be restored before a save.
     *
     * @param int|string $schemaId The schema of the object.
     * @param \Throwable $error    What went wrong.
     *
     * @return void
     *
     * @spec exclude Logging step of patchObject(); no business rule.
     */
    private function logStringRestoreFailure(int | string $schemaId, \Throwable $error): void
    {
        $this->logger->warning(
            message: '[ObjectService] Could not restore string-typed values before the save',
            context: [
                'file' => __FILE__,
                'line' => __LINE__,
                'schema' => $schemaId,
                'exception' => $error->getMessage(),
            ]
        );
    }//end logStringRestoreFailure()

    // =========================================================================
    // MERGE/MIGRATE HANDLER DELEGATION METHODS
    // =========================================================================

    /**
     * Merge objects using MergeHandler.
     *
     * @param string $sourceObjectId Source object ID
     * @param array  $mergeData      Merge data
     *
     * @return array Merge result with details
     *
     * @SuppressWarnings(PHPMD.CyclomaticComplexity)  Complex merge logic delegated to handler
     * @SuppressWarnings(PHPMD.NPathComplexity)       Many merge scenarios handled by handler
     * @SuppressWarnings(PHPMD.ExcessiveMethodLength) Merge operations require comprehensive handling
     *
     * @spec exclude One-line delegation to MergeHandler::mergeObjects(); merge logic owned by the handler.
     */
    #[\Override]
    public function mergeObjects(string $sourceObjectId, array $mergeData): array
    {
        return $this->removal->mergeHandler->mergeObjects(sourceObjectId: $sourceObjectId, mergeData: $mergeData);
    }//end mergeObjects()

    /**
     * Validate objects by schema using ValidationHandler (for testing - does not save).
     *
     * @param int $schemaId Schema ID
     *
     * @return array Validation result with valid and invalid objects
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    #[\Override]
    public function validateObjectsBySchema(int $schemaId): array
    {
        return $this->validationHandler->validateObjectsBySchema(schemaId: $schemaId, saveCallback: [$this, 'saveObject']);
    }//end validateObjectsBySchema()

    /**
     * The id a getMapper() register or schema argument names.
     *
     * Numbers and numeric strings are ids as they are; any other string is
     * resolved as an id, uuid or slug. A string that resolves to nothing is
     * logged and gives null.
     *
     * @param string          $kind 'register' or 'schema'.
     * @param int|string|null $ref  The caller's argument.
     *
     * @return int|string|null The id, or null when the argument names nothing.
     *
     * @spec exclude Private step of getMapper(); see openregister#2434.
     */
    private function mapperScopeId(string $kind, int|string|null $ref): int|string|null
    {
        if ($ref === null || is_int($ref) === true || is_numeric($ref) === true) {
            return $ref;
        }

        return $this->mapperScopeEntityId(kind: $kind, ref: $ref);
    }//end mapperScopeId()

    /**
     * The id of the register or schema a non-numeric reference names; null
     * when it names none or several.
     *
     * @param string $kind 'register' or 'schema'.
     * @param string $ref  The slug or other reference.
     *
     * @return int|null The id, or null.
     */
    private function mapperScopeEntityId(string $kind, string $ref): ?int
    {
        try {
            $entity = match ($kind) {
                'register' => $this->registerMapper->find(id: $ref, _rbac: false, _multitenancy: false),
                default => $this->schemaMapper->find(id: $ref, _rbac: false, _multitenancy: false),
            };
            return $entity->getId();
        } catch (OcpDoesNotExistException | \OCP\AppFramework\Db\MultipleObjectsReturnedException $e) {
            $this->logUnscopedMapperRef(kind: $kind, ref: $ref, error: $e);
            return null;
        }
    }//end mapperScopeEntityId()

    /**
     * Log a reference that names no single register or schema.
     *
     * @param string     $kind  'register' or 'schema'.
     * @param string     $ref   The slug or other reference.
     * @param \Exception $error The lookup's refusal.
     *
     * @return void
     *
     * @spec exclude Private step of getMapper(); see openregister#2434.
     */
    private function logUnscopedMapperRef(string $kind, string $ref, \Exception $error): void
    {
        $this->logger->warning(
            message: '[ObjectService] getMapper(): {kind} "{ref}" names no single {kind}; the adapter is not scoped by it',
            context: ['kind' => $kind, 'ref' => $ref, 'reason' => $error->getMessage()]
        );
    }//end logUnscopedMapperRef()
}//end class
