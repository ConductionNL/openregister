<?php

/**
 * WatcherServiceInterface: what callers outside the component use of WatcherService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Interaction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Interaction;

use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectFollowsInterface;

/**
 * Who watches an object, and the ways to follow or leave it.
 *
 * Declares only what callers outside the component use; the rest of the
 * class stays its own. The follow operations the areas above Notifications ask
 * (`cleanupForObject()`, `followAssignee()`) are declared by the port it extends.
 *
 * It is the union of WatchSelfInterface (the caller watches or unwatches an object) and WatcherAdminInterface
 * (list, add, subscribe and remove the watchers of an object), plus ObjectFollowsInterface.
 */
interface WatcherServiceInterface extends WatchSelfInterface, WatcherAdminInterface, ObjectFollowsInterface {
}//end interface
