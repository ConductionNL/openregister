<?php

/**
 * OpenRegister VersionsController actions bundle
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

use OCP\IRequest;

/**
 * The draft, promotion and preview actions behind VersionsController, built from its services.
 *
 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
 */
final class VersionsActions {
	/**
	 * Draft listing, creation, reading, updating and discarding.
	 *
	 * @var VersionsDraftActions
	 */
	public readonly VersionsDraftActions $drafts;

	/**
	 * Promotion of a draft to the published object.
	 *
	 * @var VersionsPromotion
	 */
	public readonly VersionsPromotion $promotion;

	/**
	 * Preview links for a draft.
	 *
	 * @var VersionsPreview
	 */
	public readonly VersionsPreview $preview;

	/**
	 * Build the three actions.
	 *
	 * @param IRequest                   $request  The request the actions read their parameters from.
	 * @param VersionsObjectLookup       $lookup   Finds the caller and the object a route names.
	 * @param VersionsControllerServices $services Drafts, promotion and preview links.
	 */
	public function __construct(IRequest $request, VersionsObjectLookup $lookup, VersionsControllerServices $services) {
		$this->drafts    = new VersionsDraftActions(services: $services, request: $request);
		$this->promotion = new VersionsPromotion(services: $services, lookup: $lookup);
		$this->preview   = new VersionsPreview(services: $services, request: $request);
	}//end __construct()
}//end class
