<?php
/**
 * MessageTemplatingInterface: one role of MessageChannelsInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Notifications
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Notifications;

use OCA\OpenRegister\Notifications\Service\Notification\PlaceholderValues;

/**
 * Fill the placeholders of a message template.
 */
interface MessageTemplatingInterface {

	/**
	 * Fill a template's placeholders.
	 *
	 * @param string            $template The template.
	 * @param PlaceholderValues $values   The values and how to fill them.
	 *
	 * @return string The rendered text.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
	 */
	public function render(string $template, PlaceholderValues $values): string;
}//end interface
