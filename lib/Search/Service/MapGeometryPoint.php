<?php

/**
 * MapGeometryPoint
 *
 * Reduces a GeoJSON geometry to the single [lat, lng] a map marker shows.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/integration-maps-overview/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service;

/**
 * The representative point of a GeoJSON geometry.
 *
 * @spec openspec/specs/integration-maps-overview/spec.md
 */
final class MapGeometryPoint {

	/**
	 * Reduce a GeoJSON geometry to a single representative [lat,lng].
	 *
	 * Point → its coordinate; Polygon/MultiPolygon/LineString → the first
	 * vertex. GeoJSON positions are [lon, lat]; we return them split out so
	 * the render layer never has to remember the ordering.
	 *
	 * @param array<string,mixed> $geometry The GeoJSON geometry.
	 *
	 * @return array{lat: float, lng: float}|null The representative point, or null.
	 *
	 * @spec openspec/specs/integration-maps-overview/spec.md
	 */
	public function latLng(array $geometry): ?array {
		$coordinates = ($geometry['coordinates'] ?? null);
		if (is_array($coordinates) === false) {
			return null;
		}

		$position = $this->firstPosition(coordinates: $coordinates);
		if ($this->isNumericPair(position: $position) === false) {
			return null;
		}

		return [
			'lat' => (float)$position[1],
			'lng' => (float)$position[0],
		];
	}//end latLng()

	/**
	 * Drill down to the first [lon, lat] position regardless of nesting
	 * depth (Point=0, LineString=1, Polygon=2, MultiPolygon=3), at most four levels.
	 *
	 * @param array<int|string,mixed> $coordinates GeoJSON coordinates.
	 *
	 * @return array<int|string,mixed> The innermost position reached.
	 */
	private function firstPosition(array $coordinates): array {
		$position = $coordinates;
		$guard = 0;
		while (isset($position[0]) === true && is_array($position[0]) === true && $guard < 4) {
			$position = $position[0];
			$guard++;
		}

		return $position;
	}//end firstPosition()

	/**
	 * Whether a position starts with two numeric values.
	 *
	 * @param array<int|string,mixed> $position A GeoJSON position.
	 *
	 * @return bool
	 */
	private function isNumericPair(array $position): bool {
		return isset($position[0]) === true && isset($position[1]) === true
			&& is_numeric($position[0]) === true && is_numeric($position[1]) === true;
	}//end isNumericPair()
}//end class
