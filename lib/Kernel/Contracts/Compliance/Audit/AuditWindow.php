<?php

/**
 * AuditWindow: the stretch of time an own-activity read covers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Compliance\Audit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/own-audit-activity/specs/audit-trail-immutable/spec.md#requirement-a-users-own-entries-can-be-read-in-process-for-one-day
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Compliance\Audit;

use DateTimeImmutable;
use DateTimeZone;

/**
 * [from, until) as two moments; the database holds UTC.
 *
 * @spec openspec/changes/own-audit-activity/specs/audit-trail-immutable/spec.md#requirement-a-users-own-entries-can-be-read-in-process-for-one-day
 */
final class AuditWindow {

	/**
	 * Constructor.
	 *
	 * @param DateTimeImmutable $from  First moment included.
	 * @param DateTimeImmutable $until First moment not included.
	 */
	public function __construct(
		public readonly DateTimeImmutable $from,
		public readonly DateTimeImmutable $until,
	) {
	}//end __construct()

	/**
	 * The first moment included, as the database writes it.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/own-audit-activity/specs/audit-trail-immutable/spec.md#requirement-a-users-own-entries-can-be-read-in-process-for-one-day
	 */
	public function start(): string {
		return $this->from->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
	}//end start()

	/**
	 * The first moment not included, as the database writes it.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/own-audit-activity/specs/audit-trail-immutable/spec.md#requirement-a-users-own-entries-can-be-read-in-process-for-one-day
	 */
	public function end(): string {
		return $this->until->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
	}//end end()
}//end class
