<?php

/**
 * Resolves the account a flow message is sent on behalf of, and asks the opt-out authority about its addresses.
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
 * @spec openspec/specs/flow-messaging-nodes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Kernel\Contracts\Notifications\MailOptOutInterface;
use OCA\OpenRegister\Notifications\Service\Notification\OptOutQuestion;
use RuntimeException;

/**
 * Resolves the account a flow message is sent on behalf of, and asks the opt-out authority about its addresses.
 *
 * @spec openspec/specs/flow-messaging-nodes/spec.md
 */
class FlowSendActor
{
	/**
	 * Constructor.
	 *
	 * @param FlowMessagingRecipients $recipients Audience and user lookups.
	 * @param MailOptOutInterface     $optOut     The opt-out authority.
	 */
	public function __construct(
		private readonly FlowMessagingRecipients $recipients,
		private readonly MailOptOutInterface $optOut,
	)
	{
	}//end __construct()

	/**
	 * The acting user the run executes as — never a system identity.
	 *
	 * A run without a resolvable acting user FAILS the step rather than
	 * sending anonymously: the fallback would be an anonymous messenger
	 * created by an edge case. The failure names the missing actor.
	 *
	 * @param array $context The run context.
	 *
	 * @return string The acting user's uid.
	 *
	 * @throws RuntimeException When no enabled acting user resolves.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flow-sends-are-attributed-logged-and-bounded
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md
	 */
	public function resolveActingUser(array $context): string {
		$uid = ($context[FlowRunServiceInterface::RUN_AS_CONTEXT_KEY] ?? null);
		if (is_string($uid) === false || trim($uid) === '') {
			throw new RuntimeException(
				'This flow run has no acting identity (runAs); a message must have a sender, so nothing was sent.'
			);
		}

		$uid = trim($uid);
		$this->assertEnabledAccount(uid: $uid);
		return $uid;
	}//end resolveActingUser()

	/**
	 * Refuse an acting identity that is no user account, or a disabled one.
	 *
	 * @param string $uid The acting identity, trimmed.
	 *
	 * @return void
	 *
	 * @throws RuntimeException Naming the identity.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flow-sends-are-attributed-logged-and-bounded
	 */
	private function assertEnabledAccount(string $uid): void {
		$user = $this->recipients->userManager->get($uid);
		if ($user === null) {
			throw new RuntimeException(
				sprintf('This flow run\'s acting identity "%s" (runAs) is not a user account; nothing was sent.', $uid)
			);
		}

		if ($user->isEnabled() === false) {
			throw new RuntimeException(
				sprintf('This flow run\'s acting identity "%s" (runAs) is a disabled account; nothing was sent on their behalf.', $uid)
			);
		}
	}//end assertEnabledAccount()

	/**
	 * Ask the opt-out authority about every external address, once for the whole step.
	 *
	 * @param FlowSend $send The send, its recipients resolved.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-the-send-email-flow-step-asks-integriq-before-it-mails-an-external-address-req-ero-001
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md
	 */
	public function askOptOut(FlowSend $send): void {
		$runId = (string)($this->scalarContext(context: $send->context)[FlowRunContextInterface::CONTEXT_RUN] ?? '');
		$send->decisions = $this->optOut->askQuestion(
			question: new OptOutQuestion(
				channel: 'email',
				category: (string)($this->scalarContext(context: $send->config)['messageCategory'] ?? ''),
				addresses: array_map('strval', array_keys($send->distinctAddresses)),
				correlationId: 'openregister-flow:' . $runId . ':' . $send->stepName
			)
		);
	}//end askOptOut()

	/**
	 * The context's scalar values, for template interpolation. The node
	 * context carries handles (the guard, the report); the dialect evaluator
	 * only ever renders scalars, and handing it the full context would put
	 * objects where it expects values.
	 *
	 * @param array $context The run context.
	 *
	 * @return array<string, mixed> The scalar entries only.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md
	 */
	public function scalarContext(array $context): array {
		return array_filter($context, static fn (mixed $value): bool => is_scalar($value) === true);
	}//end scalarContext()
}//end class
