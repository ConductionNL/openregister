<?php

/**
 * OptOutAuthorityInterface: the public surface of OptOutAuthority, for callers to type against.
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

use OCA\OpenRegister\Kernel\Contracts\Notifications\MailOptOutInterface;

/**
 * Every public method of OptOutAuthority. Callers depend on this interface, not on the class.
 *
 * The constants and methods are the Notifications port MailOptOutInterface's;
 * this name stays so callers that type against it keep working.
 */
interface OptOutAuthorityInterface extends MailOptOutInterface {
}//end interface
