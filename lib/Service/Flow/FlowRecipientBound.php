<?php

/**
 * FlowRecipientBound: the cap on how many people one flow send may reach.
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

use OCA\OpenRegister\Kernel\Contracts\Notifications\MessageChannelsInterface;
use OCP\IAppConfig;
use RuntimeException;

/**
 * Refuses a send whose resolved recipients exceed the configured bound, before anything is sent.
 *
 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
 */
final class FlowRecipientBound {

	/**
	 * The collaborators.
	 *
	 * @param IAppConfig $appConfig Reads the configured bound.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * Refuse the step when its resolved recipients exceed the bound; nothing has been sent yet.
	 *
	 * The bound judges the resolved people, not the config entries. The
	 * refusal is a step failure naming the count and the bound, routed
	 * through the step's `onError` policy, with the report written first.
	 *
	 * @param FlowSend $send The send, its recipients resolved.
	 * @param \Closure $report Writes the step report before the refusal: fn (): array.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the recipients exceed the bound.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flow-sends-are-attributed-logged-and-bounded
	 */
	public function assert(FlowSend $send, \Closure $report): void {
		$bound = $this->recipientBound();
		if ($send->recipientCount() <= $bound) {
			return;
		}

		$report();
		throw new RuntimeException(
			sprintf(
				'The recipient list resolved to %d recipients, above the bound of %d; nothing was sent. Narrow the recipients, or raise "%s" in app config.',
				$send->recipientCount(),
				$bound,
				FlowMessagingService::CONFIG_RECIPIENT_BOUND
			)
		);
	}//end assert()

	/**
	 * The per-step recipient bound: app-config raisable, never below one.
	 *
	 * @return int The bound.
	 */
	private function recipientBound(): int {
		try {
			$configured = (int)$this->appConfig->getValueInt(
				MessageChannelsInterface::APP_ID,
				FlowMessagingService::CONFIG_RECIPIENT_BOUND,
				FlowMessagingService::DEFAULT_RECIPIENT_BOUND
			);
		} catch (\Throwable $e) {
			return FlowMessagingService::DEFAULT_RECIPIENT_BOUND;
		}

		return max(1, $configured);
	}//end recipientBound()
}//end class
