<?php

/**
 * ObjectServiceScope: the scope context and the caches an ObjectService keeps.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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
 * @spec openspec/specs/objects-crud/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\BulkCacheInvalidator;
use OCA\OpenRegister\Service\Object\NotSuppliedHandler;
use OCA\OpenRegister\Service\Object\ObjectCacheInvalidator;
use OCA\OpenRegister\Service\Object\RepeatingGroupValidator;
use OCA\OpenRegister\Service\RegisterScopedSchemaResolver;

/**
 * the scope context and the caches an ObjectService keeps.
 */
trait ObjectServiceScope
{
    /**
     * The current register context.
     *
     * @var Register|null
     */
    private ?Register $currentRegister = null;

    /**
     * The current schema context.
     *
     * @var Schema|null
     */
    private ?Schema $currentSchema = null;

    /**
     * The raw schema identifier the last {@see setSchema()} call was given.
     *
     * Kept so a LATER {@see setRegister()} can re-resolve it inside the register
     * the caller named. Null whenever the current schema came from an entity or a
     * context restore, both of which are already resolved and must not be
     * re-matched.
     *
     * @var int|string|null
     */
    private int | string | null $currentSchemaRef = null;

    /**
     * The shared register-scoped schema resolver.
     *
     * Built here rather than injected: it is a stateless collaborator over the
     * `RegisterMapper` + `SchemaMapper` this class already holds, so constructing
     * it directly keeps every existing unit test — all of which mock those two
     * mappers — exercising the REAL resolution path instead of a mock of the very
     * thing under test.
     *
     * @var RegisterScopedSchemaResolver
     */
    private readonly RegisterScopedSchemaResolver $scopedSchemaResolver;

    /**
     * Clears the caches that outlive a save, constructed on first use.
     *
     * @var ObjectCacheInvalidator|null
     */
    private ?ObjectCacheInvalidator $cacheInvalidator = null;

    /**
     * Clears the collection caches after a bulk write, constructed on first use.
     *
     * @var BulkCacheInvalidator|null
     */
    private ?BulkCacheInvalidator $bulkCacheInvalidator = null;

    /**
     * The current object context.
     *
     * @var ObjectEntity|null
     */
    private ?ObjectEntity $currentObject = null;

    /**
     * Request-scoped cache of resolved uuid → (register, schema) contexts.
     *
     * When a uuid is read under a stale URL scope, the scoped lookup misses and
     * find() falls back to an expensive cross-table search (openregister#1520 —
     * that fallback is deliberate and must keep working). Within one request the
     * same uuid is often resolved repeatedly (relation resolution, inverse
     * rendering), and each resolution used to re-miss the scoped path and re-run
     * the cross-table scan. This cache remembers the object's true register and
     * schema after the first successful resolution so subsequent lookups go
     * straight to the right magic table. It is a plain array property, so it
     * lives exactly as long as this service instance (one request).
     *
     * @var array<string, array{register: Register|null, schema: Schema}>
     */
    private array $uuidScopeCache = [];

    /**
     * The row-by-row repeating-group validator, constructed on first use.
     *
     * Not injected. Both validators below are pure and have no
     * dependencies of their own, which is what makes constructing them here
     * safe: there is no wiring that can be missing, so there is no
     * configuration under which the enforcement quietly stops running.
     *
     * @var RepeatingGroupValidator|null
     */
    private ?RepeatingGroupValidator $repeatingGroupValidator = null;

    /**
     * The recorded-incompleteness handler, constructed on first use.
     *
     * @var NotSuppliedHandler|null
     */
    private ?NotSuppliedHandler $notSuppliedHandler = null;
}//end trait
