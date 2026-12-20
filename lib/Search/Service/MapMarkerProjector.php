<?php

/**
 * MapMarkerProjector — turns the rows of an RBAC-scoped object read into
 * page-level map markers `{id,label,lat,lng,register,schema,geometry}`.
 *
 * Split out of {@see MapsOverviewService}, which keeps the read itself (scope,
 * cap, RBAC posture) and the widget declaration.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/integration-maps-overview/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Search\Service\Geo\FeatureShape;
use OCA\OpenRegister\Search\Service\Geo\GeoFeatureCollectionBuilder;

/**
 * Projects rendered object rows onto map markers.
 *
 * @spec openspec/specs/integration-maps-overview/spec.md
 */
final class MapMarkerProjector {

	/**
	 * Constructor.
	 *
	 * @param GeoFeatureCollectionBuilder $geoBuilder Extracts geometry from object rows.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly GeoFeatureCollectionBuilder $geoBuilder,
	) {
	}//end __construct()

	/**
	 * Turn readable rows into markers, skipping unusable and geometry-less rows.
	 *
	 * @param iterable<mixed>  $rows   Rows as returned by ObjectService::findAll().
	 * @param MapMarkerSource $source The geo property and the scope echoed onto each marker.
	 *
	 * @return array<int,array<string,mixed>> The markers, in row order.
	 *
	 * @spec openspec/specs/integration-maps-overview/spec.md
	 */
	public function points(iterable $rows, MapMarkerSource $source): array {
		$points = [];
		foreach ($rows as $row) {
			$rowArray = $this->rowToArray(row: $row);
			if ($rowArray === null) {
				continue;
			}

			$point = $this->pointFromRow(row: $rowArray, source: $source);
			if ($point !== null) {
				$points[] = $point;
			}
		}

		return $points;
	}//end points()

	/**
	 * Normalise one `findAll()` row to the rendered array shape.
	 *
	 * `ObjectService::findAll()` returns rendered **ObjectEntity objects**
	 * (`ObjectService::findAll()` -> `RenderObject::renderRows()`, declared
	 * `@return ObjectEntity[]`), NOT arrays. `queryPoints()` used to test
	 * `is_array($row)` on the strength of a comment claiming the opposite, so
	 * EVERY row was skipped and the overview endpoint answered HTTP 200 with
	 * `{"points":[],"count":0}` for every register/schema — indistinguishable
	 * from "nothing here has geometry". `jsonSerialize()` is exactly the shape
	 * `pointFromRow()` reads: `@self` + `id` + the schema properties at top
	 * level. Plain arrays are still accepted so a caller passing pre-rendered
	 * rows keeps working.
	 *
	 * @param mixed $row One row as returned by ObjectService::findAll().
	 *
	 * @return array<string,mixed>|null The rendered array, or null when unusable.
	 *
	 * @spec openspec/specs/integration-maps-overview/spec.md
	 */
	private function rowToArray(mixed $row): ?array {
		if ($row instanceof ObjectEntity === true) {
			return $row->jsonSerialize();
		}

		if (is_array($row) === true) {
			return $row;
		}

		return null;
	}//end rowToArray()

	/**
	 * Extract a marker point from a rendered object row.
	 *
	 * Reuses {@see GeoFeatureCollectionBuilder} to locate the geometry, then
	 * reduces it to a single representative `{lat,lng}` (first coordinate of
	 * Point / first vertex of a Polygon ring etc.). Returns null when the
	 * object carries no recognisable geometry.
	 *
	 * @param array<string,mixed> $row    The rendered object row.
	 * @param MapMarkerSource     $source The geo property and the scope echoed onto the marker.
	 *
	 * @return array<string,mixed>|null The marker, or null when no geometry.
	 */
	private function pointFromRow(array $row, MapMarkerSource $source): ?array {
		$feature = $this->geoBuilder->feature(row: $row, shape: new FeatureShape(geoProperty: $source->geoProperty));
		if ($feature === null) {
			return null;
		}

		$latLng = $this->representativeLatLng(geometry: ($feature['geometry'] ?? []));
		if ($latLng === null) {
			return null;
		}

		return $this->markerIdentity(row: $row, feature: $feature) + [
			'lat' => $latLng['lat'],
			'lng' => $latLng['lng'],
			'register' => (string)$source->register,
			'schema' => (string)$source->schema,
			'geometry' => ($feature['geometry'] ?? null),
		];
	}//end pointFromRow()

	/**
	 * A marker's id and label: the row's id, else its `@self` id, else the feature's.
	 *
	 * @param array<string,mixed> $row     The rendered object row.
	 * @param array<string,mixed> $feature The row's GeoJSON feature.
	 *
	 * @return array{id: ?string, label: string}
	 */
	private function markerIdentity(array $row, array $feature): array {
		$self = ($row['@self'] ?? []);
		$id = ($row['id'] ?? ($self['id'] ?? ($feature['id'] ?? null)));
		$label = $this->deriveLabel(row: $row, id: $id);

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
	private function representativeLatLng(array $geometry): ?array {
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
	}//end representativeLatLng()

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
	private function deriveLabel(array $row, mixed $id): string {
		$label = $this->firstFilledScalar(source: ($row['@self'] ?? []), keys: ['name', 'title'])
			?? $this->firstFilledScalar(source: $row, keys: ['name', 'title', 'naam', 'titel']);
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
	private function firstFilledScalar(array $source, array $keys): ?string {
		foreach ($keys as $key) {
			if ($this->isFilledScalar(value: ($source[$key] ?? null)) === true) {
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
	private function isFilledScalar(mixed $value): bool {
		return $value !== null && is_scalar($value) === true && (string)$value !== '';
	}//end isFilledScalar()
}//end class
