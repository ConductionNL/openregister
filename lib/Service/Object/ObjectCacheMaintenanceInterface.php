<?php

/**
 * ObjectCacheMaintenanceInterface: administers the object and name caches.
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
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectCacheAdminInterface;

/**
 * The administrative clears and counts of CacheHandler.
 *
 * Callers that need only this role depend on it, not on the whole class.
 * Its methods live on the Kernel port ObjectCacheAdminInterface, so a caller
 * outside Core types against the port instead.
 */
interface ObjectCacheMaintenanceInterface extends ObjectCacheAdminInterface {
}//end interface
