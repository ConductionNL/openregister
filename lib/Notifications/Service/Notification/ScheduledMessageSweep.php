<?php

/**
 * One pass over the scheduled messages: claim what is due, send it once,
 * record what happened.
 *
 * @category Service
 * @package  OCA\OpenRegister\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-the-scheduled-sweep-is-bounded-and-sends-once
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

use OCA\OpenRegister\Kernel\Contracts\Notifications\ScheduledMessageDeliveryInterface;
use Throwable;

/**
 * The sweep. Every decision is ScheduledMessagePolicy's; this only applies
 * them in order: the policy says whether a row may be claimed, the store
 * performs the claim as a compare-and-set, and only a won claim is sent. A
 * lost claim is another worker's message and is left alone.
 *
 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-the-scheduled-sweep-is-bounded-and-sends-once
 */
class ScheduledMessageSweep {

	/**
	 * The rules. It holds no state, so the sweep builds it itself, as ScheduledMessageScheduler does.
	 *
	 * @var ScheduledMessagePolicy
	 */
	private readonly ScheduledMessagePolicy $policy;

	/**
	 * Constructor.
	 *
	 * @param ScheduledMessageStoreInterface    $store    The stored messages.
	 * @param ScheduledMessageDeliveryInterface $delivery Sends a claimed message through its source.
	 * @param ScheduledMessageAudit|null        $audit    Writes the send and fail entries on the bound object.
	 */
	public function __construct(
		private readonly ScheduledMessageStoreInterface $store,
		private readonly ScheduledMessageDeliveryInterface $delivery,
		private readonly ?ScheduledMessageAudit $audit = null,
	) {
		$this->policy = new ScheduledMessagePolicy();
	}//end __construct()

	/**
	 * Run one bounded pass.
	 *
	 * @param ClaimAttempt $attempt This worker and the moment it runs.
	 *
	 * @return array{sent:int,failed:int,skipped:int} What the pass did.
	 *
	 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-the-scheduled-sweep-is-bounded-and-sends-once
	 */
	public function run(ClaimAttempt $attempt): array {
		$tally = ['sent' => 0, 'failed' => 0, 'skipped' => 0];
		foreach ($this->store->open(limit: ScheduledMessagePolicy::SWEEP_LIMIT) as $message) {
			$outcome = $this->handle(message: $message, attempt: $attempt);
			$tally[$outcome]++;
		}

		return $tally;
	}//end run()

	/**
	 * Claim one row and, when the claim is won, send it.
	 *
	 * @param array<string, mixed> $message The row.
	 * @param ClaimAttempt         $attempt This worker and now.
	 *
	 * @return string `sent`, `failed` or `skipped`.
	 */
	private function handle(array $message, ClaimAttempt $attempt): string {
		if ($this->policy->isClaimable(message: $message, now: $attempt->at) === false) {
			return 'skipped';
		}

		$claim = $this->policy->claim(message: $message, attempt: $attempt);
		if ($this->store->compareAndSet(expect: $claim['expect'], set: $claim['set']) === false) {
			return 'skipped';
		}

		return $this->send(message: array_merge($message, $claim['set']));
	}//end handle()

	/**
	 * Send a claimed row and record the outcome.
	 *
	 * @param array<string, mixed> $message The row as claimed.
	 *
	 * @return string `sent` or `failed`.
	 */
	private function send(array $message): string {
		$id     = (string)$message['id'];
		$result = $this->attempt(message: $message);

		if (($result['status'] ?? null) === 'sent') {
			// The channel's own Message-ID (minted at dispatch, e-mail) wins over one stored with the message.
			$fields = $this->policy->afterSuccess(messageId: (string)($result['messageId'] ?? ($message['messageId'] ?? '')));
			$this->store->record(id: $id, fields: $fields + ['response' => ($result['response'] ?? null)]);
			$this->audit?->sent(message: array_merge($message, $fields));
			return 'sent';
		}

		$fields = $this->policy->afterFailure(message: $message, error: (string)($result['cause'] ?? 'not sent'));
		$this->store->record(id: $id, fields: $fields);
		$this->audit?->failed(message: $message, outcome: $fields);

		return 'failed';
	}//end send()

	/**
	 * Deliver one message; a dispatch that throws counts as unavailable.
	 *
	 * @param array<string, mixed> $message The due message.
	 *
	 * @return array<string, mixed> The delivery's result.
	 */
	private function attempt(array $message): array {
		try {
			return $this->delivery->deliver(message: $message);
		} catch (Throwable $e) {
			return ['unavailable' => true, 'cause' => 'dispatch failed'];
		}
	}//end attempt()
}//end class
