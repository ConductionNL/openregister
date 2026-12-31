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
}//end class
