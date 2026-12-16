<?php

/**
 * OpenRegister held change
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

/**
 * A gated write judged against one change gate: the write, the chain whose gate judges it and the fields it changes.
 *
 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
 */
final readonly class HeldChange {
	/**
	 * Constructor.
	 *
	 * @param GatedWrite           $write    The pre-write event, the operation and the object as written and as stored.
	 * @param string               $chainKey The chain whose change gate judges the write.
	 * @param array<string, mixed> $changes  The changed fields and their new values.
	 *
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
	 */
	public function __construct(
		public GatedWrite $write,
		public string $chainKey,
		public array $changes,
	) {
	}//end __construct()
}//end class
