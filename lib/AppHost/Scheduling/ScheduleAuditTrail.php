<?php

/**
 * OpenRegister AppHost: records whose rights an application's schedule runs with.
 *
 * Publishing as someone else changes that identity, so each change lands on the
 * application's audit trail with the previous user, the new user and the time.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\AppHost\Scheduling
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/apphost-scheduling/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost\Scheduling;

use OCA\OpenRegister\Kernel\Contracts\Compliance\ObjectAuditLineInterface;

/**
 * Writes the audit entry for a changed schedule identity.
 *
 * @spec openspec/specs/apphost-scheduling/spec.md
 */
class ScheduleAuditTrail {
	/**
	 * The audit action of a changed identity.
	 */
	public const ACTION = 'schedule.run_as_changed';

	/**
	 * Constructor.
	 *
	 * @param ObjectAuditLineInterface $audit The audit trail, which builds, dates and stores the line.
	 */
	public function __construct(
		private readonly ObjectAuditLineInterface $audit,
	) {
	}//end __construct()

	/**
	 * Record that a schedule is about to run as its publisher.
	 *
	 * The line is on the application, by the publisher, now.
	 *
	 * @param CompiledScheduleFlow $compiled The flow about to be written.
	 * @param string|null $previous The identity before, or null for a new schedule.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/apphost-scheduling/spec.md
	 */
	public function recordRunAs(CompiledScheduleFlow $compiled, ?string $previous): void {
		$this->audit->recordObjectLine(
			object: $compiled->release->application,
			action: self::ACTION,
			user: $compiled->release->publisher,
			changed: ['schedule' => $compiled->schedule->id, 'from' => $previous, 'to' => $compiled->release->publisher]
		);
	}//end recordRunAs()
}//end class
