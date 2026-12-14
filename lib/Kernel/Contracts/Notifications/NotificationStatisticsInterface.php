<?php
/**
 * NotificationStatisticsInterface: what the notification history and queue hold, in numbers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Notifications
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Notifications;

use DateTime;

/**
 * Counts of dispatched notifications per status and of notifications waiting
 * in the queue, for the operations console.
 *
 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
 */
interface NotificationStatisticsInterface {

	/**
	 * The dispatches per status.
	 *
	 * @param DateTime|null $since Only dispatches at or after this moment.
	 *
	 * @return array<string, int> Status to count, for the statuses in use.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
	 */
	public function countByStatus(?DateTime $since = null): array;

	/**
	 * How many notifications are queued now.
	 *
	 * @return integer The number of queued rows.
	 *
	 * @spec openspec/specs/operations-console/spec.md
	 */
	public function queuedCount(): int;
}//end interface
