<?php

/**
 * MandateQuestion: which verb is asked of which person.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Value
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Value;

/**
 * The verb asked and the person it is asked about, as
 * {@see \OCA\OpenRegister\Kernel\Contracts\MandateEvidenceInterface::evidence()} takes them.
 *
 * @spec openspec/changes/archive/2026-12-05-tasks-delegation-and-substitution/specs/flow-tasks/spec.md#requirement-a-delegate-must-hold-the-tasks-mandate
 */
final readonly class MandateQuestion {

	/**
	 * Bundle the question.
	 *
	 * @param string $verb The verb asked.
	 * @param string $uid  The person asked about.
	 */
	public function __construct(
		public string $verb,
		public string $uid,
	) {
	}//end __construct()
}//end class
