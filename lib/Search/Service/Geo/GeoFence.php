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
	 * A geo-fence.
	 *
	 * @param string $name The geo-fence's name, unique on its schema.
	 * @param string $property The schema's geo property the geo-fence watches.
	 * @param array<string,mixed> $polygon The GeoJSON Polygon geometry.
	 * @param list<string> $eventTypes The event types it fires: create, enter, exit.
	 * @param string $boundaryId The id of the boundary, the name when none is given.
	 */
	public function __construct(
		public readonly string $name,
		public readonly string $property,
		public readonly array $polygon,
		public readonly array $eventTypes,
		public readonly string $boundaryId,
	) {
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
