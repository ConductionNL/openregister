<?php

/**
 * OpenRegister gated write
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;

/**
 * A create or update a change gate judges: its pre-write event, the operation and the object before and after.
 *
 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
 */
final readonly class GatedWrite {
	/**
	 * Constructor.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event     The pre-write event.
	 * @param string                                  $operation `create` or `update`.
	 * @param ObjectEntity                            $written   The object as it would be stored.
	 * @param ObjectEntity|null                       $stored    The stored object, null for a create.
	 *
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
	 */
	public function __construct(
		public ObjectCreatingEvent|ObjectUpdatingEvent $event,
		public string $operation,
		public ObjectEntity $written,
		public ?ObjectEntity $stored,
	) {
	}//end __construct()
}//end class
