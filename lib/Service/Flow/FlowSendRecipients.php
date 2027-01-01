<?php

/**
 * FlowSendRecipients: who a flow send reaches, per item.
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

use Psr\Log\LoggerInterface;

/**
 * Resolves each item's users and screened external addresses, and logs the entries that resolved to nobody.
 *
 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
 */
final class FlowSendRecipients {

	/**
	 * The collaborators.
	 *
	 * @param FlowRecipientAddresses $addresses The recipient and address resolver.
	 * @param LoggerInterface $logger Logs entries that resolved to nobody.
	 */
	public function __construct(
		private readonly FlowRecipientAddresses $addresses,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Resolve every item's recipients, post-expansion, before anything sends.
	 *
	 * An email step also accepts addresses, screened by the step's external
	 * recipient mode; every other channel reads an address as an unknown
	 * recipient, as it always did. The outcome buckets of an email step also
	 * hold the opt-out refusals.
	 *
	 * @param FlowSend $send The send.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-send-email-external-recipients/spec.md#requirement-a-send-email-step-reaches-an-address-only-as-far-as-the-step-allows
	 */
	public function resolve(FlowSend $send): void {
		$this->resolveItems(send: $send);
		$this->logUnknownRecipients(send: $send);
		if ($send->acceptsAddresses() === true) {
			$send->outcomes[FlowMessagingService::BUCKET_OPTED_OUT] = [];
			$send->outcomes[FlowMessagingService::BUCKET_AUTHORITY_UNAVAILABLE] = [];
		}
	}//end resolve()

	/**
	 * Resolve and screen each item's recipients into the send's per-item list.
	 *
	 * @param FlowSend $send The send.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-send-email-external-recipients/spec.md#requirement-a-send-email-step-reaches-an-address-only-as-far-as-the-step-allows
	 */
	private function resolveItems(FlowSend $send): void {
		foreach (array_keys($send->items) as $index) {
			$this->resolveItem(send: $send, index: $index);
		}
	}//end resolveItems()

	/**
	 * Resolve and screen one item's recipients into the send's per-item list.
	 *
	 * @param FlowSend   $send  The send.
	 * @param int|string $index The item's index in the send.
	 *
	 * @return void
	 */
	private function resolveItem(FlowSend $send, int|string $index): void {
		$json     = (array)($send->items[$index][FlowItems::JSON] ?? []);
		$resolved = $this->addresses->resolveAll(
			recipients: ($send->config['recipients'] ?? []),
			lookup: new RecipientLookup(json: $json, acceptAddresses: $send->acceptsAddresses())
		);
		$mode     = $this->addresses->externalRecipientMode(config: $send->config);
		$screened = $this->addresses->screenAddresses(
			addresses: $resolved['addresses'],
			policy: $this->addresses->policyFor(json: $json, mode: $mode)
		);
		$send->perItem[$index] = new FlowSendItem(json: $json, uids: $resolved['uids'], addresses: $screened['allowed']);
		$send->note(resolved: $resolved, screened: $screened);
	}//end resolveItem()

	/**
	 * Log the recipient entries that resolved to no user or group.
	 *
	 * @param FlowSend $send The send, its recipients resolved.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flow-sends-are-attributed-logged-and-bounded
	 */
	private function logUnknownRecipients(FlowSend $send): void {
		if ($send->unknown === []) {
			return;
		}

		$this->logger->info(
			sprintf(
				'[FlowMessagingService] %d recipient entries did not resolve to a user or group: %s',
				count($send->unknown),
				implode(', ', array_slice(array_keys($send->unknown), 0, FlowMessagingService::REPORT_SAMPLE))
			)
		);
	}//end logUnknownRecipients()
}//end class
