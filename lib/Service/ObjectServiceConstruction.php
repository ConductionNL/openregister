<?php

/**
 * Construction and state access on ObjectService
 *
 * Late construction, schema assignment and magic reads, moved out of ObjectService unchanged.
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

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\RegisterScopedSchemaResolver;
use Error;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectWriteServices;

/**
 * Construction and state access on ObjectService.
 */
trait ObjectServiceConstruction
{

    /**
     * Build the scoped schema resolver over the mappers just taken, and log that construction completed.
     *
     * @return void
     */
    private function finishConstruction(): void
    {
        $this->scopedSchemaResolver = new RegisterScopedSchemaResolver(
            registerMapper: $this->registerMapper,
            schemaMapper: $this->schemaMapper
        );

        $this->logger->debug(
            message: '[ObjectService] ObjectService constructor completed.',
            context: ['file' => __FILE__, 'line' => __LINE__]
        );
    }//end finishConstruction()

    /**
     * Fill the write properties from the bundle.
     *
     * @param ObjectWriteServices $write The bundle.
     *
     * @return void
     */
    private function assignWrite(ObjectWriteServices $write): void
    {
        $this->removal = $write->removal;
        $this->saveHandler = $write->save->saveHandler;
        $this->saveObjectsHandler = $write->save->saveObjectsHandler;
        $this->validateHandler = $write->save->validateHandler;
        $this->lockHandler = $write->history->lockHandler;
        $this->validationHandler = $write->save->validationHandler;
        $this->autoTransitions = $write->history->autoTransitions;
    }//end assignWrite()

    /**
     * Build the deferred write bundle on the first read of one of its properties from this class.
     *
     * Only a write property, only while it is still deferred, and only from inside ObjectService: any other
     * read is refused as PHP refuses reading a private property.
     *
     * @param string $name The property read.
     *
     * @return mixed The property's value.
     *
     * @throws Error For any other property, or a read from outside this class.
     */
    public function __get(string $name): mixed
    {
        $factory = $this->deferredWrite;
        $caller  = (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1]['class'] ?? '');
        if ($factory === null || in_array($name, self::WRITE_PROPERTIES, true) === false || is_a($caller, self::class, true) === false) {
            throw new Error('Cannot access private property '.self::class.'::$'.$name);
        }

        $this->deferredWrite = null;
        $this->assignWrite(write: $factory());
        return $this->$name;
    }//end __get()

    /**
     * Run a callable as a trusted system operation.
     *
     * For app-initiated maintenance that legitimately runs without a user
     * session — repair steps triggered from web requests, event listeners
     * reacting to webcron-created objects, boot-time migrations. Inside the
     * callable, RBAC treats the caller as a trusted system principal
     * (mirroring the existing CLI-cron trust) instead of denying every write
     * as anonymous. The elevation is scoped strictly to the callable and is
     * released even when it throws.
     *
     * Only pass operations whose inputs originate from code or the app's own
     * shipped data — never wrap handling of user-supplied request data.
     *
     * 🔴 REACHABILITY BOUNDARY (ADR-099). This is code-initiated only. It MUST
     * NOT be reachable from:
     *
     *  - a flow node,
     *  - a tool invoked by an agent,
     *  - the handling of an inbound request.
     *
     * The reason is not that those callers are untrusted in principle — it is
     * that all three carry user-authored definitions or user-supplied input, and
     * that this method is sitting right next to every place a missing identity
     * makes something fail. An escape hatch that turns a refusal into a success
     * gets taken. Where an identity cannot be resolved the correct outcome is a
     * refusal naming what is missing; escalating to a userless principal instead
     * answers a different question than the one that was asked.
     *
     * The legitimate callers are installation, migration, repair, and seeding of
     * the application's own shipped data — work that genuinely has no user to
     * act for, because a schema migration runs on nobody's behalf.
     *
     * Enforcement is structural first (the service is not injected into node,
     * tool or endpoint classes) and a gate second. `SystemOperationContextBoundaryTest`
     * pins the current call-site set so that adding one is a deliberate act with
     * a visible diff rather than an accident.
     *
     * @param callable $operation The trusted operation to execute.
     *
     * @return mixed Whatever the callable returns.
     *
     * @spec openspec/specs/delegated-identity/spec.md
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    #[\Override]
    public function runAsSystem(callable $operation)
    {
        // NOSEMGREP: php.lang.security.exec-use.exec-use -- SystemOperationContext is a scope flag, no process is started.
        return (new SystemOperationContext())->run($operation);
    }//end runAsSystem()

    /**
     * Set the current schema context.
     *
     * @param Schema|string|int $schema The schema object or its ID/UUID
     *
     * @return static Returns self for method chaining
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    #[\Override]
    public function setSchema(Schema | string | int $schema): static
    {
        // Remember the raw ref so a LATER setRegister() can re-resolve it inside
        // the register the caller names — see setRegister(). An entity argument is
        // already resolved and clears the pending ref.
        $this->currentSchemaRef = null;

        if (is_string($schema) === true || is_int($schema) === true) {
            $this->currentSchemaRef = $schema;
            $schema = $this->resolveSchemaRef(schemaRef: $schema);
        }

        $this->currentSchema = $schema;
        return $this;
    }//end setSchema()
}//end trait
