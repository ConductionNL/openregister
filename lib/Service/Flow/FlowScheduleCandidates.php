<?php

/**
 * The flows that run on a cron schedule, as the scheduler sees them.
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
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerScheduleNode;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Lists the dispatchable flows that carry a schedule trigger, with their cron and timezone.
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */
final class FlowScheduleCandidates {

	/**
	 * Constructor.
	 *
	 * @param FlowLocatorStores $stores Reads the flows stored with a schedule trigger.
	 * @param LoggerInterface   $logger Says why a listing or a flow was skipped.
	 */
	public function __construct(
		private readonly FlowLocatorStores $stores,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The flows that run on a cron schedule.
	 *
	 * `since` is when the flow was last saved (its creation time when it was
	 * never updated), so the scheduler measures a never-fired flow's first
	 * occurrence from there.
	 *
	 * @return array<int, array{id: string, enabled: bool, trigger: string, cron: string, owner: string|null, since: string, timezone: string}> The candidate flows.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	public function list(): array {
		$candidates = [];
		foreach ($this->findScheduled() as $flow) {
			if ($flow->canDispatch() === false) {
				$this->warnNotDispatched(flow: $flow);
				continue;
			}

			$candidates[] = $this->scheduleCandidate(flow: $flow);
		}

		return $candidates;
	}//end list()

	/**
	 * The flows stored with a schedule trigger, or none when they cannot be listed.
	 *
	 * @return array<int, Flow> The flows.
	 */
	private function findScheduled(): array {
		try {
			return $this->stores->mapper->findScheduled();
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[FlowLocator] Could not list scheduled flows: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return [];
		}
	}//end findScheduled()

	/**
	 * Say why a scheduled flow is not dispatched.
	 *
	 * @param Flow $flow The flow that cannot dispatch.
	 *
	 * @return void
	 */
	private function warnNotDispatched(Flow $flow): void {
		$this->logger->warning(
			message: '[FlowLocator] Scheduled flow "' . $flow->getUuid()
				. '" was not dispatched: it is disabled, or its definition has no owner and is therefore '
				. 'an orphan that cannot be listed, found or edited either. This is not the identity '
				. 'check — whose rights a run uses comes from the schedule trigger node\'s runAs.',
			context: ['file' => __FILE__, 'line' => __LINE__, 'flow' => $flow->getUuid()]
		);
	}//end warnNotDispatched()

	/**
	 * The scheduler's view of one dispatchable flow.
	 *
	 * @param Flow $flow The flow.
	 *
	 * @return array{id: string, enabled: bool, trigger: string, cron: string, owner: string|null, since: string, timezone: string} The candidate.
	 */
	private function scheduleCandidate(Flow $flow): array {
		return [
			'id' => (string)$flow->getUuid(),
			'enabled' => (bool)$flow->getEnabled(),
			'trigger' => (string)($flow->getTrigger() ?? ''),
			'cron' => (string)($flow->getCron() ?? ''),
			'owner' => $flow->getOwner(),
			'since' => $this->savedAt(flow: $flow),
			'timezone' => $this->scheduleTimezoneOf(flow: $flow),
		];
	}//end scheduleCandidate()

	/**
	 * The timezone the flow's schedule trigger reads its cron in, or ''.
	 *
	 * Read from the first schedule trigger node that names one. The cron
	 * itself is the flow's `cron` column; the timezone has no column and
	 * lives only in the node's config.
	 *
	 * @param Flow $flow The flow.
	 *
	 * @return string The timezone identifier, or '' for the server's timezone.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-trigger-is-a-node-and-a-flow-may-carry-several
	 */
	private function scheduleTimezoneOf(Flow $flow): string {
		$nodes = $flow->getNodes();
		if (is_array($nodes) === false) {
			return '';
		}

		foreach ($nodes as $node) {
			$timezone = $this->scheduleNodeTimezone(node: $node);
			if ($timezone !== '') {
				return $timezone;
			}
		}

		return '';
	}//end scheduleTimezoneOf()

	/**
	 * The timezone one node names, when it is a schedule trigger node, or ''.
	 *
	 * @param mixed $node One entry of the flow's nodes.
	 *
	 * @return string The trimmed timezone identifier, or ''.
	 */
	private function scheduleNodeTimezone(mixed $node): string {
		if (is_array($node) === false || (string)($node['type'] ?? '') !== 'openregister.trigger-schedule') {
			return '';
		}

		$config = $node['config'] ?? [];
		if (is_array($config) === false) {
			return '';
		}

		return trim((string)($config[TriggerScheduleNode::CONFIG_TIMEZONE] ?? ''));
	}//end scheduleNodeTimezone()

	/**
	 * When a flow was last saved, as an ATOM timestamp, or the empty string.
	 *
	 * @param Flow $flow The flow.
	 *
	 * @return string The timestamp.
	 */
	private function savedAt(Flow $flow): string {
		$saved = ($flow->getUpdated() ?? $flow->getCreated());
		if ($saved === null) {
			return '';
		}

		return $saved->format(DATE_ATOM);
	}//end savedAt()
}//end class
