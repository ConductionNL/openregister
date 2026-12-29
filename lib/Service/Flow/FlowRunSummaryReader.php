<?php

/**
 * OpenRegister flow run summary reader
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use DateTime;
use DateTimeZone;
use OCA\OpenRegister\Db\FlowActivityWindow;
use OCA\OpenRegister\Db\FlowRun\FlowRunActivitySummary;
use OCA\OpenRegister\Db\FlowRunActivityInterface;
use OCA\OpenRegister\Db\FlowRunViewer;
use OCP\IGroupManager;
use OCP\IUserSession;
use Throwable;

/**
 * Per flow: the newest run and the number of runs since a moment, for the caller.
 *
 * The same read and the same scope as `GET /api/flow-runs/summary`, offered to
 * the flow list so a list page gets its "last run" and "runs this week" cells
 * in the list answer instead of a second, chained request. An administrator
 * counts every run; anyone else the runs they triggered plus the runs of the
 * flows they own; no session counts nothing.
 *
 * @spec openspec/changes/flow-list-carries-run-summary/specs/flow-run-summary/spec.md
 */
class FlowRunSummaryReader {
	/**
	 * The most flows one summary covers, as `GET /api/flow-runs/summary`.
	 */
	public const MAX_FLOWS = 200;

	/**
	 * Wire the reader.
	 *
	 * @param FlowRunActivityInterface $mapper        The run store's activity read.
	 * @param IUserSession             $userSession   Who is asking.
	 * @param IGroupManager            $groupManager  Whether they are an administrator.
	 * @param FlowCaller               $flowOwnership Which flows they own.
	 *
	 * @spec openspec/changes/flow-list-carries-run-summary/specs/flow-run-summary/spec.md
	 */
	public function __construct(
		private readonly FlowRunActivityInterface $mapper,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
		private readonly FlowCaller $flowOwnership,
	) {
	}//end __construct()

	/**
	 * Parse a `since` parameter as a UTC moment.
	 *
	 * @param mixed $raw The parameter.
	 *
	 * @return DateTime|null The moment, or null when absent, blank or unreadable.
	 *
	 * @spec openspec/changes/flow-list-carries-run-summary/specs/flow-run-summary/spec.md
	 */
	public function parseSince(mixed $raw): ?DateTime {
		if (is_string($raw) === false || trim($raw) === '') {
			return null;
		}

		try {
			// UTC before it is bound: the mapper formats the object's own wall
			// clock and the `created` column is UTC (see FlowRunController).
			return (new DateTime(trim($raw)))->setTimezone(new DateTimeZone('UTC'));
		} catch (Throwable) {
			return null;
		}
	}//end parseSince()

	/**
	 * Summarise the given flows' runs since a moment, scoped to the caller.
	 *
	 * @param list<string> $flowIds The flows, at most MAX_FLOWS are summarised.
	 * @param DateTime     $since   The moment the count starts at.
	 *
	 * @return array<string, array{lastRun: array<string, mixed>|null, runsSince: int}> Keyed by flow id; empty without a session.
	 *
	 * @spec openspec/changes/flow-list-carries-run-summary/specs/flow-run-summary/spec.md
	 */
	public function summarize(array $flowIds, DateTime $since): array {
		$ids = self::flowIdsOf(flowIds: $flowIds);
		if ($ids === []) {
			return [];
		}

		$viewer = $this->viewer();
		if ($viewer === null) {
			return [];
		}

		$summaries = new FlowRunActivitySummary(runs: $this->mapper);
		return $summaries->summarize(
			window: new FlowActivityWindow(flowIds: $ids, since: $since),
			viewer: $viewer
		);
	}//end summarize()

	/**
	 * The distinct non-empty flow ids, at most MAX_FLOWS of them, in the order given.
	 *
	 * @param array<int, mixed> $flowIds The flow ids asked for.
	 *
	 * @return list<string> The flow ids to summarise.
	 *
	 * @spec openspec/changes/flow-list-carries-run-summary/specs/flow-run-summary/spec.md
	 */
	private static function flowIdsOf(array $flowIds): array {
		$named = array_filter($flowIds, static fn ($id): bool => is_string($id) === true && $id !== '');
		return array_slice(array_values(array_unique($named)), 0, self::MAX_FLOWS);
	}//end flowIdsOf()

	/**
	 * Whom the summary is scoped to: nobody for an administrator, else the caller and the flows they own.
	 *
	 * Fails closed: no session means no summary rather than everybody's runs.
	 *
	 * @return FlowRunViewer|null The scope, or null when there is no session.
	 */
	private function viewer(): ?FlowRunViewer {
		$uid = $this->userSession->getUser()?->getUID();
		if ($uid === null || $uid === '') {
			return null;
		}

		if ($this->groupManager->isAdmin($uid) === true) {
			return new FlowRunViewer(requesterUid: null, ownedFlowIds: []);
		}

		return new FlowRunViewer(requesterUid: $uid, ownedFlowIds: $this->flowOwnership->idsOwnedByCaller());
	}//end viewer()
}//end class
