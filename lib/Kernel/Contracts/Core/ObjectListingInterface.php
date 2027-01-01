<?php
/**
 * ObjectListingInterface: the object API's listing, for an endpoint of another area that reshapes it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\AppFramework\Http\Response;

/**
 * The listing `GET /api/objects/{register}/{schema}` answers for the current request.
 *
 * The geo endpoints (Search) build GeoJSON, WFS and geo-search answers from exactly the
 * rows the object listing (Core) lets the caller read, so they can never widen access.
 * Core answers with its own listing, RBAC, multitenancy, purpose binding and refusals
 * included.
 *
 * @spec openspec/specs/geo-metadata-kaart/spec.md REQ-GEO-008
 */
interface ObjectListingInterface {

	/**
	 * The listing of a register and schema, with the named request parameters not read as filters.
	 *
	 * @param string                    $register       Register slug or id.
	 * @param string                    $schema         Schema slug or id.
	 * @param ObjectOperationsInterface $objectService  The object service of the request.
	 * @param list<string>              $withheldParams Request parameters that say where to search, not what to list.
	 *
	 * @return Response The listing: a JSON response, or a refusal, as the listing endpoint answers it.
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geomap-002-records-with-a-geometry-can-be-seen-and-searched-on-a-map
	 */
	public function renderScopedListing(
		string $register,
		string $schema,
		ObjectOperationsInterface $objectService,
		array $withheldParams=[]
	): Response;
}//end interface
