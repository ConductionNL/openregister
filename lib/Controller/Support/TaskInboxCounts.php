<?php

/**
 * OpenRegister TaskInboxCounts
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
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

use OCA\OpenRegister\Db\TaskInboxAudience;
use OCA\OpenRegister\Exception\ActionParameterTypeException;
use OCA\OpenRegister\Service\Task\TaskInboxServiceInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Several inbox totals in one request, for TaskController::counts().
 *
 * Each count is the inbox `total` of the same query, built by the one
 * criteria builder; identical entries are counted once.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
 */
final class TaskInboxCounts {

	public const MAX_COUNTS = 50;

	/**
	 * Constructor.
	 *
	 * @param TaskInboxServiceInterface $inbox    The inbox that counts.
	 * @param TaskSessionCaller         $caller   The session user, for the audience.
	 * @param TaskInboxCriteriaBuilder  $criteria The criteria builder shared with the inbox page.
	 */
	public function __construct(
		private readonly TaskInboxServiceInterface $inbox,
		private readonly TaskSessionCaller $caller,
		private readonly TaskInboxCriteriaBuilder $criteria,
	) {
	}//end __construct()

	/**
	 * Whether a counts() body is a list of at most MAX_COUNTS entries.
	 *
	 * @param mixed $entries The `counts` parameter.
	 *
	 * @return bool True for a list within the limit.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	public function isCountsList(mixed $entries): bool {
		return is_array($entries) === true
			&& array_is_list($entries) === true
			&& count($entries) <= self::MAX_COUNTS;
	}//end isCountsList()

	/**
	 * The 400 for a counts() body that is not a list of at most MAX_COUNTS entries.
	 *
	 * @return JSONResponse The refusal.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	public function malformed(): JSONResponse {
		return new JSONResponse(
			['error' => 'counts must be a list of at most ' . self::MAX_COUNTS . ' inbox queries'],
			Http::STATUS_BAD_REQUEST
		);
	}//end malformed()

	/**
	 * The inbox total of every entry, in order; identical entries are counted once.
	 *
	 * @param string            $uid     The session user.
	 * @param array<int, mixed> $entries The entries.
	 *
	 * @return array<int, array{count: int|null, error?: string}> One result per entry.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	public function countEach(string $uid, array $entries): array {
		$known   = [];
		$results = [];
		foreach ($entries as $entry) {
			$key           = json_encode($entry);
			$known[$key] ??= $this->inboxCount(uid: $uid, entry: $entry);
			$results[]     = $known[$key];
		}

		return $results;
	}//end countEach()

	/**
	 * The inbox total of one entry.
	 *
	 * @param string $uid   The session user.
	 * @param mixed  $entry The entry: the inbox query parameters.
	 *
	 * @return array{count: int|null, error?: string} The count, or null with the reason.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) TaskInboxRequest::fromParams() is the value object's named constructor (ADR-011 Rule 6).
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

		$criteria = $this->criteria->build(audience: $this->caller->audience(uid: $uid, scope: $request->scope), query: $request->query);
		if (is_string($criteria) === true) {
			return ['count' => null, 'error' => $criteria];
		}

		return ['count' => $this->inbox->count(criteria: $criteria)];
	}//end inboxCount()
}//end class
