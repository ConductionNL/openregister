<?php

/**
 * OpenRegister timeline entry listing
 *
 * One object's timeline as the entries endpoint answers it: the filters a caller may use, the
 * page it asks for, the list response, and whether the caller may read an entry of a given
 * visibility.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Notifications\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Controller\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Notifications\Db\TimelineEntry;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineEntryService;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityService;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Reads one object's timeline for the timeline entries controller.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
final class TimelineEntryListing {
	/**
	 * Constructor.
	 *
	 * @param TimelineEntryService      $entries    The record.
	 * @param TimelineVisibilityService $visibility The internal or public flag and who may set it.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function __construct(
		private readonly TimelineEntryService $entries,
		private readonly TimelineVisibilityService $visibility,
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
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function filters(ObjectEntity $object, array $params): array {
		$filter = $this->visibility->effectiveFilter(object: $object, requested: self::requestedVisibility(params: $params));
		// Withdrawn entries are in the record, read only by whoever may manage the object (D-C29-4).
		$withdrawn = (self::asksWithdrawn(params: $params) === true && $this->visibility->mayManage(object: $object) === true);

		return ['visibility' => $filter, 'withdrawn' => $withdrawn];
	}//end filters()

	/**
	 * The page of entries a request asks for, under the given filters.
	 *
	 * @param ObjectEntity         $object  The object.
	 * @param array<string, mixed> $params  The request parameters (`limit`, `offset`).
	 * @param array<string, mixed> $filters The list filters.
	 *
	 * @return iterable<TimelineEntry> The entries.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function page(ObjectEntity $object, array $params, array $filters): iterable {
		$query = new ListQuery(
			limit: (int)($params['limit'] ?? 50),
			offset: (int)($params['offset'] ?? 0),
			filters: $filters
		);

		return $this->entries->listForObject(object: $object, query: $query);
	}//end page()

	/**
	 * The list response: the serialised entries, their count, then the list's visibility and whether the caller may manage.
	 *
	 * @param iterable<TimelineEntry>                          $entries The entries.
	 * @param array{visibility: string|null, withdrawn: bool} $filters The list filters.
	 * @param ObjectEntity                                     $object  The object.
	 *
	 * @return JSONResponse The entries.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function listed(iterable $entries, array $filters, ObjectEntity $object): JSONResponse {
		$results = $this->serialised(entries: $entries);

		return new JSONResponse(
			['results' => $results, 'total' => count($results)]
			+ ['visibility' => $filters['visibility'], 'canManage' => $this->visibility->mayManage(object: $object)]
		);
	}//end listed()

	/**
	 * The entries as their JSON shape, in order.
	 *
	 * @param iterable<TimelineEntry> $entries The entries.
	 *
	 * @return array<int, mixed> The serialised entries.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function serialised(iterable $entries): array {
		$results = [];
		foreach ($entries as $entry) {
			$results[] = $entry->jsonSerialize();
		}

		return $results;
	}//end serialised()

	/**
	 * Whether the caller may read an entry of this visibility: a public entry always, anything else only by a manager.
	 *
	 * @param ObjectEntity $object     The object.
	 * @param string       $visibility The entry's visibility.
	 *
	 * @return bool True when the caller may read it.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function mayRead(ObjectEntity $object, string $visibility): bool {
		if ($this->visibility->normalise(value: $visibility) === TimelineVisibilityService::PUBLIC_ENTRY) {
			return true;
		}

		return $this->visibility->mayManage(object: $object);
	}//end mayRead()

	/**
	 * The visibility the request asked for, or null when it named none.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return string|null The requested visibility.
	 */
	private static function requestedVisibility(array $params): ?string {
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
	private static function asksWithdrawn(array $params): bool {
		return in_array(($params['withdrawn'] ?? null), [true, 'true'], true);
	}//end asksWithdrawn()
}//end class
