<?php

/**
 * GeoRequestParams — the query params of a GeoJSON or WFS export request.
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
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/geo-metadata-kaart/spec.md REQ-GEO-008
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Geo;

/**
 * Reads `geo.property`, `_fields` and the WFS feature cap from request params,
 * and gives them as the feature shape of a GeoJSON export or a WFS GetFeature request.
 *
 * @spec openspec/specs/geo-metadata-kaart/spec.md REQ-GEO-008
 */
final class GeoRequestParams {
	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $params The request params.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly array $params,
	) {
	}//end __construct()

	/**
	 * The feature shape of a GeoJSON export: the geo property, the `_fields` allow-list, and the area.
	 *
	 * @return FeatureShape The shape.
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md REQ-GEO-008
	 */
	public function featureShape(): FeatureShape {
		return new FeatureShape(geoProperty: $this->geoProperty(), fields: $this->fields(), includeArea: true);
	}//end featureShape()

	/**
	 * The WFS GetFeature request: the geo property and the feature cap.
	 *
	 * @return GetFeatureRequest The request.
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md REQ-GEO-008
	 */
	public function getFeatureRequest(): GetFeatureRequest {
		return new GetFeatureRequest(geoProperty: $this->geoProperty(), maxFeatures: $this->maxFeatures());
	}//end getFeatureRequest()

	/**
	 * The `geo.property` request param.
	 *
	 * @return string|null The property, or null when not given.
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md REQ-GEO-008
	 */
	public function geoProperty(): ?string {
		if (isset($this->params['geo.property']) === false) {
			return null;
		}

		return (string) $this->params['geo.property'];
	}//end geoProperty()

	/**
	 * The feature cap of a WFS request: `count`, or else `maxFeatures`.
	 *
	 * @return int|null The cap, or null when none is given or it is not numeric.
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md REQ-GEO-008
	 */
	public function maxFeatures(): ?int {
		$rawMax = ($this->params['count'] ?? ($this->params['maxFeatures'] ?? null));
		if (is_numeric($rawMax) === true) {
			return (int) $rawMax;
		}

		return null;
	}//end maxFeatures()

	/**
	 * The `?_fields=a,b,c` allow-list as an array (null = all).
	 *
	 * @return string[]|null The field names, or null for all.
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md REQ-GEO-008
	 */
	public function fields(): ?array {
		$raw = ($this->params['_fields'] ?? null);
		if ($raw === null || $raw === '') {
			return null;
		}

		if (is_array($raw) === true) {
			return array_values(array_map('strval', $raw));
		}

		return array_values(array_filter(array_map('trim', explode(',', (string) $raw)), fn ($v) => $v !== ''));
	}//end fields()
}//end class
