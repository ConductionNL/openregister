<?php

/**
 * OpenRegister RelationPage
 *
 * One page of related objects, paged by the request's `_limit` and `_offset`.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/linked-entity-types/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

/**
 * Pages a relation result with the limit and offset as requested.
 *
 * @spec openspec/specs/linked-entity-types/spec.md
 */
final class RelationPage {
	/**
	 * Build the pager.
	 *
	 * @param array<string, mixed> $query The request's paging parameters.
	 */
	public function __construct(
		private readonly array $query,
	) {
	}//end __construct()

	/**
	 * The empty page: the limit and offset as requested, whatever their type.
	 *
	 * @return array{results: array<int, mixed>, total: int, limit: mixed, offset: mixed}
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	public function empty(): array {
		return [
			'results' => [],
			'total' => 0,
			'limit' => $this->query['_limit'] ?? 30,
			'offset' => $this->query['_offset'] ?? 0,
		];
	}//end empty()

	/**
	 * One page of the items, with the total and the limit and offset as requested.
	 *
	 * A limit or offset that is not a number pages with its default.
	 *
	 * @param array<int, mixed> $items The items.
	 *
	 * @return array{results: array<int, mixed>, total: int, limit: mixed, offset: mixed}
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	public function of(array $items): array {
		$limit = $this->query['_limit'] ?? 30;
		$offset = $this->query['_offset'] ?? 0;
		return [
			'results' => array_slice($items, $this->pagingNumber(value: $offset, default: 0), $this->pagingNumber(value: $limit, default: 30)),
			'total' => count($items),
			'limit' => $limit,
			'offset' => $offset,
		];
	}//end of()

	/**
	 * A paging parameter as a non-negative integer, or the default when it is not a number.
	 *
	 * @param mixed $value   The parameter as requested.
	 * @param int   $default The value used when it is missing or not numeric.
	 *
	 * @return int The number.
	 */
	private function pagingNumber(mixed $value, int $default): int {
		if (is_int($value) === false && (is_string($value) === false || is_numeric($value) === false)) {
			return $default;
		}

		return max(0, (int) $value);
	}//end pagingNumber()
}//end class
