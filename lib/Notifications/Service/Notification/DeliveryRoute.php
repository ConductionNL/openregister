<?php

/**
 * The route a declarative delivery takes: its channels and the gates before them.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

/**
 * The channels the dispatcher delivers over and the gates a delivery
 * passes first (throttle, quiet hours and digest hold, preferences,
 * subscriptions). Built by the container.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final readonly class DeliveryRoute {
	/**
	 * Constructor.
	 *
	 * @param ChannelSet    $channels The nc-notification, email, Talk and activity channels.
	 * @param DispatchGates $gates    Throttle, quiet-hours / digest hold, preference and subscription gates.
	 */
	public function __construct(
		public ChannelSet $channels,
		public DispatchGates $gates,
	) {
	}//end __construct()
}//end class
