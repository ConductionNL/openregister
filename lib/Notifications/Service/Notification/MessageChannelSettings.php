<?php
/**
 * The channel switches and the templating a message channel call reads.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Notifications
 * @package  OCA\OpenRegister\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

/**
 * The channel switches and the placeholder templating, which MessageChannels
 * hands the switch and template calls to.
 *
 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
 */
final readonly class MessageChannelSettings {
	/**
	 * Constructor.
	 *
	 * @param NotificationChannelPolicyInterface $channelPolicy The channel switches.
	 * @param NotificationTemplatingInterface    $templating    Placeholder filling.
	 */
	public function __construct(
		public NotificationChannelPolicyInterface $channelPolicy,
		public NotificationTemplatingInterface $templating,
	) {
	}//end __construct()
}//end class
