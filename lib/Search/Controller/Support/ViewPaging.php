<?php

/**
 * ViewPaging
 *
 * Client-side pagination of the views list.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Search\Controller\Support
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Controller\Support;

use OCA\OpenRegister\Search\Db\View;

/**
 * Slices the reachable views by the `_limit`, `_page` and `_offset` request parameters.
 *
 * @spec openspec/specs/saved-search-views/spec.md
 */
final class ViewPaging {

	/**
	 * Apply client-side pagination when a `_limit` is given; without one every view is returned.
	 *
	 * A `_limit` below 1 counts as no limit from the page's start, as on the object list, where a
	 * negative limit clamps to 0 and `_limit=0` means unlimited (SearchPaging::window). Before, a
	 * negative limit reached array_slice() as a negative length and dropped views from the end.
	 *
	 * @param array<int, View>     $views  The reachable views.
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return array<int, View> The page of views.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function pageOf(array $views, array $params): array {
		$limit = $this->intParam(params: $params, key: '_limit');
		if ($limit === null) {
			return $views;
		}

		if ($limit < 1) {
			return array_slice(array: $views, offset: $this->offsetFor(params: $params, limit: 0));
		}

		return array_slice(array: $views, offset: $this->offsetFor(params: $params, limit: $limit), length: $limit);
	}//end pageOf()

	/**
	 * Where a page starts: derived from `_page` when given, else `_offset`, else the first view.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 * @param int                  $limit  The page size.
	 *
	 * @return int The slice offset, never below 0: a page below 1 or a negative offset starts at the first view.
	 */
	private function offsetFor(array $params, int $limit): int {
		$page = $this->intParam(params: $params, key: '_page');
		if ($page !== null) {
			return max(0, ($page - 1) * $limit);
		}

		$offset = $this->intParam(params: $params, key: '_offset');
		if ($offset === null) {
			return 0;
		}

		return max(0, $offset);
	}//end offsetFor()

	/**
	 * A request parameter as an integer, or null when it is absent or null.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 * @param string               $key    The parameter name.
	 *
	 * @return int|null The value.
	 */
	private function intParam(array $params, string $key): ?int {
		if (($params[$key] ?? null) === null) {
			return null;
		}

		return (int)$params[$key];
	}//end intParam()
}//end class
