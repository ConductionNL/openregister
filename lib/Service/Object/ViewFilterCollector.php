<?php

/**
 * ViewFilterCollector - the property filters stored views carry
 *
 * Split out of ViewScopeApplier. For a view-scoped access link these filters
 * are the WHOLE bound on what a reader may see, so a value the caller sent for
 * the same property can never widen them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Support\FilterParams;

/**
 * Collects the property filters of stored views and bounds a query by them.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
class ViewFilterCollector {

	/**
	 * Set the collected view filters on the query, replacing what the caller sent.
	 *
	 * Where the view is the whole bound (an access link), its property filters
	 * bound the rows too, and a value the caller sent for the same property
	 * cannot widen them. Several views on one property are OR'ed.
	 *
	 * @param array<string, mixed>             $query       The merged query.
	 * @param array<string, array<int, mixed>> $viewFilters The filters collected, property => values.
	 *
	 * @return array<string, mixed> The query bounded by the filters.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function bound(array $query, array $viewFilters): array {
		foreach ($viewFilters as $property => $values) {
			$query[$property] = $values;
			if (count($values) === 1) {
				$query[$property] = $values[0];
			}
		}

		return $query;
	}//end bound()

	/**
	 * Add one view's stored property filters to those collected so far.
	 *
	 * Only plain property filters count: a key starting with `_` or `@` is a
	 * control parameter a stored view may not set, and the reader keys are the
	 * search handler's own.
	 *
	 * @param array<string, array<int, mixed>> $collected The filters collected so far, property => values.
	 * @param array<string, mixed>|null        $viewQuery The view's stored query.
	 *
	 * @return array<string, array<int, mixed>> The collected filters with this view's added.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function collect(array $collected, ?array $viewQuery): array {
		$filters = ($viewQuery['filters'] ?? null);
		if (is_array($filters) === false) {
			return $collected;
		}

		foreach (FilterParams::withoutResolvedReaderKeys(query: $filters) as $property => $value) {
			$property = (string) $property;
			if ($this->isPlainFilter(property: $property, value: $value) === false) {
				continue;
			}

			$values = $this->filterValues(value: $value);
			$collected[$property] = array_values(array_unique(array_merge(($collected[$property] ?? []), $values), SORT_REGULAR));
		}

		return $collected;
	}//end collect()

	/**
	 * The values one stored filter allows: a list as it is, anything else as one value.
	 *
	 * @param mixed $value The filter value.
	 *
	 * @return array<int, mixed> The allowed values.
	 */
	private function filterValues(mixed $value): array {
		if (is_array($value) === true && array_is_list($value) === true) {
			return $value;
		}

		return [$value];
	}//end filterValues()

	/**
	 * Whether a stored filter is a plain property filter with a value.
	 *
	 * @param string $property The filter key.
	 * @param mixed  $value    The filter value.
	 *
	 * @return bool False for a control key (`_x`, `@self`) or an empty value.
	 */
	private function isPlainFilter(string $property, mixed $value): bool {
		if ($this->isControlKey(property: $property) === true) {
			return false;
		}

		return $this->hasValue(value: $value);
	}//end isPlainFilter()

	/**
	 * Whether a filter key is empty or a control parameter (`_x`, `@self`).
	 *
	 * @param string $property The filter key.
	 *
	 * @return bool True for a key a stored view may not filter on.
	 */
	private function isControlKey(string $property): bool {
		return $property === '' || $property[0] === '_' || $property[0] === '@';
	}//end isControlKey()

	/**
	 * Whether a filter value is set: not null, not an empty string, not an empty array.
	 *
	 * @param mixed $value The filter value.
	 *
	 * @return bool True for a value that filters.
	 */
	private function hasValue(mixed $value): bool {
		return $value !== null && $value !== '' && $value !== [];
	}//end hasValue()
}//end class
