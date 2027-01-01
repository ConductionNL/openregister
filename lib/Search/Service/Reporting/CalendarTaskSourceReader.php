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

use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\UserTaskListInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\TaskSourceReaderInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;

/**
 * Reads the tasks through the user task list, which walks only the calendars of the logged-in
 * user. A task in a calendar the caller cannot read is therefore never a row. The register and
 * schema may be given as id or slug; a slug is resolved with the caller's rights, and one that does not exist gives no rows.
 *
 * @spec openspec/changes/report-task-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-read-the-nextcloud-task-store-as-a-data-source
 */
class CalendarTaskSourceReader implements TaskSourceReaderInterface {

	/**
	 * Constructor.
	 *
	 * @param RegisterMapper             $registers Resolves a register slug to its id.
	 * @param SchemaMapper               $schemas   Resolves a schema slug to its id.
	 * @param UserTaskListInterface|null $taskList  The caller's task list; null without a task store.
	 */
	public function __construct(
		private readonly RegisterMapper $registers,
		private readonly SchemaMapper $schemas,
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
	 * The caller's tasks linked to objects of the register and schema, at most $limit of them.
	 *
	 * @param string $register The register id or slug.
	 * @param string $schema   The schema id or slug.
	 * @param int    $limit    The most rows to return.
	 *
	 * @return list<array{object: string, status: string, summary: string, due: string, completed: string, created: string}>
	 *
	 * @spec openspec/changes/report-task-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-read-the-nextcloud-task-store-as-a-data-source
	 */
	#[\Override]
	public function rows(string $register, string $schema, int $limit): array {
		$registerId = $this->registerId(register: $register);
		$schemaId   = $this->schemaId(schema: $schema);
		if ($this->taskList === null || $registerId === null || $schemaId === null) {
			return [];
		}

		$rows = [];
		foreach ($this->taskList->listUserTasks(status: null, query: new ListQuery(limit: ListQuery::UNBOUNDED))['results'] as $task) {
			if (count($rows) >= $limit) {
				break;
			}

			if ($this->linkedTo(task: $task, registerId: $registerId, schemaId: $schemaId) === true) {
				$rows[] = self::row(task: $task);
			}
		}

		return $rows;
	}//end rows()

	/**
	 * Whether a task names an object of the register and schema.
	 *
	 * @param mixed $task       One task of the list.
	 * @param int   $registerId The register id.
	 * @param int   $schemaId   The schema id.
	 *
	 * @return bool
	 */
	private function linkedTo(mixed $task, int $registerId, int $schemaId): bool {
		return is_array($task) === true
			&& self::text(value: ($task['objectUuid'] ?? null)) !== ''
			&& (int)($task['registerId'] ?? 0) === $registerId
			&& (int)($task['schemaId'] ?? 0) === $schemaId;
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

	/**
	 * The id of a register given as id or slug, or null when it does not exist.
	 *
	 * @param string $register The register id or slug.
	 *
	 * @return int|null
	 */
	private function registerId(string $register): ?int {
		if (ctype_digit($register) === true) {
			return (int)$register;
		}

		try {
			return $this->registers->find(id: $register)->getId();
		} catch (DoesNotExistException | MultipleObjectsReturnedException) {
			return null;
		}
	}//end registerId()

	/**
	 * The id of a schema given as id or slug, or null when it does not exist.
	 *
	 * @param string $schema The schema id or slug.
	 *
	 * @return int|null
	 */
	private function schemaId(string $schema): ?int {
		if (ctype_digit($schema) === true) {
			return (int)$schema;
		}

		try {
			return $this->schemas->find(id: $schema)->getId();
		} catch (DoesNotExistException | MultipleObjectsReturnedException) {
			return null;
		}
	}//end schemaId()
}//end class
