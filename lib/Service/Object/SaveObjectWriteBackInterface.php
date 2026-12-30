<?php

/**
 * SaveObjectWriteBackInterface: what an inverse write-back needs of the save handler.
 *
 * It saves a related target and first refuses one the caller may not update. Both roles are
 * the same save handler, so the write-back takes them as one collaborator.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

/**
 * Saves a related target, and refuses one the caller may not update.
 */
interface SaveObjectWriteBackInterface extends SaveObjectWriterInterface, SaveObjectRelatedUpdateGuardInterface {
}//end interface
