<?php

/**
 * OpenRegister task inbox reads
 *
 * The read side of TaskController: the inbox page and its counts, the inbox
 * criteria of the caller, the task body and whether the caller may read a task.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\TaskInboxCriteria;
use OCA\OpenRegister\Exception\ActionParameterTypeException;
use OCA\OpenRegister\Kernel\Contracts\TaskInterface;
use OCA\OpenRegister\Service\Task\TaskInboxPage;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Throwable;

/**
 * Answers the task inbox reads for TaskController.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
 */
final class TaskInboxReads {
	/**
	 * The most inbox queries one counts() request may ask.
	 *
	 * @var integer
	 */
	private const MAX_COUNTS = 50;

	/**
	 * Reads the caller's inbox criteria from a query.
	 *
	 * @var TaskInboxCriteriaReader
	 */
	private readonly TaskInboxCriteriaReader $criteria;

	/**
	 * Constructor.
	 *
	 * @param TaskControllerServices $services The task, inbox, form and session services, bundled.
	 */
	public function __construct(
		private readonly TaskControllerServices $services,
	) {
		$this->criteria = new TaskInboxCriteriaReader(services: $services);
	}//end __construct()

	/**
	 * One page of the session user's inbox in a scope: 401 without a
	 * session, 400 for an unparseable due instant.
	 *
	 * The listing's filters carry the raw query strings of the route; its
	 * sort is the one sort key with its direction.
	 *
	 * @param string           $uid     The caller.
	 * @param TaskInboxRequest $request The audience scope and the page, filters and sort.
	 *
	 * @return JSONResponse The page: results, total, limit, offset.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	public function page(string $uid, TaskInboxRequest $request): JSONResponse {
		$query = $request->query;

		$criteria = $this->criteria->of(uid: $uid, request: $request);
		if (is_string($criteria) === true) {
			return new JSONResponse(['error' => $criteria], Http::STATUS_BAD_REQUEST);
		}

		$page = new TaskInboxPage(limit: $query->limit, offset: (int)$query->offset);

		if (TaskInboxQueryReader::isAnchored(query: $query) === true) {
			return new JSONResponse($this->services->work->inbox->inboxWithForms(criteria: $criteria, page: $page, forms: $this->services->completion->forms));
		}

		return new JSONResponse($this->services->work->inbox->inbox(criteria: $criteria, page: $page));
	}//end page()

	/**
	 * One task as show() answers it: the inbox row with its form description.
	 *
	 * @param TaskInterface $task The task.
	 * @param string|null   $caller The caller, null without a session.
	 *
	 * @return array<string, mixed> The body.
	 */
	public function taskBody(TaskInterface $task, ?string $caller): array {
		return array_merge(
			$this->services->work->inbox->enrich(task: $task, caller: $caller),
			$this->services->completion->forms->describe(task: $task)
		);
	}//end taskBody()

	/**
	 * Whether the caller may read the task with this uuid, fail-closed.
	 *
	 * @param string $uuid The task uuid.
	 * @param string|null $uid  The caller, null without a session.
	 *
	 * @return boolean False when absent, invisible or undeterminable.
	 */
	public function mayRead(string $uuid, ?string $uid): bool {
		try {
			return $this->services->work->authorization->mayRead(task: $this->services->work->tasks->get(uuid: $uuid), uid: $uid);
		} catch (Throwable) {
			return false;
		}
	}//end mayRead()

	/**
	 * The inbox total of every counts() entry: [] for no entries, 400 for a malformed list, 401 without a session.
	 *
	 * @param mixed       $entries The `counts` parameter.
	 * @param string|null $uid     The caller, null without a session.
	 *
	 * @return JSONResponse The totals, or the refusal.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	public function counts(mixed $entries, ?string $uid): JSONResponse {
		if ($entries === null || $entries === []) {
			return new JSONResponse(['results' => []]);
		}

		return $this->countsOfList(entries: $entries, uid: $uid);
	}//end counts()

	/**
	 * The totals of a non-empty counts() body: 400 for a malformed list, 401 without a session.
	 *
	 * @param mixed       $entries The `counts` parameter, not empty.
	 * @param string|null $uid     The caller, null without a session.
	 *
	 * @return JSONResponse The totals, or the refusal.
	 */
	private function countsOfList(mixed $entries, ?string $uid): JSONResponse {
		if ($this->isCountsList(entries: $entries) === false) {
			return self::malformedCounts();
		}

		if ($uid === null) {
			return new JSONResponse(['error' => 'No session'], Http::STATUS_UNAUTHORIZED);
		}

		return new JSONResponse(['results' => $this->countEach(uid: $uid, entries: $entries)]);
	}//end countsOfList()

	/**
	 * The 400 for a counts() body that is not a list of at most MAX_COUNTS entries.
	 *
	 * @return JSONResponse The refusal.
	 */
	private static function malformedCounts(): JSONResponse {
		return new JSONResponse(
			['error' => 'counts must be a list of at most ' . self::MAX_COUNTS . ' inbox queries'],
			Http::STATUS_BAD_REQUEST
		);
	}//end malformedCounts()

	/**
	 * Whether a counts() body is a list of at most MAX_COUNTS entries.
	 *
	 * @param mixed $entries The `counts` parameter.
	 *
	 * @return bool True for a list within the limit.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	private function isCountsList(mixed $entries): bool {
		return is_array($entries) === true
			&& array_is_list($entries) === true
			&& count($entries) <= self::MAX_COUNTS;
	}//end isCountsList()

	/**
	 * The inbox total of every counts() entry, in order; identical entries
	 * are counted once.
	 *
	 * @param string            $uid     The session user.
	 * @param array<int, mixed> $entries The entries.
	 *
	 * @return array<int, array{count: int|null, error?: string}> One result per entry.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	private function countEach(string $uid, array $entries): array {
		$known   = [];
		$results = [];
		foreach ($entries as $entry) {
			$key = json_encode($entry);
			$known[$key] ??= $this->inboxCount(uid: $uid, entry: $entry);
			$results[]     = $known[$key];
		}

		return $results;
	}//end countEach()

	/**
	 * The inbox total of one counts() entry.
	 *
	 * @param string $uid   The session user.
	 * @param mixed  $entry The entry: the inbox query parameters.
	 *
	 * @return array{count: int|null, error?: string} The count, or null with the reason.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) TaskInboxRequest::fromParams() is the value object's named constructor (ADR-011 Rule 6).
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	private function inboxCount(string $uid, mixed $entry): array {
		if (is_array($entry) === false) {
			return ['count' => null, 'error' => 'an entry is an object of inbox query parameters'];
		}

		try {
			$request = TaskInboxRequest::fromParams(params: $entry);
		} catch (ActionParameterTypeException $e) {
			return ['count' => null, 'error' => $e->getMessage()];
		}

		$criteria = $this->criteria->of(uid: $uid, request: $request);
		if (is_string($criteria) === true) {
			return ['count' => null, 'error' => $criteria];
		}

		return ['count' => $this->services->work->inbox->count(criteria: $criteria)];
	}//end inboxCount()




}//end class
