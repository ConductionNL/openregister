<?php

/**
 * GeoJsonCoordinateRules — RFC 7946 position and linear-ring rules.
 *
 * The coordinate-level half of GeoJsonGeometryValidator: a position is a
 * numeric (longitude, latitude) pair within range, and a polygon ring has at
 * least four positions and is closed. Pure functions over their input.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Geo
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/geo-metadata-kaart/spec.md REQ-GEO-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Geo;

/**
 * Validates GeoJSON positions and polygon rings (RFC 7946).
 *
 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-schema-properties-must-support-geospatial-data-types
 */
class GeoJsonCoordinateRules {

	/**
	 * Validate a single position (lon, lat) per RFC 7946.
	 *
	 * @param array $position The position array.
	 *
	 * @return string[]
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-schema-properties-must-support-geospatial-data-types
	 */
	public function position(array $position): array {
		if (is_numeric($position[0] ?? null) === false || is_numeric($position[1] ?? null) === false) {
			return ['coordinates MUST be numeric'];
		}

		return $this->rangeErrors(lon: (float)$position[0], lat: (float)$position[1]);
	}//end position()

	/**
	 * The RFC 7946 range errors of a numeric (lon, lat) pair.
	 *
	 * @param float $lon The longitude (first element).
	 * @param float $lat The latitude (second element).
	 *
	 * @return string[]
	 */
	private function rangeErrors(float $lon, float $lat): array {
		$errors = [];
		if ($lon < -180.0 || $lon > 180.0) {
			$errors[] = 'longitude MUST be between -180 and 180 (it is the first element per RFC 7946)';
		}

		if ($lat < -90.0 || $lat > 90.0) {
			$errors[] = 'latitude MUST be between -90 and 90 (it is the second element per RFC 7946)';
		}

		return $errors;
	}//end rangeErrors()

	/**
	 * Validate every position of a list; a non-array position yields `$nonArrayError`.
	 *
	 * @param array  $positions     The positions.
	 * @param string $nonArrayError The error for a position that is not an array.
	 *
	 * @return string[]
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-schema-properties-must-support-geospatial-data-types
	 */
	public function positions(array $positions, string $nonArrayError): array {
		$errors = [];
		foreach ($positions as $position) {
			if (is_array($position) === false) {
				$errors[] = $nonArrayError;
				continue;
			}

			$errors = array_merge($errors, $this->position(position: $position));
		}

		return $errors;
	}//end positions()

	/**
	 * Validate a set of polygon rings: min 4 positions and closure.
	 *
	 * @param array $rings The rings to validate.
	 * @param string $label Context label for error messages.
	 *
	 * @return string[]
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-schema-properties-must-support-geospatial-data-types
	 */
	public function rings(array $rings, string $label): array {
		$errors = [];
		foreach ($rings as $ringIndex => $ring) {
			$errors = array_merge($errors, $this->ring(ring: $ring, ringLabel: "{$label} ring #{$ringIndex}"));
		}

		return $errors;
	}//end rings()

	/**
	 * Validate one polygon ring: min 4 positions, closure, then each position.
	 *
	 * @param mixed  $ring      The ring.
	 * @param string $ringLabel Context label for error messages (`<label> ring #<n>`).
	 *
	 * @return string[]
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-schema-properties-must-support-geospatial-data-types
	 */
	public function ring(mixed $ring, string $ringLabel): array {
		if (is_array($ring) === false || count($ring) < 4) {
			return ["{$ringLabel} MUST contain at least 4 coordinate positions"];
		}

		$errors = [];
		if ($ring[0] !== $ring[(count($ring) - 1)]) {
			$errors[] = "{$ringLabel} is unclosed: first and last coordinate MUST be identical";
		}

		return array_merge($errors, $this->positions(positions: $ring, nonArrayError: "{$ringLabel} has a non-array position"));
	}//end ring()
}//end class
