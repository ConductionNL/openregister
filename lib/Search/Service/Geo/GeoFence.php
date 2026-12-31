<?php

/**
 * OpenRegister geo-fence declared on a schema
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
 * One geo-fence a schema declares: a named polygon over one geo property.
 *
 * @spec openspec/changes/geo-fence-create-events/specs/geo-metadata-kaart/spec.md#scenario-define-a-geo-fence-on-a-schema
 */
final class GeoFence {
	/**
	 * The schema's geo property the geo-fence watches.
	 *
	 * @var string
	 */
	public readonly string $property;

	/**
	 * The GeoJSON Polygon geometry.
	 *
	 * @var array<string,mixed>
	 */
	public readonly array $polygon;

	/**
	 * The event types it fires: create, enter, exit.
	 *
	 * @var list<string>
	 */
	public readonly array $eventTypes;

	/**
	 * The id of the boundary, the name when none is given.
	 *
	 * @var string
	 */
	public readonly string $boundaryId;

	/**
	 * A geo-fence.
	 *
	 * @param string $name The geo-fence's name, unique on its schema.
	 * @param array{property: string, polygon: array<string,mixed>, eventTypes: list<string>, boundaryId: string} $declaration The validated declaration.
	 */
	public function __construct(
		public readonly string $name,
		array $declaration,
	) {
		$this->property = $declaration['property'];
		$this->polygon = $declaration['polygon'];
		$this->eventTypes = $declaration['eventTypes'];
		$this->boundaryId = $declaration['boundaryId'];
	}//end __construct()

	/**
	 * Whether the geo-fence fires the given event type.
	 *
	 * @param string $eventType One of create, enter or exit.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/geo-fence-create-events/specs/geo-metadata-kaart/spec.md#scenario-trigger-event-on-object-creation-within-a-geo-fence
	 */
	public function fires(string $eventType): bool {
		return in_array($eventType, $this->eventTypes, true);
	}//end fires()
}//end class
