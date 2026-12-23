<?php

/**
 * AwaitSignalRequest
 *
 * This file is part of the OpenRegister app for Nextcloud.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

namespace OCA\OpenRegister\Service\Flow\Nodes;

use DateTime;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeResumeState;
use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;
use OCA\OpenRegister\Service\Flow\FlowValueTemplate;

/**
 * The waiting side of AwaitSignalNode: whether the decision has arrived, the
 * request it records in its resume slot (question, assignee, since when,
 * business key) and when it re-asks.
 *
 * @category Service
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-run-suspended-on-an-external-signal-must-be-reachable
 */
final class AwaitSignalRequest {
	/**
	 * Minutes between heartbeats when the flow does not choose.
	 *
	 * Short enough that a lost signal is an inconvenience rather than an
	 * outage, long enough that a fortnight-long approval costs a few thousand
	 * no-op wake-ups rather than a few hundred thousand. The stock system cron
	 * runs every five minutes, so anything below that buys nothing at all.
	 *
	 * @var int
	 */
	private const DEFAULT_HEARTBEAT_MINUTES = 15;

	/**
	 * The floor a configured heartbeat is clamped to.
	 *
	 * Below the cron period the extra wake-ups cannot happen, so a flow asking
	 * for one every thirty seconds would get the same behaviour as five minutes
	 * while looking like it got what it asked for.
	 *
	 * @var int
	 */
	private const MIN_HEARTBEAT_MINUTES = 5;

	/**
	 * Note what is being waited for, so a paused run explains itself.
	 *
	 * Written to this node's resume slot, which means it survives the
	 * suspension and is scoped to this node — two await steps in one flow keep
	 * their own questions rather than overwriting each other's.
	 *
	 * Only on the FIRST pass. A heartbeat that wakes, finds no answer and
	 * suspends again must not restamp `askedAt`, or the record of how long
	 * somebody has been waiting resets every quarter of an hour — and "waiting
	 * 15 minutes" is exactly the reading that would stop anyone chasing it.
	 *
	 * @param NodeInvocation $step The step configuration, the run metadata and
	 *                             the input items, for correlation-key resolution.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-run-suspended-on-an-external-signal-must-be-reachable
	 */
	public function recordOn(NodeInvocation $step): void {
		$resume = ($step->context[FlowNodeResumeState::CONTEXT_KEY] ?? null);
		if ($resume instanceof FlowNodeResumeState === false) {
			return;
		}

		if ($resume->has(key: 'askedAt') === true) {
			return;
		}

		$resume->merge(values: $this->request(config: $step->config, items: $step->items));
	}//end recordOn()


	/**
	 * What is asked, of whom, since when and under which business key.
	 *
	 * @param array $config The step configuration.
	 * @param array $items  The input items, for correlation-key resolution.
	 *
	 * @return array{askedAt: string, question: string, assignee: string, correlationKey: string} The request.
	 */
	private function request(array $config, array $items): array {
		return [
			'askedAt' => (new DateTime())->format('c'),
			'question' => trim((string)($config['question'] ?? '')),
			'assignee' => trim((string)($config['assignee'] ?? '')),
			'correlationKey' => $this->resolvedCorrelationKey(config: $config, items: $items),
		];
	}//end request()


	/**
	 * The business key this suspension can be addressed by, resolved once.
	 *
	 * Resolved from the step's config against the first item at SUSPENSION
	 * time and stamped into the resume slot, from where the run service
	 * copies it onto the run's indexed `correlation_key` column
	 * (flow-approval-consolidation design D-7). Empty when the step declares
	 * none: the run then keeps run-uuid addressing only, and behaves exactly
	 * as before this capability existed.
	 *
	 * @param array $config The step configuration.
	 * @param array $items The input items.
	 *
	 * @return string The resolved key, or the empty string.
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-the-signal-node-keeps-machine-to-machine-work-and-gains-a-correlation-key
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowValueTemplate is the flow
	 * engine's stateless value renderer; a factory would add a dependency to
	 * say the same thing.
	 */
	private function resolvedCorrelationKey(array $config, array $items): string {
		$declared = trim((string)($config['correlationKey'] ?? ''));
		if ($declared === '') {
			return '';
		}

		return trim((string)FlowValueTemplate::render(value: $declared, json: self::representative(items: $items)));
	}//end resolvedCorrelationKey()


	/**
	 * The payload of the first array item, which a correlation key is rendered against.
	 *
	 * An engine item wraps its payload under the json envelope; a bare array
	 * is tolerated too. Empty when there is no array item or its payload is no array.
	 *
	 * @param array $items The input items.
	 *
	 * @return array The payload.
	 */
	private static function representative(array $items): array {
		$payload = [];
		foreach ($items as $item) {
			if (is_array($item) === true) {
				$payload = ($item[FlowItems::JSON] ?? $item);
				break;
			}
		}

		if (is_array($payload) === false) {
			return [];
		}

		return $payload;
	}//end representative()


	/**
	 * When to wake up and re-ask, absent an answer.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return DateTime The next heartbeat.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-run-suspended-on-an-external-signal-must-be-reachable
	 */
	public function heartbeatAt(array $config): DateTime {
		$minutes = (int)($config['heartbeatMinutes'] ?? self::DEFAULT_HEARTBEAT_MINUTES);
		if ($minutes < self::MIN_HEARTBEAT_MINUTES) {
			$minutes = self::MIN_HEARTBEAT_MINUTES;
		}

		return (new DateTime())->modify('+' . $minutes . ' minutes');
	}//end heartbeatAt()

	/**
	 * The decision this node is waiting for, if it has arrived.
	 *
	 * Null covers three cases that must all mean "keep waiting": no signal at
	 * all, a signal that is not a value bag, and a signal carrying no
	 * `decision`. The last is the one worth being deliberate about — a resume
	 * posted with an empty body is a nudge, and treating it as an answer would
	 * let a stray click approve something.
	 *
	 * @param array $context Run-level metadata.
	 *
	 * @return array<string, mixed>|null The decision payload, or null while unanswered.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-run-suspended-on-an-external-signal-must-be-reachable
	 */
	public function decisionFrom(array $context): ?array {
		$signal = ($context[FlowRunServiceInterface::SIGNAL_CONTEXT_KEY] ?? null);
		if (is_array($signal) === false) {
			return null;
		}

		if (trim((string)($signal['decision'] ?? '')) === '') {
			return null;
		}

		return $signal;
	}//end decisionFrom()
}//end class
