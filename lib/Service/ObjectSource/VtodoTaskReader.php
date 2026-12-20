<?php

/**
 * The acting user's CalDAV VTODOs, read for the caldav-vtodo object source.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectSource
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/object-source-providers/tasks.md#task-5.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectSource;

use OCA\OpenRegister\Kernel\Contracts\Core\UserTaskListInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads VTODO task arrays for the acting user by status and page; a failed read is an empty list.
 *
 * @spec openspec/changes/object-source-providers/tasks.md#task-5.1
 */
final class VtodoTaskReader {

	/**
	 * The page size when the query names none.
	 *
	 * @var int
	 */
	public const DEFAULT_LIMIT = 200;

	/**
	 * How many tasks a filtered, searched or sorted read looks through: the
	 * filter runs in PHP, so it reads past the page before narrowing.
	 *
	 * @var int
	 */
	public const READ_CAP = 1000;

	/**
	 * Constructor.
	 *
	 * @param UserTaskListInterface $taskService The CalDAV VTODO read/list service.
	 * @param LoggerInterface       $logger      Logs a failed read.
	 */
	public function __construct(
		private readonly UserTaskListInterface $taskService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Read VTODO task arrays for the acting user, failing closed to an empty list.
	 *
	 * @param array<string, mixed> $query Query: `limit` (200), `offset` (0), `filters.status`.
	 *
	 * @return array<int, array<string, mixed>> The task arrays.
	 *
	 * @spec openspec/changes/object-source-providers/tasks.md#task-5.1
	 */
	public function read(array $query): array {
		try {
			return $this->page(statuses: $this->statusList(query: $query), query: $query);
		} catch (Throwable $e) {
			$this->logger->warning('[ObjectSource:caldav-vtodo] could not read VTODOs: ' . $e->getMessage());
			return [];
		}
	}//end read()

	/**
	 * One page of the tasks in the asked statuses.
	 *
	 * @param string[]             $statuses The statuses, empty for every status.
	 * @param array<string, mixed> $query    Query: `limit` (200) and `offset` (0).
	 *
	 * @return array<int, array<string, mixed>> The task arrays.
	 */
	private function page(array $statuses, array $query): array {
		$limit  = (int)($query['limit'] ?? self::DEFAULT_LIMIT);
		$offset = (int)($query['offset'] ?? 0);
		if (count($statuses) > 1) {
			return array_slice($this->withStatusIn(statuses: $statuses), $offset, $limit);
		}

		$result = $this->taskService->listUserTasks(status: ($statuses[0] ?? null), query: new ListQuery(limit: $limit, offset: $offset));
		return array_values($result['results']);
	}//end page()

	/**
	 * Every task (up to the read cap) whose status is in the list.
	 *
	 * A list of statuses cannot go to the single-status CalDAV read: read every
	 * task and keep the ones whose status is in the list.
	 *
	 * @param string[] $statuses The statuses.
	 *
	 * @return array<int, array<string, mixed>> The task arrays.
	 */
	private function withStatusIn(array $statuses): array {
		$result = $this->taskService->listUserTasks(status: null, query: new ListQuery(limit: self::READ_CAP, offset: 0));
		$lower  = array_map('strtolower', $statuses);
		$kept   = array_filter(
			$result['results'],
			static fn (array $task): bool => in_array(strtolower((string)($task['status'] ?? '')), $lower, true)
		);

		return array_values($kept);
	}//end withStatusIn()

	/**
	 * The statuses the query asks for, as sent: one for `status=x`, several for `status[]=x&status[]=y`.
	 *
	 * @param array<string, mixed> $query The findAll() query.
	 *
	 * @return string[] The statuses, empty for every status.
	 */
	private function statusList(array $query): array {
		$wanted   = ($query['filters']['status'] ?? null);
		$statuses = [];
		if (is_array($wanted) === false) {
			$wanted = [$wanted];
		}

		foreach ($wanted as $status) {
			if (is_string($status) === true && trim($status) !== '') {
				$statuses[] = trim($status);
			}
		}

		return array_values(array_unique($statuses));
	}//end statusList()
}//end class
