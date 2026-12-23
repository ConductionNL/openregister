<?php

/**
 * OpenRegister map marker geometry
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Search
 * @package  OCA\OpenRegister\Search\Service\Geo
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

namespace OCA\OpenRegister\Search\Service\Geo;

/**
 * Turns a GeoJSON feature and its source row into a marker's position, id and label.
 */
final class MapMarkerGeometry {

	/**
	 * A marker's id and label: the row's id, else its `@self` id, else the feature's.
	 *
	 * @param array<string,mixed> $row     The rendered object row.
	 * @param array<string,mixed> $feature The row's GeoJSON feature.
	 *
	 * @return array{id: ?string, label: string}
	 */
	public static function markerIdentity(array $row, array $feature): array {
		$self = ($row['@self'] ?? []);
		$id = ($row['id'] ?? ($self['id'] ?? ($feature['id'] ?? null)));
		$label = self::deriveLabel(row: $row, id: $id);

		$idString = null;
		if ($id !== null) {
			$idString = (string)$id;
		}

		return [
			'id' => $idString,
			'label' => $label,
		];
	}//end markerIdentity()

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
	 */
	public static function representativeLatLng(array $geometry): ?array {
		$coordinates = ($geometry['coordinates'] ?? null);
		if (is_array($coordinates) === false) {
			return null;
		}

		$position = self::firstPosition(coordinates: $coordinates);
		if (self::isNumericPair(position: $position) === false) {
			return null;
		}

		return [
			'lat' => (float)$position[1],
			'lng' => (float)$position[0],
		];
	}//end representativeLatLng()

	/**
	 * Drill down to the first [lon, lat] position regardless of nesting
	 * depth (Point=0, LineString=1, Polygon=2, MultiPolygon=3), at most four levels.
	 *
	 * @param array<int|string,mixed> $coordinates GeoJSON coordinates.
	 *
	 * @return array<int|string,mixed> The innermost position reached.
	 */
	private static function firstPosition(array $coordinates): array {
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
	private static function isNumericPair(array $position): bool {
		return isset($position[0]) === true && isset($position[1]) === true
			&& is_numeric($position[0]) === true && is_numeric($position[1]) === true;
	}//end isNumericPair()

	/**
	 * Derive a human-readable marker label from a rendered object row.
	 *
	 * Prefers @self.name / @self.title, then a top-level name/title field,
	 * finally falls back to the id. Never leaks anything the RBAC read path
	 * did not already return.
	 *
	 * @param array<string,mixed> $row The rendered object row.
	 * @param mixed $id The resolved id.
	 *
	 * @return string The marker label.
	 */
	private static function deriveLabel(array $row, mixed $id): string {
		$label = self::firstFilledScalar(source: ($row['@self'] ?? []), keys: ['name', 'title'])
			?? self::firstFilledScalar(source: $row, keys: ['name', 'title', 'naam', 'titel']);
		if ($label !== null) {
			return $label;
		}

		if ($id !== null) {
			return (string)$id;
		}

		return '';
	}//end deriveLabel()

	/**
	 * The first of the given keys holding a non-empty scalar, as a string.
	 *
	 * @param array<string,mixed> $source The array to read.
	 * @param string[] $keys Keys to try, in order.
	 *
	 * @return string|null The value, or null when no key holds one.
	 */
	private static function firstFilledScalar(array $source, array $keys): ?string {
		foreach ($keys as $key) {
			if (self::isFilledScalar(value: ($source[$key] ?? null)) === true) {
				return (string)$source[$key];
			}
		}

		return null;
	}//end firstFilledScalar()

	/**
	 * Whether a value is a scalar that does not stringify to ''.
	 *
	 * @param mixed $value The value (null when the key is absent).
	 *
	 * @return bool
	 */
	private static function isFilledScalar(mixed $value): bool {
		return $value !== null && is_scalar($value) === true && (string)$value !== '';
	}//end isFilledScalar()
}//end class
