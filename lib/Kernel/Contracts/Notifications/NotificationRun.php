<?php
/**
 * NotificationRun: the outcome of one notification rule evaluation, to be recorded.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Notifications
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/automation-run-records/design.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Notifications;

/**
 * One evaluated notification rule, as its automation run record states it: what ran, and how it ended.
 *
 * @spec openspec/changes/automation-run-records/design.md
 */
final class NotificationRun {

	/**
	 * Constructor.
	 *
	 * @param NotificationRunSubject $subject The rule and the object and event it fired for.
	 * @param NotificationRunResult  $result  The outcome, its reason and the per-channel counts.
	 *
	 * @spec openspec/changes/automation-run-records/design.md
	 */
	public function __construct(
		public readonly NotificationRunSubject $subject,
		public readonly NotificationRunResult $result,
	) {
	}//end __construct()
}//end class
