<?php

/**
 * OpenRegister timeline entry search request
 *
 * The search across timeline entries a request asks for: term, known visibility, kind and limit.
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

use OCA\OpenRegister\Notifications\Service\Timeline\EntrySearch;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityService;

/**
 * Reads an entry search off a request for the timeline entries controller.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
final class TimelineEntrySearchRequest {
	/**
	 * Constructor.
	 *
	 * @param TimelineVisibilityService $visibility Knows which visibility values exist.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function __construct(
		private readonly TimelineVisibilityService $visibility,
	) {
	}//end __construct()

	/**
	 * The search a request asks for.
	 *
	 * @param string               $term   The search term.
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return EntrySearch The search.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function of(string $term, array $params): EntrySearch {
		return new EntrySearch(
			term: $term,
			visibility: $this->askedVisibility(params: $params),
			kind: (new QueryText(params: $params))->value(key: 'kind'),
			limit: (int)($params['limit'] ?? 25)
		);
	}//end of()

	/**
	 * The visibility a search asked for, or null when it named none or one that does not exist.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return string|null The visibility.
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
