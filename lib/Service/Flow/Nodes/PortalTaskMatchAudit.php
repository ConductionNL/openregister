<?php

/**
 * PortalTaskMatchAudit
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-portal-task/spec.md#requirement-the-matched-party-comes-from-the-case-and-is-frozen-at-creation
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Kernel\Contracts\Value\TaskAuditEntry;

/**
 * The audit entry that records which party a portal task was matched to.
 *
 * @spec openspec/specs/flow-portal-task/spec.md#requirement-the-matched-party-comes-from-the-case-and-is-frozen-at-creation
 */
final class PortalTaskMatchAudit {

	/**
	 * Constructor.
	 *
	 * @param PortalTaskRound $round The round, with its party reference set.
	 * @param string|null     $actor The run's acting identity.
	 */
	public function __construct(
		private readonly PortalTaskRound $round,
		private readonly ?string $actor,
	) {
	}//end __construct()

	/**
	 * The entry for a task whose party was matched from the case.
	 *
	 * @param Task                                   $task  The created task.
	 * @param array{role: string, caseUuid: string} $match The party role that was matched, and the case it was matched on.
	 *
	 * @return TaskAuditEntry
	 *
	 * @spec openspec/specs/flow-portal-task/spec.md#requirement-the-matched-party-comes-from-the-case-and-is-frozen-at-creation
	 */
	public function entry(Task $task, array $match): TaskAuditEntry {
		$reason = sprintf(
			"Matched party role '%s' on case '%s' to '%s' (cycle %d).",
			$match['role'],
			$match['caseUuid'],
			$this->round->partyReference(),
			$this->round->cycle()
		);

		return new TaskAuditEntry(uuid: (string)$task->getUuid(), action: 'match', actor: $this->actor, reason: $reason);
	}//end entry()
}//end class
