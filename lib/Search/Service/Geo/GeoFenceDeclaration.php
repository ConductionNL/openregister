<?php

/**
 * OpenRegister geo-fence declaration reader
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Geo
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Geo;

use InvalidArgumentException;

/**
 * Reads and validates the `geoFences` list of a schema's configuration.
 *
 * Each entry names a geo-fence, the geo property it watches, a GeoJSON
 * Polygon and the event types it fires. A ring that is not closed, or a
 * polygon of 100 m² or less, is refused with a message naming the geo-fence.
 *
 * @spec openspec/changes/geo-fence-create-events/specs/geo-metadata-kaart/spec.md#scenario-define-a-geo-fence-on-a-schema
 */
final class GeoFenceDeclaration {
	/**
	 * The configuration key that holds the geo-fences.
	 */
	public const CONFIG_KEY = 'geoFences';

	/**
	 * The event types a geo-fence may declare.
	 */
	public const EVENT_TYPES = ['create', 'enter', 'exit'];

	/**
	 * The smallest area a geo-fence must exceed, in square metres.
	 */
	public const MIN_AREA_M2 = 100.0;

	private const EARTH_RADIUS_M = 6371008.8;

	/**
	 * Read the geo-fences of a schema configuration.
	 *
	 * @param array<string,mixed>|null $configuration The schema's configuration.
	 *
	 * @return list<GeoFence> The declared geo-fences, in declaration order.
	 *
	 * @throws InvalidArgumentException When a declaration is invalid; the message names the geo-fence.
	 */
	public function fromConfiguration(?array $configuration): array {
		$entries = $configuration[self::CONFIG_KEY] ?? [];
		if (is_array($entries) === false || array_is_list($entries) === false) {
			throw new InvalidArgumentException('The geoFences configuration must be a list of geo-fences.');
		}

		$fences = [];
		$names = [];
		foreach ($entries as $index => $entry) {
			$fence = $this->fromEntry(entry: $entry, index: $index);
			if (isset($names[$fence->name]) === true) {
				throw new InvalidArgumentException(sprintf('Geo-fence "%s" is declared twice.', $fence->name));
			}

			$names[$fence->name] = true;
			$fences[] = $fence;
		}

		return $fences;
	}//end fromConfiguration()

	/**
	 * The area of a polygon's outer ring minus its holes, in square metres.
	 *
	 * The ring is projected onto a plane tangent at its mean latitude, which
	 * is accurate well within a percent for areas the size of a city.
	 *
	 * @param list<list<float|int>> $ring A closed ring of [lon, lat] positions.
	 *
	 * @return float
	 */
	public function ringAreaSquareMetres(array $ring): float {
		$count = count($ring);
		if ($count < 4) {
			return 0.0;
		}

		$meanLat = (float)array_sum(array_map(static fn (array $pos): float => (float)$pos[1], $ring)) / (float)$count;
		$scaleX = deg2rad(1.0) * self::EARTH_RADIUS_M * cos(deg2rad($meanLat));
		$scaleY = deg2rad(1.0) * self::EARTH_RADIUS_M;

		$sum = 0.0;
		for ($i = 0; $i < $count - 1; $i++) {
			$fromX = (float)$ring[$i][0] * $scaleX;
			$fromY = (float)$ring[$i][1] * $scaleY;
			$toX = (float)$ring[$i + 1][0] * $scaleX;
			$toY = (float)$ring[$i + 1][1] * $scaleY;
			$sum += ($fromX * $toY) - ($toX * $fromY);
		}

		return abs($sum) / 2.0;
	}//end ringAreaSquareMetres()

	/**
	 * Read and validate one entry.
	 *
	 * @param mixed $entry The raw entry.
	 * @param int $index Its position in the list, for the message when it has no name.
	 *
	 * @return GeoFence
	 *
	 * @throws InvalidArgumentException When the entry is invalid.
	 */
	private function fromEntry(mixed $entry, int $index): GeoFence {
		if (is_array($entry) === false) {
			throw new InvalidArgumentException(sprintf('Geo-fence %d must be an object.', $index + 1));
		}

		$name = $entry['name'] ?? null;
		if (is_string($name) === false || trim($name) === '') {
			throw new InvalidArgumentException(sprintf('Geo-fence %d has no name.', $index + 1));
		}

		$property = $entry['property'] ?? null;
		if (is_string($property) === false || trim($property) === '') {
			throw new InvalidArgumentException(sprintf('Geo-fence "%s" names no geo property.', $name));
		}

		$eventTypes = $this->eventTypes(entry: $entry, name: $name);
		$polygon = $this->polygon(entry: $entry, name: $name);

		$boundaryId = $entry['boundaryId'] ?? $name;
		if (is_string($boundaryId) === false || $boundaryId === '') {
			$boundaryId = $name;
		}

		return new GeoFence(
			name: $name,
			property: $property,
			polygon: $polygon,
			eventTypes: $eventTypes,
			boundaryId: $boundaryId,
		);
	}//end fromEntry()

	/**
	 * Read the event types of an entry.
	 *
	 * @param array<mixed> $entry The raw entry.
	 * @param string $name The geo-fence's name.
	 *
	 * @return list<string>
	 *
	 * @throws InvalidArgumentException When the list is empty or names an unknown type.
	 */
	private function eventTypes(array $entry, string $name): array {
		$types = $entry['events'] ?? null;
		if (is_array($types) === false || $types === []) {
			throw new InvalidArgumentException(sprintf('Geo-fence "%s" declares no event types.', $name));
		}

		$known = [];
		foreach ($types as $type) {
			if (in_array($type, self::EVENT_TYPES, true) === false) {
				throw new InvalidArgumentException(
					sprintf('Geo-fence "%s" declares an unknown event type; use create, enter or exit.', $name)
				);
			}

			$known[$type] = $type;
		}

		return array_values($known);
	}//end eventTypes()

	/**
	 * Read and validate the polygon of an entry.
	 *
	 * @param array<mixed> $entry The raw entry.
	 * @param string $name The geo-fence's name.
	 *
	 * @return array<string,mixed> The GeoJSON Polygon.
	 *
	 * @throws InvalidArgumentException When it is not a closed polygon above the minimum area.
	 */
	private function polygon(array $entry, string $name): array {
		$polygon = $entry['polygon'] ?? null;
		if (is_array($polygon) === false
			|| ($polygon['type'] ?? null) !== 'Polygon'
			|| is_array($polygon['coordinates'] ?? null) === false
			|| $polygon['coordinates'] === []
		) {
			throw new InvalidArgumentException(sprintf('Geo-fence "%s" needs a GeoJSON Polygon.', $name));
		}

		$area = 0.0;
		foreach ($polygon['coordinates'] as $ringIndex => $ring) {
			if ($this->isClosedRing(ring: $ring) === false) {
				throw new InvalidArgumentException(sprintf('Geo-fence "%s" has a ring that is not closed.', $name));
			}

			$ringArea = $this->ringAreaSquareMetres(ring: $ring);
			if ($ringIndex === 0) {
				$area += $ringArea;
				continue;
			}

			$area -= $ringArea;
		}

		if ($area <= self::MIN_AREA_M2) {
			throw new InvalidArgumentException(
				sprintf('Geo-fence "%s" covers %.0f m²; it must be larger than 100 m².', $name, max(0.0, $area))
			);
		}

		return $polygon;
	}//end polygon()

	/**
	 * Whether a ring is a list of at least four numeric positions that ends where it starts.
	 *
	 * @param mixed $ring The raw ring.
	 *
	 * @return bool
	 */
	private function isClosedRing(mixed $ring): bool {
		if (is_array($ring) === false || array_is_list($ring) === false || count($ring) < 4) {
			return false;
		}

		foreach ($ring as $position) {
			if (is_array($position) === false
				|| is_numeric($position[0] ?? null) === false
				|| is_numeric($position[1] ?? null) === false
			) {
				return false;
			}
		}

		$first = $ring[array_key_first($ring)];
		$last = $ring[array_key_last($ring)];

		return (float)$first[0] === (float)$last[0] && (float)$first[1] === (float)$last[1];
	}//end isClosedRing()
}//end class
