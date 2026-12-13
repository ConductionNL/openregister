<?php

/**
 * OpenRegister AutomationRecordWindow
 *
 * The time range a read of automation run records covers.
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

use DateTime;

/**
 * The time range of an {@see AutomationRecordFilter}; a null end is open.
 *
 * @spec openspec/changes/automation-run-records/specs/notificatie-engine/spec.md
 */
final class AutomationRecordWindow {

	/**
	 * Constructor.
	 *
	 * @param DateTime|null $since The earliest moment (inclusive).
	 * @param DateTime|null $until The latest moment (inclusive).
	 *
	 * @spec openspec/changes/automation-run-records/specs/notificatie-engine/spec.md
	 */
	public function __construct(
		public readonly ?DateTime $since = null,
		public readonly ?DateTime $until = null,
	) {
	}//end __construct()
}//end class
