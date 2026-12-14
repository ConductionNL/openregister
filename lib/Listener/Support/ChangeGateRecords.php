<?php

/**
 * OpenRegister change gate records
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

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectDraftsInterface;

/**
 * The schema lookup and the pending-change store a change gate reads and writes.
 *
 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
 */
final readonly class ChangeGateRecords {
	/**
	 * Bundle the services.
	 *
	 * @param SchemaMapperInterface $schemas Resolves the written object's schema.
	 * @param ObjectDraftsInterface $drafts  Stores, finds, merges and discards the pending changes (draft versions).
	 *
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
	 */
	public function __construct(
		public SchemaMapperInterface $schemas,
		public ObjectDraftsInterface $drafts,
	) {
	}//end __construct()
}//end class
