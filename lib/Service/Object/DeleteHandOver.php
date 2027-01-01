<?php

/**
 * OpenRegister DeleteHandOver
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Value object of the ObjectService facade; the delete rules live in the delete handler.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * What a delete hands to the delete handler: whether the object goes for good,
 * and the row the delete found, if any.
 */
final class DeleteHandOver
{
    /**
     * Constructor.
     *
     * @param bool              $permanent Whether the object is removed for good.
     * @param ObjectEntity|null $found     The row this delete found, if any.
     *
     * @spec exclude Value object of the ObjectService facade; the delete rules live in the delete handler.
     *
     * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Mirrors deleteObject()'s own permanent flag.
     */
    public function __construct(
        public readonly bool $permanent,
        public readonly ?ObjectEntity $found=null,
    ) {
    }//end __construct()

    /**
     * The row to hand on: only a scoped delete hands its row on.
     *
     * The handler pairs the row with the register in context, which an
     * unscoped lookup may not have found it in.
     *
     * @param bool $scoped Whether the delete is scoped to a register and schema.
     *
     * @return ObjectEntity|null The row, or null when the handler must find it itself.
     *
     * @spec exclude Value object of the ObjectService facade; the delete rules live in the delete handler.
     *
     * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The flag is the delete's own scope, read once.
     */
    public function handedRow(bool $scoped): ?ObjectEntity
    {
        if ($scoped === true) {
            return $this->found;
        }

        return null;
    }//end handedRow()
}//end class
