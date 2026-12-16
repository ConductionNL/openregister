<?php
/**
 * MessageChannelsInterface: deliver one message on one Notifications channel.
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

/**
 * The channels Notifications delivers on: mail, the Nextcloud notification,
 * notify_push, Talk, and the template that fills a message's placeholders.
 *
 * Flows, view alerts, the push listener and referenced-address mail send
 * through this port instead of naming each sender. The constants are literals
 * equal to the senders' own (pinned by a unit test). Callers may depend on
 * the thinnest role that covers their use instead.
 *
 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
 */
interface MessageChannelsInterface extends MailChannelInterface, ChannelDeliveryInterface, PushChannelInterface, MessageTemplatingInterface {
}//end interface
