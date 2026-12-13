<?php

/**
 * OpenRegister AutomationRecordPage
 *
 * The page a read of automation run records returns.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/automation-run-records/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

/**
 * The page of an {@see AutomationRecordFilter}.
 *
 * @spec openspec/changes/automation-run-records/specs/notificatie-engine/spec.md
 */
final class AutomationRecordPage {

	/**
	 * Constructor.
	 *
	 * @param int $limit  The page size.
	 * @param int $offset The page start.
	 *
	 * @spec openspec/changes/automation-run-records/specs/notificatie-engine/spec.md
	 */
	public function __construct(
		public readonly int $limit = AutomationRecordFilter::DEFAULT_LIMIT,
		public readonly int $offset = 0,
	) {
	}//end __construct()
}//end class
