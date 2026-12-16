<?php
/**
 * NotificationStatistics: the notification history and queue counts behind one port.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Notifications
 * @package  OCA\OpenRegister\Notifications\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service;

use DateTime;
use OCA\OpenRegister\Kernel\Contracts\Notifications\NotificationStatisticsInterface;
use OCA\OpenRegister\Notifications\Db\NotificationHistoryMapperInterface;
use OCA\OpenRegister\Notifications\Db\QueuedNotificationMapperInterface;

/**
 * Asks the dispatch history for its counts per status and counts the queue's rows.
 *
 * @spec openspec/specs/operations-console/spec.md
 */
final class NotificationStatistics implements NotificationStatisticsInterface {

	/**
	 * Constructor.
	 *
	 * @param NotificationHistoryMapperInterface $history The notification dispatch history.
	 * @param QueuedNotificationMapperInterface  $queue   The notifications waiting to go out.
	 */
	public function __construct(
		private readonly NotificationHistoryMapperInterface $history,
		private readonly QueuedNotificationMapperInterface $queue,
	) {
	}//end __construct()

	/**
	 * The dispatches per status.
	 *
	 * @param DateTime|null $since Only dispatches at or after this moment.
	 *
	 * @return array<string, int> Status to count.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
	 */
	#[\Override]
	public function countByStatus(?DateTime $since=null): array {
		return $this->history->countByStatus(since: $since);
	}//end countByStatus()

	/**
	 * How many notifications are queued now.
	 *
	 * @return integer The number of queued rows.
	 *
	 * @spec openspec/specs/operations-console/spec.md
	 */
	#[\Override]
	public function queuedCount(): int {
		return count($this->queue->findAll());
	}//end queuedCount()
}//end class
