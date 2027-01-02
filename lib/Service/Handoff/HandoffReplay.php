<?php

/**
 * HandoffReplay — what the queue drain replays a parked entry through.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Handoff
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Handoff;

/**
 * The handoff execution a parked entry replays, and the audit writer that records its dequeue.
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 *   (Scenario: No provider installed, queue mode)
 */
final readonly class HandoffReplay {

	/**
	 * Bundle the collaborators.
	 *
	 * @param HandoffAuditWriter        $auditWriter The audit row writer for the dequeue.
	 * @param HandoffExecutionInterface $handoffs    The handoff execution a parked entry replays.
	 */
	public function __construct(
		public HandoffAuditWriter $auditWriter,
		public HandoffExecutionInterface $handoffs,
	) {
	}//end __construct()
}//end class
