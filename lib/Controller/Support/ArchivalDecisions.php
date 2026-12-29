<?php

/**
 * OpenRegister archival domain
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

use OCA\OpenRegister\Service\Archival\DestructionListConflictRefresh;
use OCA\OpenRegister\Service\Archival\DestructionReviewServiceInterface;
use OCA\OpenRegister\Service\Archival\DestructionServiceInterface;
use OCA\OpenRegister\Service\Archival\LegalHoldServiceInterface;
use OCA\OpenRegister\Service\Archival\ReviewOutcomeServiceInterface;

/**
 * The domain services of the archival API.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
final class ArchivalDecisions {

	/**
	 * Destruction service.
	 *
	 * @var DestructionServiceInterface
	 */
	public readonly DestructionServiceInterface $destructionService;

	/**
	 * Legal hold service.
	 *
	 * @var LegalHoldServiceInterface
	 */
	public readonly LegalHoldServiceInterface $legalHoldService;

	/**
	 * Assignment, sign-off and the decision history.
	 *
	 * @var DestructionReviewServiceInterface
	 */
	public readonly DestructionReviewServiceInterface $reviews;

	/**
	 * Carries an answer out against the record.
	 *
	 * @var ReviewOutcomeServiceInterface
	 */
	public readonly ReviewOutcomeServiceInterface $outcomes;

	/**
	 * Recomputes the entries' link conflicts on a read; none when null.
	 *
	 * @var DestructionListConflictRefresh|null
	 */
	public readonly ?DestructionListConflictRefresh $conflictRefresh;

	/**
	 * Bundle the services.
	 *
	 * @param ArchivalDestruction $destruction The destruction and legal hold services.
	 * @param ArchivalReview      $review      The review, its outcomes and the conflict refresh.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function __construct(ArchivalDestruction $destruction, ArchivalReview $review) {
		$this->destructionService = $destruction->destructionService;
		$this->legalHoldService   = $destruction->legalHoldService;
		$this->reviews            = $review->outcomes->reviews;
		$this->outcomes           = $review->outcomes->outcomes;
		$this->conflictRefresh    = $review->conflictRefresh;
	}//end __construct()
}//end class
