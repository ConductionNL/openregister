<?php

/**
 * OpenRegister geo services
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\Core\SpatialFilterInterface;
use OCA\OpenRegister\Service\Geo\PdokGeocoderInterface;

/**
 * Geo filter parsing and applying, and geocoding; each is null when absent.
 *
 * GeoJSON and WFS feature building moved with their endpoints to the Search GeoController.
 *
 * @spec openspec/specs/geo-metadata-kaart/spec.md
 */
final class GeoServices {
	/**
	 * Bundle the services.
	 *
	 * @param ?SpatialFilterInterface $spatialFilter Parses geo filters and post-filters rows by them.
	 * @param ?PdokGeocoderInterface  $pdokGeocoder  The geocoder.
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md
	 */
	public function __construct(
		public readonly ?SpatialFilterInterface $spatialFilter = null,
		public readonly ?PdokGeocoderInterface $pdokGeocoder = null,
	) {
	}//end __construct()
}//end class
