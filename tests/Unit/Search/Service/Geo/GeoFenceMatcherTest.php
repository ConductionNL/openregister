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
	private GeoFenceMatcher $matcher;

	protected function setUp(): void {
		$evaluator = new GeoSpatialEvaluator();
		$this->matcher = new GeoFenceMatcher($evaluator, new GeoFilterApplier($evaluator));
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

	public function testAnObjectInsideAGeoFenceMatchesIt(): void {
		$north = $this->fence('district-north', 4.88, 52.38, 4.92, 52.40);

		$matches = $this->matcher->matching($this->report(4.90, 52.39), $this->matcher->firing([$north], 'create'));

		$this->assertSame([$north], $matches);
	}

	public function testAnObjectOutsideMatchesNothing(): void {
		$north = $this->fence('district-north', 4.88, 52.38, 4.92, 52.40);

		$this->assertSame([], $this->matcher->matching($this->report(4.90, 52.35), $this->matcher->firing([$north], 'create')));
	}

	public function testOverlappingGeoFencesBothMatchInDeclarationOrder(): void {
		$centre = $this->fence('district-centre', 4.87, 52.36, 4.91, 52.38);
		$zone = $this->fence('low-emission-zone', 4.89, 52.37, 4.93, 52.39);
		$west = $this->fence('district-west', 4.80, 52.36, 4.85, 52.38);

		$matches = $this->matcher->matching($this->report(4.90, 52.375), $this->matcher->firing([$centre, $west, $zone], 'create'));

		$this->assertSame(['district-centre', 'low-emission-zone'], array_map(static fn (GeoFence $f): string => $f->name, $matches));
	}

	public function testAGeoFenceThatDoesNotListTheEventTypeIsSkipped(): void {
		$exitOnly = $this->fence('district-north', 4.88, 52.38, 4.92, 52.40, ['enter', 'exit']);

		$this->assertSame([], $this->matcher->matching($this->report(4.90, 52.39), $this->matcher->firing([$exitOnly], 'create')));
	}

	public function testAnObjectWithoutALocationMatchesNothing(): void {
		$north = $this->fence('district-north', 4.88, 52.38, 4.92, 52.40);

		$this->assertSame([], $this->matcher->matching(['title' => 'No place'], $this->matcher->firing([$north], 'create')));
		$this->assertSame([], $this->matcher->matching(['location' => 'Damrak 1'], $this->matcher->firing([$north], 'create')));
	}
}
