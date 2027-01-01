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
	 *
	 * @spec openspec/changes/geo-fence-create-events/specs/geo-metadata-kaart/spec.md#scenario-define-a-geo-fence-on-a-schema
	 */
	public function fromConfiguration(?array $configuration): array {
		$fences = [];
		foreach ($this->entries(configuration: $configuration) as $index => $entry) {
			$fence = $this->fromEntry(entry: $entry, index: $index);
			if (isset($fences[$fence->name]) === true) {
				throw new InvalidArgumentException(sprintf('Geo-fence "%s" is declared twice.', $fence->name));
			}

			$fences[$fence->name] = $fence;
		}

		return array_values($fences);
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
	 *
	 * @spec openspec/changes/geo-fence-create-events/specs/geo-metadata-kaart/spec.md#scenario-define-a-geo-fence-on-a-schema
	 */
	public function ringAreaSquareMetres(array $ring): float {
		if (count($ring) < 4) {
			return 0.0;
		}

		$points = $this->projected(ring: $ring);
		$sum = 0.0;
		$lastIndex = count($points) - 1;
		for ($i = 0; $i < $lastIndex; $i++) {
			$sum += ($points[$i][0] * $points[$i + 1][1]) - ($points[$i + 1][0] * $points[$i][1]);
		}

		return abs($sum) / 2.0;
	}//end ringAreaSquareMetres()

	/**
	 * The entries of the configuration's geo-fence list.
	 *
	 * @param array<string,mixed>|null $configuration The schema's configuration.
	 *
	 * @return list<mixed>
	 *
	 * @throws InvalidArgumentException When the value is not a list.
	 */
	private function entries(?array $configuration): array {
		$entries = $configuration[self::CONFIG_KEY] ?? [];
		if (is_array($entries) === false || array_is_list($entries) === false) {
			throw new InvalidArgumentException('The geoFences configuration must be a list of geo-fences.');
		}

		return $entries;
	}//end entries()

	/**
	 * A ring's positions on a plane tangent at its mean latitude, in metres.
	 *
	 * @param list<list<float|int>> $ring A ring of [lon, lat] positions.
	 *
	 * @return list<array{0: float, 1: float}>
	 */
	private function projected(array $ring): array {
		$latitudes = array_map(static fn (array $pos): float => (float)$pos[1], $ring);
		$meanLat = (float)array_sum($latitudes) / (float)count($ring);
		$scaleX = deg2rad(1.0) * self::EARTH_RADIUS_M * cos(deg2rad($meanLat));
		$scaleY = deg2rad(1.0) * self::EARTH_RADIUS_M;

		return array_map(
			static fn (array $pos): array => [(float)$pos[0] * $scaleX, (float)$pos[1] * $scaleY],
			$ring
		);
	}//end projected()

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

		$name = $this->nameOf(entry: $entry, index: $index);

		return new GeoFence(
			name: $name,
			declaration: [
				'property'   => $this->propertyOf(entry: $entry, name: $name),
				'eventTypes' => $this->eventTypes(entry: $entry, name: $name),
				'polygon'    => $this->polygon(entry: $entry, name: $name),
				'boundaryId' => $this->boundaryIdOf(entry: $entry, name: $name),
			],
		);
	}//end fromEntry()

	/**
	 * The name of an entry.
	 *
	 * @param array<mixed> $entry The raw entry.
	 * @param int $index Its position in the list, for the message.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When the entry has no name.
	 */
	private function nameOf(array $entry, int $index): string {
		$name = $entry['name'] ?? null;
		if (is_string($name) === false || trim($name) === '') {
			throw new InvalidArgumentException(sprintf('Geo-fence %d has no name.', $index + 1));
		}

		return $name;
	}//end nameOf()

	/**
	 * The geo property an entry watches.
	 *
	 * @param array<mixed> $entry The raw entry.
	 * @param string $name The geo-fence's name.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When the entry names no property.
	 */
	private function propertyOf(array $entry, string $name): string {
		$property = $entry['property'] ?? null;
		if (is_string($property) === false || trim($property) === '') {
			throw new InvalidArgumentException(sprintf('Geo-fence "%s" names no geo property.', $name));
		}

		return $property;
	}//end propertyOf()

	/**
	 * The boundary id of an entry, its name when it declares none.
	 *
	 * @param array<mixed> $entry The raw entry.
	 * @param string $name The geo-fence's name.
	 *
	 * @return string
	 */
	private function boundaryIdOf(array $entry, string $name): string {
		$boundaryId = $entry['boundaryId'] ?? null;
		if (is_string($boundaryId) === true && $boundaryId !== '') {
			return $boundaryId;
		}

		return $name;
	}//end boundaryIdOf()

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

		$unknown = array_filter($types, static fn (mixed $type): bool => in_array($type, self::EVENT_TYPES, true) === false);
		if ($unknown !== []) {
			throw new InvalidArgumentException(
				sprintf('Geo-fence "%s" declares an unknown event type; use create, enter or exit.', $name)
			);
		}

		return array_values(array_unique($types));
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
		$polygon = $this->polygonShape(polygon: $entry['polygon'] ?? null, name: $name);
		$area = $this->polygonArea(rings: $polygon['coordinates'], name: $name);
		if ($area <= self::MIN_AREA_M2) {
			throw new InvalidArgumentException(
				sprintf('Geo-fence "%s" covers %.0f m²; it must be larger than 100 m².', $name, max(0.0, $area))
			);
		}

		return $polygon;
	}//end polygon()

	/**
	 * A value that is a GeoJSON Polygon with at least one ring.
	 *
	 * @param mixed $polygon The raw polygon.
	 * @param string $name The geo-fence's name.
	 *
	 * @return array<string,mixed>
	 *
	 * @throws InvalidArgumentException When it is not a Polygon.
	 */
	private function polygonShape(mixed $polygon, string $name): array {
		if (is_array($polygon) === false
			|| ($polygon['type'] ?? null) !== 'Polygon'
			|| is_array($polygon['coordinates'] ?? null) === false
			|| $polygon['coordinates'] === []
		) {
			throw new InvalidArgumentException(sprintf('Geo-fence "%s" needs a GeoJSON Polygon.', $name));
		}

		return $polygon;
	}//end polygonShape()

	/**
	 * The area of the outer ring minus the holes, in square metres.
	 *
	 * @param array<mixed> $rings The polygon's rings, the outer one first.
	 * @param string $name The geo-fence's name.
	 *
	 * @return float
	 *
	 * @throws InvalidArgumentException When a ring is not closed.
	 */
	private function polygonArea(array $rings, string $name): float {
		$area = 0.0;
		foreach ($rings as $ringIndex => $ring) {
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

		return $area;
	}//end polygonArea()

	/**
	 * Whether a ring is a list of at least four numeric positions that ends where it starts.
	 *
	 * @param mixed $ring The raw ring.
	 *
	 * @return bool
	 */
	private function isClosedRing(mixed $ring): bool {
		if ($this->isPositionList(ring: $ring) === false) {
			return false;
		}

		$first = $ring[0];
		$last = $ring[count($ring) - 1];

		return (float)$first[0] === (float)$last[0] && (float)$first[1] === (float)$last[1];
	}//end isClosedRing()

	/**
	 * Whether a value is a list of at least four [lon, lat] positions.
	 *
	 * @param mixed $ring The raw ring.
	 *
	 * @return bool
	 *
	 * @psalm-assert-if-true list<array{0: float|int|string, 1: float|int|string}> $ring
	 */
	private function isPositionList(mixed $ring): bool {
		if (is_array($ring) === false || array_is_list($ring) === false || count($ring) < 4) {
			return false;
		}

		return array_filter($ring, fn (mixed $position): bool => $this->isPosition(position: $position) === false) === [];
	}//end isPositionList()

	/**
	 * Whether a value is a position with a numeric longitude and latitude.
	 *
	 * @param mixed $position The raw position.
	 *
	 * @return bool
	 */
	private function isPosition(mixed $position): bool {
		return is_array($position) === true
			&& is_numeric($position[0] ?? null) === true
			&& is_numeric($position[1] ?? null) === true;
	}//end isPosition()
}//end class
