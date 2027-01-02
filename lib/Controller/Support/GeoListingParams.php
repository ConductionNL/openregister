<?php

/**
 * OpenRegister geo listing parameters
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Object\QueryHandlerInterface;

/**
 * The listing parameters without the spatial filter, which is applied to the rows afterwards.
 *
 * PHP turns `?geo.near=` into `geo_near`, and a JSON body or a bracket query can
 * carry it nested as `geo: {near: ...}`. Left in the parameters, the search nests
 * `geo_near` back into `geo` and reads it as a filter on a property of that name,
 * which for a schema without one answers nothing before the spatial filter runs.
 *
 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geo-004-spatial-queries-in-the-api
 */
final class GeoListingParams {

	/**
	 * The spatial filter's own parameter names, after `geo.`.
	 *
	 * @var list<string>
	 */
	private const FILTER_KEYS = ['bbox', 'near', 'radius', 'property'];

	/**
	 * The parameters without the spatial filter's keys, dotted or nested.
	 *
	 * A nested `geo` that holds anything else is left alone, so a property
	 * that is itself called `geo` still filters.
	 *
	 * @param array<array-key, mixed> $params The request parameters.
	 *
	 * @return array<array-key, mixed> The parameters the search reads as filters.
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geo-004-spatial-queries-in-the-api
	 */
	public function withoutFilter(array $params): array {
		foreach (self::FILTER_KEYS as $key) {
			unset($params['geo.' . $key], $params['geo_' . $key]);
		}

		$nested = ($params['geo'] ?? null);
		if (is_array($nested) === true && $nested !== [] && array_diff(array_keys($nested), self::FILTER_KEYS) === []) {
			unset($params['geo']);
		}

		return $params;
	}//end withoutFilter()

	/**
	 * The parameters with the spatial filter's keys also under their dotted names.
	 *
	 * The dotted name the request used wins over a nested or an underscored one.
	 *
	 * @param array<array-key, mixed> $params The request parameters.
	 *
	 * @return array<array-key, mixed> The parameters, with `geo.<key>` set for every filter key given.
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geo-004-spatial-queries-in-the-api
	 */
	public function withDottedKeys(array $params): array {
		$nested = ($params['geo'] ?? null);
		if (is_array($nested) === false) {
			$nested = [];
		}

		foreach ($nested as $key => $value) {
			$params['geo.' . $key] ??= $value;
		}

		foreach (self::FILTER_KEYS as $key) {
			if (array_key_exists('geo_' . $key, $params) === true) {
				$params['geo.' . $key] ??= $params['geo_' . $key];
			}
		}

		return $params;
	}//end withDottedKeys()

	/**
	 * The search query without its paging, so every row is read and the spatial filter can narrow them.
	 *
	 * The filter runs on the rows the search returned. With a page of 20 taken first, the filter
	 * leaves fewer than 20 and `total` counts only that page; the page is cut afterwards, by
	 * `pageOf()`.
	 *
	 * @param array<array-key, mixed> $query The search query.
	 *
	 * @return array<array-key, mixed> The query asking for every row (`_limit` 0 is unlimited).
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geo-004-spatial-queries-in-the-api
	 */
	public function unpaged(array $query): array {
		unset($query['_offset'], $query['_page']);
		$query['_limit'] = 0;

		return $query;
	}//end unpaged()

	/**
	 * The page window the request asked for: its limit, offset and page.
	 *
	 * Reads `_limit`/`limit`, `_offset`/`offset` and `_page`/`page` as the search does: the limit
	 * is clamped to the largest page size, a page gives the offset and an offset gives the page.
	 *
	 * @param array<array-key, mixed> $params The request parameters.
	 *
	 * @return array{limit: int, offset: int, page: int} The window.
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geo-004-spatial-queries-in-the-api
	 */
	public function windowOf(array $params): array {
		$asked = ($this->numberOf(value: ($params['_limit'] ?? $params['limit'] ?? null)) ?? QueryHandlerInterface::DEFAULT_PAGE_SIZE);
		$limit = min(max(0, $asked), QueryHandlerInterface::MAX_PAGE_SIZE);
		$offset = $this->numberOf(value: ($params['_offset'] ?? $params['offset'] ?? null));
		$page = max(1, ($this->numberOf(value: ($params['_page'] ?? $params['page'] ?? null)) ?? 1));
		if ($offset === null) {
			$offset = (($page - 1) * $limit);
		}

		$offset = max(0, $offset);
		if ($limit <= 0) {
			return ['limit' => 0, 'offset' => $offset, 'page' => 1];
		}

		return ['limit' => $limit, 'offset' => $offset, 'page' => ((int) floor($offset / $limit) + 1)];
	}//end windowOf()

	/**
	 * One page of an already narrowed listing, with its total, page count and window set.
	 *
	 * @param array<string, mixed> $result The listing envelope, its `results` every row that passed.
	 * @param array{limit: int, offset: int, page: int} $window The window the request asked for.
	 *
	 * @return array<string, mixed> The envelope with only the asked page of `results`.
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geo-004-spatial-queries-in-the-api
	 */
	public function pageOf(array $result, array $window): array {
		$rows = array_values((array) ($result['results'] ?? []));
		$limit = $window['limit'];
		$shown = array_slice($rows, $window['offset'], max(1, $limit));
		$pages = max(1, (int) ceil(count($rows) / max(1, $limit)));
		if ($limit <= 0) {
			$shown = $rows;
			$pages = 0;
		}

		return array_merge(
			$result,
			['results' => $shown, 'total' => count($rows), 'pages' => $pages, 'page' => $window['page'], 'limit' => $limit, 'offset' => $window['offset']]
		);
	}//end pageOf()

	/**
	 * A request value as an integer, or null when it is not a number.
	 *
	 * @param mixed $value The request value.
	 *
	 * @return int|null The number.
	 */
	private function numberOf(mixed $value): ?int {
		if (is_int($value) === true) {
			return $value;
		}

		if (is_string($value) === true && is_numeric($value) === true) {
			return (int) $value;
		}

		return null;
	}//end numberOf()
}//end class
