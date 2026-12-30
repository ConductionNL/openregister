<?php

/**
 * Tests for the geo-fence matcher.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Geo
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

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Geo;

use OCA\OpenRegister\Search\Service\Geo\GeoFence;
use OCA\OpenRegister\Search\Service\Geo\GeoFenceMatcher;
use OCA\OpenRegister\Search\Service\Geo\GeoFilterApplier;
use OCA\OpenRegister\Search\Service\Geo\GeoSpatialEvaluator;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/geo-fence-create-events/specs/geo-metadata-kaart/spec.md#scenario-trigger-event-on-object-creation-within-a-geo-fence
 * @spec openspec/changes/geo-fence-create-events/specs/geo-metadata-kaart/spec.md#scenario-multiple-overlapping-geo-fences
 */
class GeoFenceMatcherTest extends TestCase {
	/**
	 * The object under test.
	 *
	 * @var GeoFenceMatcher
	 */
	private GeoFenceMatcher $matcher;

	/**
	 * Build the object under test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$evaluator = new GeoSpatialEvaluator();
		$this->matcher = new GeoFenceMatcher(evaluator: $evaluator, applier: new GeoFilterApplier(evaluator: $evaluator));
	}

	/**
	 * A geo-fence over a lon/lat box.
	 *
	 * @param string       $name   Its name.
	 * @param float        $west   West edge.
	 * @param float        $south  South edge.
	 * @param float        $east   East edge.
	 * @param float        $north  North edge.
	 * @param list<string> $events Its event types.
	 *
	 * @return GeoFence
	 */
	private function fence(string $name, float $west, float $south, float $east, float $north, array $events = ['create']): GeoFence {
		return new GeoFence(
			name: $name,
			declaration: [
				'property'   => 'location',
				'polygon'    => [
					'type' => 'Polygon',
					'coordinates' => [[[$west, $south], [$east, $south], [$east, $north], [$west, $north], [$west, $south]]],
				],
				'eventTypes' => $events,
				'boundaryId' => $name . '-id',
			],
		);
	}

	/**
	 * An object whose location is a GeoJSON point.
	 *
	 * @param float $lon Longitude.
	 * @param float $lat Latitude.
	 *
	 * @return array<string,mixed>
	 */
	private function report(float $lon, float $lat): array {
		return ['title' => 'Broken streetlight', 'location' => ['type' => 'Point', 'coordinates' => [$lon, $lat]]];
	}

	/**
	 * An object inside a geo-fence matches it.
	 *
	 * @return void
	 */
	public function testAnObjectInsideAGeoFenceMatchesIt(): void {
		$north = $this->fence(name: 'district-north', west: 4.88, south: 52.38, east: 4.92, north: 52.40);

		$matches = $this->matcher->matching($this->report(lon: 4.90, lat: 52.39), $this->matcher->firing([$north], 'create'));

		$this->assertSame(expected: [$north], actual: $matches);
	}

	/**
	 * An object outside matches nothing.
	 *
	 * @return void
	 */
	public function testAnObjectOutsideMatchesNothing(): void {
		$north = $this->fence(name: 'district-north', west: 4.88, south: 52.38, east: 4.92, north: 52.40);

		$this->assertSame(expected: [], actual: $this->matcher->matching($this->report(lon: 4.90, lat: 52.35), $this->matcher->firing([$north], 'create')));
	}

	/**
	 * Overlapping geo-fences both match in declaration order.
	 *
	 * @return void
	 */
	public function testOverlappingGeoFencesBothMatchInDeclarationOrder(): void {
		$centre = $this->fence(name: 'district-centre', west: 4.87, south: 52.36, east: 4.91, north: 52.38);
		$zone = $this->fence(name: 'low-emission-zone', west: 4.89, south: 52.37, east: 4.93, north: 52.39);
		$west = $this->fence(name: 'district-west', west: 4.80, south: 52.36, east: 4.85, north: 52.38);

		$matches = $this->matcher->matching($this->report(lon: 4.90, lat: 52.375), $this->matcher->firing([$centre, $west, $zone], 'create'));

		$this->assertSame(expected: ['district-centre', 'low-emission-zone'], actual: array_map(static fn (GeoFence $f): string => $f->name, $matches));
	}

	/**
	 * A geo-fence that does not list the event type is skipped.
	 *
	 * @return void
	 */
	public function testAGeoFenceThatDoesNotListTheEventTypeIsSkipped(): void {
		$exitOnly = $this->fence(name: 'district-north', west: 4.88, south: 52.38, east: 4.92, north: 52.40, events: ['enter', 'exit']);

		$firing = $this->matcher->firing([$exitOnly], 'create');
		$this->assertSame(expected: [], actual: $this->matcher->matching($this->report(lon: 4.90, lat: 52.39), $firing));
	}

	/**
	 * An object without a location matches nothing.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutALocationMatchesNothing(): void {
		$north = $this->fence(name: 'district-north', west: 4.88, south: 52.38, east: 4.92, north: 52.40);

		$this->assertSame(expected: [], actual: $this->matcher->matching(['title' => 'No place'], $this->matcher->firing([$north], 'create')));
		$this->assertSame(expected: [], actual: $this->matcher->matching(['location' => 'Damrak 1'], $this->matcher->firing([$north], 'create')));
	}
}
