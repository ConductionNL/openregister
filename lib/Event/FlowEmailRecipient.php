<?php

/**
 * Who one sent flow email went to.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Event
 * @package  OCA\OpenRegister\Event
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-send-email-external-recipients/spec.md#requirement-every-sent-email-is-announced-to-listeners
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Event;

/**
 * The recipient of one sent flow email and the kind of channel that reached it.
 *
 * @spec openspec/specs/flow-send-email-external-recipients/spec.md#requirement-every-sent-email-is-announced-to-listeners
 */
final readonly class FlowEmailRecipient {
	/**
	 * Constructor.
	 *
	 * @param string $recipient   Who the email went to: an address for an external recipient, a uid for a user.
	 * @param string $channelKind Whether the recipient was a Nextcloud user or an external address.
	 */
	public function __construct(
		public string $recipient,
		public string $channelKind,
	) {
	}//end __construct()
}//end class
