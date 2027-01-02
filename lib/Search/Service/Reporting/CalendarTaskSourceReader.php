<?php

/**
 * CalendarTaskSourceReader: the caller's own CalDAV tasks linked to one register and schema, as report rows.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/report-task-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-read-the-nextcloud-task-store-as-a-data-source
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use OCA\OpenRegister\Exception\RegisterNotFoundException;
use OCA\OpenRegister\Exception\SchemaNotInRegisterException;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaLookupInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\UserTaskListInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\TaskSourceReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\TaskSourceScope;

/**
 * Reads the tasks through the user task list, which walks only the calendars of the logged-in
 * user. A task in a calendar the caller cannot read is therefore never a row. The register and
 * schema are resolved through the schema lookup contract; a pair that does not resolve gives no
 * rows. Every read walks the caller's whole task list, once per tasks section.
 *
 * @spec openspec/changes/report-task-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-read-the-nextcloud-task-store-as-a-data-source
 */
class CalendarTaskSourceReader implements TaskSourceReaderInterface {

	/**
	 * Constructor.
	 *
	 * @param SchemaLookupInterface      $schemas  Resolves the register and schema refs to their ids.
	 * @param UserTaskListInterface|null $taskList The caller's task list; null without a task store.
	 */
	public function __construct(
		private readonly SchemaLookupInterface $schemas,
		private readonly ?UserTaskListInterface $taskList = null,
	) {
	}//end __construct()

	/**
	 * Whether a task list is wired, which needs Nextcloud's CalDAV backend.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/report-task-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-read-the-nextcloud-task-store-as-a-data-source
	 */
	#[\Override]
	public function isAvailable(): bool {
		return $this->taskList !== null;
	}//end isAvailable()

	/**
	 * The caller's tasks linked to objects of the scope's register and schema, at most $limit of them.
	 *
	 * @param TaskSourceScope $scope The register and schema.
	 * @param int             $limit The most rows to return.
	 *
	 * @return list<array{object: string, status: string, summary: string, due: string, completed: string, created: string}>
	 *
	 * @spec openspec/changes/report-task-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-read-the-nextcloud-task-store-as-a-data-source
	 */
	#[\Override]
	public function rows(TaskSourceScope $scope, int $limit): array {
		$ids = $this->ids(scope: $scope);
		if ($this->taskList === null || $ids === null) {
			return [];
		}

		$linked = array_filter($this->allTasks(), fn (mixed $task): bool => $this->linkedTo(task: $task, ids: $ids));

		return array_map(self::row(...), array_slice(array_values($linked), 0, max(0, $limit)));
	}//end rows()

	/**
	 * Every task of the caller's calendars.
	 *
	 * @return array<int, mixed>
	 */
	private function allTasks(): array {
		return ($this->taskList?->listUserTasks(status: null, query: new ListQuery(limit: ListQuery::UNBOUNDED))['results'] ?? []);
	}//end allTasks()

	/**
	 * The register and schema ids of the scope, or null when the pair does not resolve.
	 *
	 * @param TaskSourceScope $scope The register and schema refs.
	 *
	 * @return array{0: int, 1: int}|null
	 */
	private function ids(TaskSourceScope $scope): ?array {
		try {
			$pair = $this->schemas->resolvePair(registerRef: $scope->register, schemaRef: $scope->schema);
		} catch (RegisterNotFoundException | SchemaNotInRegisterException) {
			return null;
		}

		return [(int)$pair['register']->getId(), (int)$pair['schema']->getId()];
	}//end ids()

	/**
	 * Whether a task names an object of the register and schema.
	 *
	 * @param mixed                  $task One task of the list.
	 * @param array{0: int, 1: int} $ids  The register and schema ids.
	 *
	 * @return bool
	 */
	private function linkedTo(mixed $task, array $ids): bool {
		return is_array($task) === true
			&& self::text(value: ($task['objectUuid'] ?? null)) !== ''
			&& [(int)($task['registerId'] ?? 0), (int)($task['schemaId'] ?? 0)] === $ids;
	}//end linkedTo()

	/**
	 * The report row of one task.
	 *
	 * @param array<string, mixed> $task The task.
	 *
	 * @return array{object: string, status: string, summary: string, due: string, completed: string, created: string}
	 */
	private static function row(array $task): array {
		return [
			'object' => self::text(value: ($task['objectUuid'] ?? null)),
			'status' => self::text(value: ($task['status'] ?? null)),
			'summary' => self::text(value: ($task['summary'] ?? null)),
			'due' => self::text(value: ($task['due'] ?? null)),
			'completed' => self::text(value: ($task['completed'] ?? null)),
			'created' => self::text(value: ($task['created'] ?? null)),
		];
	}//end row()

	/**
	 * A scalar as text, anything else as the empty string.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private static function text(mixed $value): string {
		if (is_scalar($value) === false) {
			return '';
		}

		return trim((string)$value);
	}//end text()
}//end class
