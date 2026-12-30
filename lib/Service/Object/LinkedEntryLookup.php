<?php

/**
 * LinkedEntryLookup
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use Closure;

/**
 * One linked type and how to build the entry of one of its ids.
 *
 * @category Service
 * @package  OCA\OpenRegister
 *
 * @spec openspec/specs/linked-entity-types/spec.md
 */
final class LinkedEntryLookup
{
    /**
     * @param string  $type  The linked type, for example `mail`.
     * @param Closure $build Builds the entry of one id.
     */
    public function __construct(
        private readonly string $type,
        private readonly Closure $build,
    ) {
    }//end __construct()

    /**
     * The memo key of one id: the type and the serialised id.
     *
     * @param mixed $id The linked id.
     *
     * @return string
     *
     * @spec openspec/specs/linked-entity-types/spec.md
     */
    public function key(mixed $id): string
    {
        return $this->type.':'.serialize($id);
    }//end key()

    /**
     * The entry of one id.
     *
     * @param mixed $id The linked id.
     *
     * @return array<string, mixed>
     *
     * @spec openspec/specs/linked-entity-types/spec.md
     */
    public function entry(mixed $id): array
    {
        return ($this->build)($id);
    }//end entry()
}//end class
