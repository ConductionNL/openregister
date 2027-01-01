<?php

/**
 * AuditSealCaps: the row and time caps of one seal pass.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

use OCP\AppFramework\Utility\ITimeFactory;

/**
 * The most rows a seal pass may seal and the unix time it must stop by.
 *
 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-the-scheduled-seal-job-shall-be-hard-bounded-per-invocation
 */
final readonly class AuditSealCaps {
	/**
	 * Constructor.
	 *
	 * @param int      $maxRows  Most rows to seal.
	 * @param int|null $deadline The unix time to stop at, or null for no time cap.
	 */
	public function __construct(
		public int $maxRows,
		public ?int $deadline,
	) {
	}//end __construct()

	/**
	 * Which cap stops the pass, if any.
	 *
	 * @param int          $sealed Rows sealed so far.
	 * @param ITimeFactory $time   The clock, read only when there is a time cap.
	 *
	 * @return string|null `row-cap`, `time-cap`, or null to carry on.
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-the-scheduled-seal-job-shall-be-hard-bounded-per-invocation
	 */
	public function reached(int $sealed, ITimeFactory $time): ?string {
		if ($sealed >= $this->maxRows) {
			return 'row-cap';
		}

		if ($this->deadline !== null && $time->getTime() >= $this->deadline) {
			return 'time-cap';
		}

		return null;
	}//end reached()
}//end class
