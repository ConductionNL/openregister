<?php

/**
 * ContextSetterInterface: Sets the register, schema and object the next operation works on, and clears them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Objects
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Objects;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;

/**
 * Sets the register, schema and object the next operation works on, and clears them.
 *
 * A role of {@see \OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface}, which extends it.
 */
interface ContextSetterInterface
{

    /**
     * Set the current register context.
     *
     * @param Register|string|int $register The register object or its ID/UUID
     *
     * @return static Returns self for method chaining
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    public function setRegister(Register | string | int $register): static;

    /**
     * Set the current schema context.
     *
     * @param Schema|string|int $schema The schema object or its ID/UUID
     *
     * @return static Returns self for method chaining
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    public function setSchema(Schema | string | int $schema): static;

    /**
     * Set the current object context.
     *
     * @param ObjectEntity|string|int $object The object entity or its ID/UUID
     *
     * @return static Returns self for method chaining
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    public function setObject(ObjectEntity | string | int $object): static;

    /**
     * Get the current object context.
     *
     * @return ObjectEntity|null The current object entity or null if not set.
     *
     * @spec exclude Context getter returning the current object field; no business rule.
     */
    public function getObject(): ?ObjectEntity;

    /**
     * Reset the current register, schema, and object context.
     *
     * Called by external apps (e.g. OpenConnector) before performing a fresh
     * lookup to prevent stale context from a previous request bleeding through.
     *
     * @return void
     *
     * @spec exclude Context-reset setter nulling the current register/schema/object fields; no business rule.
     *
     * @orphaned-write-capability exclude Live, called only from a sibling repo.
     *   openconnector's EndpointService calls it from six sites (lines 1480,
     *   2741, 2750, 3227, 3229 and 3684) before each fresh lookup. CI checks
     *   out this repo alone, so the caller index cannot see them and the method
     *   reads as dead. This is the exact case hydra#106 recorded against this
     *   very method: acting on that verdict would have broken endpoint
     *   rendering.
     */
    public function clearCurrents(): void;

}//end interface
