<?php

/**
 * Scenario tests for the geo-search body: a VNG Objects API style
 * `geometry.within` / `geometry.intersects` body, parsed by the real
 * parser and applied to listing rows by the real applier.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Geo
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Geo;

use OCA\OpenRegister\Search\Service\Geo\GeoFilterApplier;
use OCA\OpenRegister\Search\Service\Geo\GeoFilterParser;
use OCA\OpenRegister\Search\Service\Geo\GeoSpatialEvaluator;
use PHPUnit\Framework\TestCase;

/**
 * A geo-search body narrows rows the way the scenarios describe.
 */
class GeoSearchBodyScenarioTest extends TestCase {

	private GeoFilterParser $parser;

	private GeoFilterApplier $applier;

	protected function setUp(): void {
		parent::setUp();
		$this->parser = new GeoFilterParser();
		$this->applier = new GeoFilterApplier(new GeoSpatialEvaluator());
	}//end setUp()

	/**
	 * A row with a point at `locatie`.
	 *
	 * @param string $title Row title.
	 * @param float  $lon   Longitude.
	 * @param float  $lat   Latitude.
	 *
	 * @return array
	 */
	private function pointRow(string $title, float $lon, float $lat): array {
		return ['title' => $title, 'locatie' => ['type' => 'Point', 'coordinates' => [$lon, $lat]]];
	}//end pointRow()

	/**
	 * A row with a rectangular polygon at `grens`.
	 *
	 * @param string $title Row title.
	 * @param float  $west  West edge.
	 * @param float  $south South edge.
	 * @param float  $east  East edge.
	 * @param float  $north North edge.
	 *
	 * @return array
	 */
	private function polygonRow(string $title, float $west, float $south, float $east, float $north): array {
		return [
			'title' => $title,
			'grens' => [
				'type'        => 'Polygon',
				'coordinates' => [[[$west, $south], [$east, $south], [$east, $north], [$west, $north], [$west, $south]]],
			],
		];
	}//end polygonRow()

	/**
	 * Titles of the rows the body keeps.
	 *
	 * @param array $body The geo-search request body.
	 * @param array $rows The listing rows.
	 *
	 * @return string[]
	 */
	private function kept(array $body, array $rows): array {
		$filters = $this->parser->fromGeoSearchBody($body);
		return array_map(fn (array $row): string => $row['title'], $this->applier->applyAll($rows, $filters));
	}//end kept()

	/**
	 * The spec's own body: only the points inside the polygon come back.
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md#scenario-filter-objects-within-a-polygon-geometry-within
	 */
	public function testTheVngWithinBodyKeepsOnlyPointsInsideThePolygon(): void {
		$body = [
			'geometry' => [
				'within' => [
					'type'        => 'Polygon',
					'coordinates' => [[[4.8, 52.3], [5.0, 52.3], [5.0, 52.4], [4.8, 52.4], [4.8, 52.3]]],
				],
			],
		];
		$rows = [
			$this->pointRow('dam', 4.893, 52.373),
			$this->pointRow('utrecht', 5.12, 52.09),
			$this->pointRow('sloterdijk', 4.837, 52.389),
			$this->pointRow('haarlem', 4.636, 52.381),
		];

		$this->assertSame(['dam', 'sloterdijk'], $this->kept($body, $rows));
	}//end testTheVngWithinBodyKeepsOnlyPointsInsideThePolygon()

	/**
	 * Wijken that overlap or lie within the query polygon come back; a wijk
	 * completely outside does not.
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md#scenario-filter-objects-that-intersect-a-geometry
	 */
	public function testIntersectsKeepsOverlappingAndContainedWijkenOnly(): void {
		$body = [
			'geometry' => [
				'intersects' => [
					'type'        => 'Polygon',
					'coordinates' => [[[5.0, 52.0], [5.2, 52.0], [5.2, 52.2], [5.0, 52.2], [5.0, 52.0]]],
				],
			],
		];
		$rows = [
			$this->polygonRow('overlaps-west-edge', 4.9, 52.05, 5.05, 52.1),
			$this->polygonRow('inside', 5.05, 52.05, 5.1, 52.1),
			$this->polygonRow('far-away', 6.0, 53.0, 6.1, 53.1),
			$this->polygonRow('overlaps-north-edge', 5.1, 52.15, 5.15, 52.3),
		];

		$this->assertSame(['overlaps-west-edge', 'inside', 'overlaps-north-edge'], $this->kept($body, $rows));
	}//end testIntersectsKeepsOverlappingAndContainedWijkenOnly()

	/**
	 * A wijk that contains the whole query polygon intersects it too.
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md#scenario-filter-objects-that-intersect-a-geometry
	 */
	public function testAWijkContainingTheQueryPolygonIntersects(): void {
		$body = [
			'geometry' => [
				'intersects' => [
					'type'        => 'Polygon',
					'coordinates' => [[[5.05, 52.05], [5.06, 52.05], [5.06, 52.06], [5.05, 52.06], [5.05, 52.05]]],
				],
			],
		];
		$rows = [$this->polygonRow('big', 5.0, 52.0, 5.2, 52.2)];

		$this->assertSame(['big'], $this->kept($body, $rows));
	}//end testAWijkContainingTheQueryPolygonIntersects()
	/**
	 * Titles of the rows a `?geo.*` query keeps.
	 *
	 * @param array $params The query params.
	 * @param array $rows   The listing rows.
	 *
	 * @return string[]
	 */
	private function keptByQuery(array $params, array $rows): array {
		$filters = $this->parser->fromQueryParams($params);
		return array_map(fn (array $row): string => $row['title'], $this->applier->applyAll($rows, $filters));
	}//end keptByQuery()

	/**
	 * The spec's own `?geo.bbox=5.10,52.05,5.15,52.10`: only the points inside
	 * the box come back, one just past each edge does not.
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md#scenario-filter-objects-within-a-bounding-box
	 */
	public function testTheBboxQueryKeepsOnlyPointsInsideTheBox(): void {
		$rows = [
			$this->pointRow('centre', 5.12, 52.08),
			$this->pointRow('south-west corner', 5.10, 52.05),
			$this->pointRow('past west', 5.099, 52.08),
			$this->pointRow('past north', 5.12, 52.101),
			$this->pointRow('past east', 5.151, 52.08),
			$this->pointRow('near edge inside', 5.149, 52.099),
			$this->pointRow('no geometry', 0.0, 0.0),
		];
		unset($rows[6]['locatie']);

		$this->assertSame(
			['centre', 'south-west corner', 'near edge inside'],
			$this->keptByQuery(['geo.bbox' => '5.10,52.05,5.15,52.10'], $rows)
		);
	}//end testTheBboxQueryKeepsOnlyPointsInsideTheBox()

	/**
	 * The spec's own `?geo.near=5.12,52.09&geo.radius=500`: points within 500 m
	 * come back (0.001 degree of latitude is about 111 m), one at about 670 m
	 * does not.
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md#scenario-filter-objects-within-radius-of-a-point
	 */
	public function testTheNearQueryKeepsOnlyPointsWithinTheRadius(): void {
		$rows = [
			$this->pointRow('at the point', 5.12, 52.09),
			$this->pointRow('about 330 m north', 5.12, 52.093),
			$this->pointRow('about 670 m north', 5.12, 52.096),
			$this->pointRow('about 440 m south', 5.12, 52.086),
			$this->pointRow('utrecht far away', 5.20, 52.09),
		];

		$this->assertSame(
			['at the point', 'about 330 m north', 'about 440 m south'],
			$this->keptByQuery(['geo.near' => '5.12,52.09', 'geo.radius' => '500'], $rows)
		);
	}//end testTheNearQueryKeepsOnlyPointsWithinTheRadius()
}//end class
