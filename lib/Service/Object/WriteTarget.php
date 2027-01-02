<?php

/**
 * OpenRegister WriteTarget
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
 * @spec exclude Value object of the ObjectService facade; the save rules live in ObjectService::saveObject().
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * The object one save writes: its uuid (null for a create) and the row the
 * permission check of that save already loaded, when it did.
 */
final class WriteTarget
{
    /**
     * @param string|null       $uuid   The uuid being written, or null for a create.
     * @param ObjectEntity|null $stored The row already loaded for this save, if any.
     */
    public function __construct(
        public readonly ?string $uuid=null,
        public readonly ?ObjectEntity $stored=null,
    ) {
    }//end __construct()

    /**
     * Whether this save creates a new object.
     *
     * @return bool True when no uuid is written to.
     */
    public function isCreate(): bool
    {
        return $this->uuid === null;
    }//end isCreate()
}//end class
