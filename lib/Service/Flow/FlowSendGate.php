<?php

/**
 * FlowSendGate: whether one recipient of a flow send may be reached now.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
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

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Kernel\Contracts\Notifications\MessageAudienceInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\MailOptOutInterface;

/**
 * The per-address opt-out refusal and the shared rate-limit budget, each recording its outcome on the send.
 *
 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
 */
final class FlowSendGate {

	/**
	 * Opt-out refusal code => the report bucket it lands in; any other code is an opt-out.
	 *
	 * @var array<string, string>
	 */
	private const REFUSAL_BUCKETS = [MailOptOutInterface::CODE_AUTHORITY_UNAVAILABLE => FlowMessagingService::BUCKET_AUTHORITY_UNAVAILABLE];

	/**
	 * The collaborators.
	 *
	 * @param MailOptOutInterface $optOut The opt-out authority.
	 * @param MessageAudienceInterface $audience The shared rate limiter.
	 */
	public function __construct(
		private readonly MailOptOutInterface $optOut,
		private readonly MessageAudienceInterface $audience,
	) {
	}//end __construct()

	/**
	 * Whether the opt-out authority refused an address; a refusal is recorded in its bucket.
	 *
	 * @param FlowSend $send    The send, its decisions asked.
	 * @param string   $address The address.
	 *
	 * @return bool True when the address must not be mailed.
	 *
	 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-the-send-email-flow-step-asks-integriq-before-it-mails-an-external-address-req-ero-001
	 */
	public function refused(FlowSend $send, string $address): bool {
		$decision = $this->optOut->decisionFor(decisions: $send->decisions, address: $address);
		if ($decision['send'] === true) {
			return false;
		}

		$send->add(bucket: (self::REFUSAL_BUCKETS[$decision['code']] ?? FlowMessagingService::BUCKET_OPTED_OUT), recipient: $address);
		return true;
	}//end refused()

	/**
	 * Take one send from the shared rate budget; a recipient over budget is recorded as rate-limited.
	 *
	 * @param FlowSend $send      The send.
	 * @param string   $recipient The user or address.
	 *
	 * @return bool True when the budget had room.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flow-sends-are-attributed-logged-and-bounded
	 */
	public function withinBudget(FlowSend $send, string $recipient): bool {
		if ($this->audience->tryConsume(ruleId: $send->stepName, recipient: $recipient) === true) {
			return true;
		}

		$send->add(bucket: 'rateLimited', recipient: $recipient);
		return false;
	}//end withinBudget()
}//end class
