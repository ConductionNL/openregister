<?php

/**
 * What a bulk action did, or would do, to one object, as its readers see it.
 *
 * The bulk job executor records outcomes and reads them back; it never needs
 * to know which class carries one. {@see BulkActionResult} is the outcome a
 * bulk action returns.
 *
 * @category BulkAction
 * @package  OCA\OpenRegister\BulkAction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BulkAction;

/**
 * An immutable per-object outcome.
 *
 * @spec openspec/specs/bulk-action-jobs/spec.md
 */
interface BulkActionOutcomeInterface {
	/**
	 * The action would apply, or did apply, to this object.
	 *
	 * @var string
	 */
	public const OUTCOME_APPLIED = 'applied';

	/**
	 * The action does not apply to this object, and says why (D-3).
	 *
	 * @var string
	 */
	public const OUTCOME_SKIPPED = 'skipped';

	/**
	 * The actor may not write this object, and the rule that refused it is
	 * named. A refusal is never reported as a skip (D-3).
	 *
	 * @var string
	 */
	public const OUTCOME_REFUSED = 'refused';

	/**
	 * The write threw, and the message is kept.
	 *
	 * @var string
	 */
	public const OUTCOME_FAILED = 'failed';

	/**
	 * The outcome name.
	 *
	 * @return string One of the OUTCOME_* constants.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function getOutcome(): string;

	/**
	 * The reason behind the outcome.
	 *
	 * @return string|null The reason, or null when the outcome needs none.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function getReason(): ?string;

	/**
	 * Whether this outcome counts as a write.
	 *
	 * @return bool True when the action applied.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function isApplied(): bool;
}//end interface
