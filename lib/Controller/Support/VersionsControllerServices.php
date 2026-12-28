<?php

/**
 * OpenRegister VersionsController services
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

use OCA\OpenRegister\Service\Object\DraftPromoter;
use OCA\OpenRegister\Service\Object\DraftService;
use OCA\OpenRegister\Service\Object\VersionComparison;
use OCA\OpenRegister\Service\Sharing\AccessLinkServiceInterface;

/**
 * What VersionsController does to drafts, wired by DI autowiring.
 *
 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
 */
final class VersionsControllerServices {
	/**
	 * Bundle the services.
	 *
	 * @param DraftService               $drafts     Owns the drafts and who may touch them.
	 * @param DraftPromoter              $promoter   Makes a draft the published version.
	 * @param AccessLinkServiceInterface $links      Mints the preview link.
	 * @param VersionComparison          $comparison Compares two versions of an object.
	 */
	public function __construct(
		public readonly DraftService $drafts,
		public readonly DraftPromoter $promoter,
		public readonly AccessLinkServiceInterface $links,
		public readonly VersionComparison $comparison,
	) {
	}//end __construct()
}//end class
