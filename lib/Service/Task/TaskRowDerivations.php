<?php

/**
 * The derived, never-stored parts of an inbox row that read a clock or a store.
 *
 * The due fields come from the ONE overdue derivation (a pure function of a
 * task and a clock); the delivery rows of an external task come from the
 * optional delivery store, read best effort.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-overdue-is-derived-and-must-not-be-stored
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

use OCA\OpenRegister\Db\PortalTaskDelivery;
use OCA\OpenRegister\Kernel\Contracts\TaskInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Due fields, the clock and delivery state for {@see TaskInboxService}.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-overdue-is-derived-and-must-not-be-stored
 *
 * @SuppressWarnings(PHPMD.StaticAccess) PortalTaskDelivery::summarise is a
 * stateless fold over rows; an instance to call it would be a second copy.
 * (Moved here from TaskInboxService together with the call.)
 */
final class TaskRowDerivations {

	/**
	 * The ONE overdue derivation: a pure function of a task and a clock, so it is built here, not injected.
	 *
	 * @var TaskTemporalProjection
	 */
	private readonly TaskTemporalProjection $temporal;

	/**
	 * Constructor.
	 *
	 * @param TaskInboxSubjectSources $subjects Holds the optional delivery store.
	 * @param LoggerInterface         $logger   Failure reporting.
	 */
	public function __construct(
		private readonly TaskInboxSubjectSources $subjects,
		private readonly LoggerInterface $logger,
	) {
		$this->temporal = new TaskTemporalProjection();
	}//end __construct()

	/**
	 * The clock instant a listing derives its rows at.
	 *
	 * @return \DateTimeInterface Now.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-overdue-is-derived-and-must-not-be-stored
	 */
	public function now(): \DateTimeInterface {
		return $this->temporal->now();
	}//end now()

	/**
	 * The due fields of a row. Derived, never stored: the projection is
	 * attached to the ROW, and the row alone.
	 *
	 * @param TaskInterface $task    The task.
	 * @param InboxListing  $listing The listing, whose clock instant the fields are derived at.
	 *
	 * @return array{overdue: mixed, daysUntilDue: mixed, daysOverdue: mixed} The fields.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-overdue-is-derived-and-must-not-be-stored
	 */
	public function dueFields(TaskInterface $task, InboxListing $listing): array {
		$projection = $this->temporal->project(task: $task, now: $listing->now);

		return [
			'overdue' => $projection['overdue'],
			'daysUntilDue' => $projection['daysUntilDue'],
			'daysOverdue' => $projection['daysOverdue'],
		];
	}//end dueFields()

	/**
	 * The portal delivery state of an external task.
	 *
	 * `not-recorded` when no request row can be read (the outage case the
	 * spec wants visible), otherwise the summary of the delivery rows.
	 *
	 * @param TaskInterface $task The external task.
	 *
	 * @return array<string, mixed> {state, channels, requestedAt, deliveredAt}.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-external-performer-type-is-portal-scoped-and-never-pooled
	 */
	public function deliveryState(TaskInterface $task): array {
		$rows = $this->deliveryRows(task: $task);
		if ($rows === null) {
			return [
				'state' => PortalTaskDelivery::STATE_NOT_RECORDED,
				'channels' => [],
				'requestedAt' => null,
				'deliveredAt' => null,
			];
		}

		return PortalTaskDelivery::summarise(rows: $rows);
	}//end deliveryState()

	/**
	 * The task's recorded delivery rows, or null when there is no delivery store or they cannot be read.
	 *
	 * @param TaskInterface $task The task.
	 *
	 * @return array|null The rows, or null (after logging why, when the read failed).
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-external-performer-type-is-portal-scoped-and-never-pooled
	 */
	private function deliveryRows(TaskInterface $task): ?array {
		if ($this->subjects->deliveries === null) {
			return null;
		}

		try {
			return $this->subjects->deliveries->findForTask(taskUuid: (string)$task->getUuid());
		} catch (Throwable $failure) {
			$this->logger->debug(
				'[TaskInboxService] Could not read delivery state: ' . $failure->getMessage(),
				['task' => $task->getUuid()]
			);

			return null;
		}
	}//end deliveryRows()
}//end class
