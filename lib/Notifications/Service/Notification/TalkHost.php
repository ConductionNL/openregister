<?php

/**
 * TalkHost — the instance services the Talk channel reaches through.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

use OCP\IConfig;
use OCP\IServerContainer;

/**
 * The config (for the local OCS base URL) and the server container (to reach the Talk app) a TalkSender posts through.
 *
 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
 */
final class TalkHost {
	/**
	 * Constructor.
	 *
	 * @param IConfig|null          $config          Config service for the local OCS base URL; null means loopback.
	 * @param IServerContainer|null $serverContainer Container used to reach the Talk app for the attributed path.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
	 */
	public function __construct(
		public readonly ?IConfig $config = null,
		public readonly ?IServerContainer $serverContainer = null,
	) {
	}//end __construct()
}//end class
