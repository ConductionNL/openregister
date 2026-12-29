<?php

/**
 * The optional archival checks retention asks before it destroys: the inherited appraisal and the link conflicts.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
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

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Service\Archival\DestructionListLinkConflicts;
use OCA\OpenRegister\Service\Archival\InheritedAppraisal;

/**
 * The optional archival checks retention asks before it destroys.
 *
 * Either may be absent: without the inherited appraisal no object is held back for
 * a permanently kept ancestor, and without the link conflicts a new destruction
 * list records none.
 *
 * @spec openspec/specs/retention-management/spec.md
 */
final class RetentionArchivalChecks {
	/**
	 * Bundle the checks.
	 *
	 * @param InheritedAppraisal|null           $inherited     Holds an object back while a declared ancestor is kept permanently.
	 * @param DestructionListLinkConflicts|null $linkConflicts Finds each new list entry's link conflicts; null records none.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function __construct(
		public readonly ?InheritedAppraisal $inherited=null,
		public readonly ?DestructionListLinkConflicts $linkConflicts=null,
	) {
	}//end __construct()
}//end class
