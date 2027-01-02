<?php

/**
 * Reads the timeline endpoints' request parameters.
 *
 * Split out of TimelineEntriesController: the list filters and query, the
 * cross-object search, and the withdrawal reason of an update.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Notifications\Controller\Support
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Controller\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Notifications\Service\Timeline\EntrySearch;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityServiceInterface;

/**
 * The timeline endpoints' request parameters, read into filters, queries and searches.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
final class TimelineEntryParams {

	/**
	 * Constructor.
	 *
	 * @param TimelineVisibilityServiceInterface $visibility Who may read which visibility.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly TimelineVisibilityServiceInterface $visibility,
	) {
	}//end __construct()

	/**
	 * The list filters of a request: the visibility the caller may see and whether withdrawn entries show.
	 *
	 * @param ObjectEntity         $object The object.
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return array{visibility: string|null, withdrawn: bool} The filters.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-unified-interaction-timeline-api
	 */
	public function listFilters(ObjectEntity $object, array $params): array {
		$filter = $this->visibility->effectiveFilter(object: $object, requested: $this->requestedVisibility(params: $params));
		// Withdrawn entries are in the record, read only by whoever may manage the object (D-C29-4).
		$withdrawn = ($this->asksWithdrawn(params: $params) === true && $this->visibility->mayManage(object: $object) === true);

		return ['visibility' => $filter, 'withdrawn' => $withdrawn];
	}//end listFilters()

	/**
	 * The page of entries a request asks for, under the given filters.
	 *
	 * @param array<string, mixed> $params  The request parameters (`limit`, `offset`).
	 * @param array<string, mixed> $filters The list filters.
	 *
	 * @return ListQuery The query.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-unified-interaction-timeline-api
	 */
	public function listQuery(array $params, array $filters): ListQuery {
		return new ListQuery(
			limit: (int)($params['limit'] ?? 50),
			offset: (int)($params['offset'] ?? 0),
			filters: $filters
		);
	}//end listQuery()

	/**
	 * The search a request asks for: its term, visibility, kind and limit.
	 *
	 * @param string               $term   The search term.
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return EntrySearch The search.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-unified-interaction-timeline-api
	 */
	public function entrySearch(string $term, array $params): EntrySearch {
		return new EntrySearch(
			term: $term,
			visibility: $this->askedVisibility(params: $params),
			kind: (new QueryText(params: $params))->value(key: 'kind'),
			limit: (int)($params['limit'] ?? 25)
		);
	}//end entrySearch()

	/**
	 * The reason of a withdrawal the request carries: null when it carries none,
	 * the empty string when it names no reason.
	 *
	 * @param array<string, mixed> $data The request data.
	 *
	 * @return string|null The reason, or null.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-unified-interaction-timeline-api
	 */
	public function withdrawalReason(array $data): ?string {
		if (array_key_exists('withdrawn', $data) === false) {
			return null;
		}

		$reason = null;
		if (is_array($data['withdrawn']) === true) {
			$reason = ($data['withdrawn']['reason'] ?? null);
		}

		if (is_string($reason) === false) {
			return '';
		}

		return $reason;
	}//end withdrawalReason()

	/**
	 * The visibility the request asked for, or null when it named none.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return string|null The requested visibility.
	 */
	private function requestedVisibility(array $params): ?string {
		$requested = ($params['visibility'] ?? null);
		if (is_string($requested) === false) {
			return null;
		}

		return $requested;
	}//end requestedVisibility()

	/**
	 * Whether the request asks for withdrawn entries too (`withdrawn=true`).
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return bool True when it asks.
	 */
	private function asksWithdrawn(array $params): bool {
		return in_array(($params['withdrawn'] ?? null), [true, 'true'], true);
	}//end asksWithdrawn()

	/**
	 * The visibility a search asked for, when it named one this app knows.
	 *
	 * An unknown value is DROPPED rather than refused. The parameter narrows a
	 * search; a caller that misspells it gets everything they are entitled to,
	 * which is the same answer as omitting it, and refusing would turn a typo
	 * into a broken search page.
	 *
	 * @param array<string,mixed> $params The request parameters.
	 *
	 * @return string|null The flag, or null for no narrowing.
	 */
	private function askedVisibility(array $params): ?string {
		$visibility = (new QueryText(params: $params))->value(key: 'visibility');
		if ($visibility === null) {
			return null;
		}

		if ($this->visibility->isKnownValue(value: $visibility) === false) {
			return null;
		}

		return $visibility;
	}//end askedVisibility()

}//end class
