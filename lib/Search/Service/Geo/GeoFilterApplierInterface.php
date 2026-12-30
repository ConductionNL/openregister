<?php

/**
 * GeoFilterApplierInterface: what callers outside the Search component use of GeoFilterApplier.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Search
 * @package  OCA\OpenRegister\Search\Service\Geo
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Geo;

/**
 * Applies spatial filters to a list of rows by post-filtering.
 */
interface GeoFilterApplierInterface {

	/**
	 * Filter a list of rows by every filter (AND semantics).
	 *
	 * @param array       $rows    The rows to filter.
	 * @param GeoFilter[] $filters The filters to apply.
	 *
	 * @return array The matching rows, in original order.
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md REQ-GEO-008
	 */
	public function applyAll(array $rows, array $filters): array;

	/**
	 * Rows under a near filter, each with `_geo_distance` in metres, nearest first.
	 *
	 * @param array       $rows    The rows that passed the filters.
	 * @param GeoFilter[] $filters The filters; without a near filter the rows come back unchanged.
	 *
	 * @return array The rows.
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md#scenario-req-geo-004-filter-objects-within-radius-of-a-point
	 */
	public function nearestFirst(array $rows, array $filters): array;
}//end interface
