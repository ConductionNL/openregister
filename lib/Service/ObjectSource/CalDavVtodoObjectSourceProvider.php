<?php

/**
 * CalDavVtodoObjectSourceProvider — serves a schema's objects live from the
 * acting user's CalDAV VTODOs (read-only).
 *
 * The authoritative record is the VTODO; this provider projects each VTODO as a
 * virtual ObjectEntity (mapping SUMMARY→title, DESCRIPTION→description,
 * DUE→dueDate, STATUS→status, plus the X-OPENREGISTER-* link metadata) and never
 * writes back. Reuses the existing TaskService CalDAV plumbing, which is already
 * scoped to the logged-in user's calendars — so another user's tasks are simply
 * absent (denied == not-found, no enumeration oracle).
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectSource
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-source-providers/spec.md#requirement-caldav-vtodo-reference-object-source-provider
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectSource;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\UserTaskListInterface;
use OCP\App\IAppManager;
use Throwable;

/**
 * Read-only object-source provider backed by CalDAV VTODOs.
 */
class CalDavVtodoObjectSourceProvider implements ObjectSourceProvider {

	use AnyAppInstalledCheck;
	use CountsThroughFindAll;

	/**
	 * Apps whose presence enables CalDAV VTODO reads. VTODOs live in the
	 * user's CalDAV calendars served by the CORE `dav` app — the
	 * `tasks`/`calendar` apps are only optional UIs, so `dav` comes first
	 * with tasks/calendar as positive signals too.
	 *
	 * @var list<string>
	 */
	private const ENABLING_APPS = ['dav', 'tasks', 'calendar'];

	/**
	 * The page size when the query names none.
	 *
	 * @var int
	 */
	private const DEFAULT_LIMIT = 200;

	/**
	 * How many tasks a filtered, searched or sorted read looks through: the
	 * filter runs in PHP, so it reads past the page before narrowing.
	 *
	 * @var int
	 */
	private const READ_CAP = 1000;

	/**
	 * App availability checks.
	 *
	 * @var IAppManager
	 */
	private readonly IAppManager $appManager;

	/**
	 * Constructor.
	 *
	 * @param UserTaskListInterface $taskService The CalDAV VTODO read/list service.
	 * @param OptionalAppBridge     $app         Whether the app is installed, its services, and the log of failed reads.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly UserTaskListInterface $taskService,
		private readonly OptionalAppBridge $app,
	) {
		$this->appManager = $app->appManager;
	}//end __construct()

	/**
	 * {@inheritDoc}
	 *
	 * @return string The provider id.
	 *
	 * @spec openspec/specs/object-source-providers/spec.md#requirement-caldav-vtodo-reference-object-source-provider
	 */
	#[\Override]
	public function getId(): string {
		return 'caldav-vtodo';
	}//end getId()

	/**
	 * {@inheritDoc}
	 *
	 * @param SourcedTable $source The register, the sourced schema and its object-source `config` block.
	 * @param string $id The VTODO id (calendar-object uri) or uid.
	 *
	 * @return ObjectEntity|null The virtual object, or null when absent/denied.
	 *
	 * @spec openspec/specs/object-source-providers/spec.md#requirement-caldav-vtodo-reference-object-source-provider
	 */
	#[\Override]
	public function find(SourcedTable $source, string $id): ?ObjectEntity {
		$selection = VtodoSelection::fromConfig(binding: $source->binding(), config: $source->config);

		return $this->findTask(selection: $selection, id: $id);
	}//end find()

	/**
	 * Read the one in-scope task with this id.
	 *
	 * @param VtodoSelection $selection The binding and the scope that admits tasks.
	 * @param string         $id        The task UID / URI.
	 *
	 * @return ObjectEntity|null The task, or null when absent or out of scope.
	 */
	private function findTask(VtodoSelection $selection, string $id): ?ObjectEntity {
		foreach ($this->readTasks(query: ['limit' => self::READ_CAP]) as $task) {
			if ($selection->scope->admits(task: $task) === true && $this->hasId(task: $task, id: $id) === true) {
				return $this->toObjectEntity(binding: $selection->binding, task: $task);
			}
		}

		return null;
	}//end findTask()

	/**
	 * {@inheritDoc}
	 *
	 * @param SourcedTable $source The register, the sourced schema and its object-source `config` block.
	 * @param array<string, mixed> $query Query (filters/limit/offset).
	 *
	 * @return ObjectEntity[] The matching virtual objects. Property filters, search, ids and sort are
	 *                        applied in PHP over the user's tasks (TablesObjectQuery), then the page is cut.
	 *
	 * @spec openspec/specs/object-source-providers/spec.md#requirement-caldav-vtodo-reference-object-source-provider
	 */
	#[\Override]
	public function findAll(SourcedTable $source, array $query = []): array {
		$selection = VtodoSelection::fromConfig(binding: $source->binding(), config: $source->config);

		return $this->listTasks(selection: $selection, query: $query);
	}//end findAll()

	/**
	 * Read the in-scope tasks of one page.
	 *
	 * @param VtodoSelection       $selection The binding and the scope that admits tasks.
	 * @param array<string, mixed> $query     Query (filters/limit/offset).
	 *
	 * @return ObjectEntity[] The matching tasks.
	 */
	private function listTasks(VtodoSelection $selection, array $query): array {
		$objectQuery = new TablesObjectQuery(query: $this->withoutStatusFilter(query: $query));
		if ($objectQuery->isNarrowing() === true) {
			$read    = ['limit' => self::READ_CAP, 'offset' => 0, 'filters' => ['status' => $this->statusFilter(query: $query)]];
			$matches = $objectQuery->matching(objects: $this->scopedTasks(selection: $selection, query: $read));

			return $objectQuery->page(objects: $matches, defaultLimit: self::DEFAULT_LIMIT);
		}

		return $this->scopedTasks(selection: $selection, query: $query);
	}//end listTasks()

	/**
	 * The in-scope tasks of one read, as virtual objects.
	 *
	 * @param VtodoSelection       $selection The binding and the scope that admits tasks.
	 * @param array<string, mixed> $query     Query: `limit`, `offset`, `filters.status`.
	 *
	 * @return ObjectEntity[] The tasks the scope admits.
	 */
	private function scopedTasks(VtodoSelection $selection, array $query): array {
		$objects = [];
		foreach ($this->readTasks(query: $query) as $task) {
			if ($selection->scope->admits(task: $task) === true) {
				$objects[] = $this->toObjectEntity(binding: $selection->binding, task: $task);
			}
		}

		return $objects;
	}//end scopedTasks()

	/**
	 * The query without its status filter, which the CalDAV read already applies
	 * (case-insensitively, as VTODO STATUS is upper case on the wire).
	 *
	 * @param array<string, mixed> $query The findAll() query.
	 *
	 * @return array<string, mixed> The query the in-PHP filter applies.
	 */
	private function withoutStatusFilter(array $query): array {
		if (is_array($query['filters'] ?? null) === true) {
			unset($query['filters']['status']);
		}

		return $query;
	}//end withoutStatusFilter()

	/**
	 * Whether a VTODO answers to an id: its calendar-object uri or its uid.
	 *
	 * @param array<string, mixed> $task The VTODO task array.
	 * @param string               $id   The requested id.
	 *
	 * @return bool True when the task has that id.
	 */
	private function hasId(array $task, string $id): bool {
		return (string)($task['id'] ?? '') === $id || (string)($task['uid'] ?? '') === $id;
	}//end hasId()

	/**
	 * Read VTODO task arrays for the acting user, failing closed to an empty list.
	 *
	 * @param array<string, mixed> $query Query: `limit` (200), `offset` (0), `filters.status`.
	 *
	 * @return array<int, array<string, mixed>> The task arrays.
	 *
	 * @spec openspec/specs/object-source-providers/spec.md#requirement-caldav-vtodo-reference-object-source-provider
	 */
	private function readTasks(array $query): array {
		$statuses = $this->statusList(query: $query);
		$limit    = (int)($query['limit'] ?? self::DEFAULT_LIMIT);
		$offset   = (int)($query['offset'] ?? 0);
		try {
			if (count($statuses) > 1) {
				return $this->tasksInStatuses(statuses: $statuses, page: new ListQuery(limit: $limit, offset: $offset));
			}

			$result = $this->taskService->listUserTasks(status: ($statuses[0] ?? null), query: new ListQuery(limit: $limit, offset: $offset));
			return array_values($result['results']);
		} catch (Throwable $e) {
			$this->app->logger->warning('[ObjectSource:caldav-vtodo] could not read VTODOs: ' . $e->getMessage());
			return [];
		}
	}//end readTasks()

	/**
	 * The page of the acting user's tasks whose status is one of several.
	 *
	 * A list of statuses cannot go to the single-status CalDAV read: read every
	 * task and keep the ones whose status is in the list, then cut the page.
	 *
	 * @param array<int, string> $statuses The statuses asked for.
	 * @param ListQuery          $page     The page to cut: its limit and offset.
	 *
	 * @return array<int, array<string, mixed>> The task arrays.
	 */
	private function tasksInStatuses(array $statuses, ListQuery $page): array {
		$result = $this->taskService->listUserTasks(status: null, query: new ListQuery(limit: self::READ_CAP, offset: 0));
		$lower  = array_map('strtolower', $statuses);
		$kept   = array_filter(
			$result['results'],
			static fn (array $task): bool => in_array(strtolower((string)($task['status'] ?? '')), $lower, true)
		);
		return array_slice(array_values($kept), (int)$page->offset, $page->limit);
	}//end tasksInStatuses()

	/**
	 * The query's status filter.
	 *
	 * @param array<string, mixed> $query The findAll() query.
	 *
	 * @return mixed The status string, a list of them, or null for every status.
	 */
	private function statusFilter(array $query): mixed {
		return ($query['filters']['status'] ?? null);
	}//end statusFilter()

	/**
	 * The statuses the query asks for, as sent: one for `status=x`, several for `status[]=x&status[]=y`.
	 *
	 * @param array<string, mixed> $query The findAll() query.
	 *
	 * @return string[] The statuses, empty for every status.
	 */
	private function statusList(array $query): array {
		$wanted   = $this->statusFilter(query: $query);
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

	/**
	 * Map a VTODO task array onto a non-persisted virtual ObjectEntity.
	 *
	 * @param SourcedObjectBinding $binding The bound register and schema.
	 * @param array<string, mixed> $task    The TaskService VTODO array.
	 *
	 * @return ObjectEntity The virtual object (never saved).
	 *
	 * @spec openspec/specs/object-source-providers/spec.md#requirement-caldav-vtodo-reference-object-source-provider
	 */
	private function toObjectEntity(SourcedObjectBinding $binding, array $task): ObjectEntity {
		return $binding->toEntity(uuid: (string)($task['uid'] ?? $task['id'] ?? ''), data: $this->taskData(task: $task));
	}//end toObjectEntity()

	/**
	 * The object data of a VTODO: the core fields, then any non-core schema
	 * fields round-tripped via X-OPENREGISTER-DATA (e.g. assignee), so the
	 * projection is faithful to the bound schema.
	 *
	 * @param array<string, mixed> $task The TaskService VTODO array.
	 *
	 * @return array<string, mixed> The object data.
	 */
	private function taskData(array $task): array {
		$data = [];
		foreach (self::coreFields() as $field => [$key, $default]) {
			$data[$field] = ($task[$key] ?? $default);
		}

		if (empty($task['fields']) === false && is_array($task['fields']) === true) {
			$data = array_merge($data, $task['fields']);
		}

		return $data;
	}//end taskData()

	/**
	 * The core object fields, read once per process from caldav-vtodo-core-fields.json beside this class.
	 *
	 * Each object field maps to the VTODO key it reads and the value it takes when the key is absent.
	 *
	 * @return array<string, array{0: string, 1: string|null}> Field => [VTODO key, default when absent].
	 */
	private static function coreFields(): array {
		static $fields = null;
		if ($fields === null) {
			$fields = json_decode((string) file_get_contents(__DIR__ . '/caldav-vtodo-core-fields.json'), true, 4, JSON_THROW_ON_ERROR)['fields'];
		}

		return $fields;
	}//end coreFields()
}//end class
