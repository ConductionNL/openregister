<?php

/**
 * The scheduler's view of one flow stored with a schedule trigger.
 *
 * Split out of FlowLocator, whose class complexity sat over the configured
 * threshold. The locator still decides which flows are offered; this class
 * only reads a flow row into the candidate shape the scheduler consumes.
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

/**
 * Reads a flow row into the scheduler's candidate shape.
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */
class FlowScheduleCandidate {

	/**
	 * The scheduler's view of one dispatchable flow.
	 *
	 * `since` is when the flow was last saved (its creation time when it was
	 * never updated), so the scheduler measures a never-fired flow's first
	 * occurrence from there.
	 *
	 * @param Flow $flow The flow.
	 *
	 * @return array{id: string, enabled: bool, trigger: string, cron: string, owner: string|null, since: string, timezone: string} The candidate.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	public function of(Flow $flow): array {
		return [
			'id' => (string)$flow->getUuid(),
			'enabled' => (bool)$flow->getEnabled(),
			'trigger' => (string)($flow->getTrigger() ?? ''),
			'cron' => (string)($flow->getCron() ?? ''),
			'owner' => $flow->getOwner(),
			'since' => $this->savedAt(flow: $flow),
			'timezone' => $this->scheduleTimezoneOf(flow: $flow),
		];
	}//end of()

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
