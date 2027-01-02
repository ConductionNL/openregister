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
 * @spec exclude Value object of the ObjectService facade; the write rules it feeds are owned by the methods that read it.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * The object one save writes to: its uuid, and the row the permission check found.
 */
final class WriteTarget
{
    /**
     * Constructor.
     *
     * @param string|null       $uuid   The object's uuid on an update, null on a create.
     * @param ObjectEntity|null $stored The row the permission check of this save found, if any.
     *
     * @spec exclude Value object of the ObjectService facade; the write rules it feeds are owned by the methods that read it.
     */
    public function __construct(
        public readonly ?string $uuid,
        public readonly ?ObjectEntity $stored=null,
    ) {
    }//end __construct()
}//end class
