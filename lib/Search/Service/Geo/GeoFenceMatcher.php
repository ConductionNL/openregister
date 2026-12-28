<?php

/**
 * OpenRegister geo-fence matcher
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

/**
 * Finds the geo-fences an object's location falls inside.
 *
 * The point-in-polygon test is GeoSpatialEvaluator's `within` match, so a
 * geo-fence and a map search agree on what is inside.
 *
 * @spec openspec/changes/geo-fence-create-events/specs/geo-metadata-kaart/spec.md#scenario-trigger-event-on-object-creation-within-a-geo-fence
 * @spec openspec/changes/geo-fence-create-events/specs/geo-metadata-kaart/spec.md#scenario-multiple-overlapping-geo-fences
 */
class GeoFenceMatcher {
	/**
	 * Build the matcher.
	 *
	 * @param GeoSpatialEvaluator $evaluator The shared spatial evaluator.
	 * @param GeoFilterApplier    $applier   Reads the GeoJSON value of a property.
	 */
	public function __construct(
		private readonly GeoSpatialEvaluator $evaluator,
		private readonly GeoFilterApplier $applier,
	) {
	}//end __construct()

	/**
	 * The geo-fences that fire the event type and contain the object's location.
	 *
	 * @param array<string,mixed> $objectData The object's data.
	 * @param list<GeoFence>      $fences     The schema's geo-fences.
	 * @param string              $eventType  The event type, for example create.
	 *
	 * @return list<GeoFence> Every matching geo-fence, in declaration order.
	 */
	public function matching(array $objectData, array $fences, string $eventType): array {
		$matches = [];
		foreach ($fences as $fence) {
			if ($fence->fires($eventType) === false) {
				continue;
			}

			$geometry = $this->applier->extractGeometry(row: $objectData, property: $fence->property);
			if ($geometry === null) {
				continue;
			}

			$within = GeoFilter::fromWithinGeometry($fence->polygon, $fence->property);
			if ($this->evaluator->matches($geometry, $within) === true) {
				$matches[] = $fence;
			}
		}

		return $matches;
	}//end matching()
}//end class
