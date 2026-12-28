<?php

/**
 * OpenRegister archival review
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

/**
 * The review of a destruction list: its sign-off, its outcomes and the refresh of its link conflicts.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
final class ArchivalReview {
	/**
	 * Bundle the services.
	 *
	 * @param ArchivalReviewOutcomes              $outcomes        The review and its outcomes.
	 * @param DestructionListConflictRefresh|null $conflictRefresh Recomputes the entries' link conflicts on a read; none when null.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function __construct(
		public readonly ArchivalReviewOutcomes $outcomes,
		public readonly ?DestructionListConflictRefresh $conflictRefresh = null,
	) {
	}//end __construct()
}//end class
