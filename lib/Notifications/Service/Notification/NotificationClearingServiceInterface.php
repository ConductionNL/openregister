<?php

/**
 * NotificationClearingServiceInterface: the public surface of NotificationClearingService, for callers to type against.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Notifications
 * @package  OCA\OpenRegister\Notifications\Service\Notification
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

namespace OCA\OpenRegister\Notifications\Service\Notification;

use OCA\OpenRegister\Kernel\Contracts\Core\ReadNoticeClearingInterface;

/**
 * Every public method of NotificationClearingService. Callers depend on this interface, not on the class.
 *
 * All three clearings (the two read-driven ones and the archive of a deleted object's
 * notices) are declared by the Core port it extends, so Core and the delete path can
 * ask for them without naming Notifications.
 */
interface NotificationClearingServiceInterface extends ReadNoticeClearingInterface {
}//end interface
