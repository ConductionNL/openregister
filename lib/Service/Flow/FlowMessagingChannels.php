<?php

/**
 * OpenRegister Flow Messaging Channels
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Kernel\Contracts\Notifications\MessageChannelsInterface;

/**
 * The channels a flow sends through: the Notifications messaging port (kill switches, in-app, email and Talk senders, templating).
 *
 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
 */
final readonly class FlowMessagingChannels {

	/**
	 * Bundle the collaborators.
	 *
	 * @param MessageChannelsInterface $messages The Notifications messaging port: kill switches, senders and templating.
	 */
	public function __construct(
		public MessageChannelsInterface $messages,
	) {
	}//end __construct()
}//end class
