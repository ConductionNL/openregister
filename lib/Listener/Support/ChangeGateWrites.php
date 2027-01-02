<?php

/**
 * OpenRegister change gate writes
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener\Support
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

namespace OCA\OpenRegister\Listener\Support;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;

/**
 * What a change gate writes: the object write path an approved change is applied through, and the audit of held changes.
 *
 * @spec openspec/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
 */
final readonly class ChangeGateWrites {
	/**
	 * Bundle the writers.
	 *
	 * @param ObjectOperationsInterface|null $objects The object write path an approved change is applied through.
	 * @param HeldChangeAudit|null           $audit   Records each held change and its rejection on the record's audit trail.
	 *
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
	 */
	public function __construct(
		public ?ObjectOperationsInterface $objects = null,
		public ?HeldChangeAudit $audit = null,
	) {
	}//end __construct()
}//end class
