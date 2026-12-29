<?php

/**
 * When a ceiling's window rolls, and the time of the call.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Middleware
 * @package  OCA\OpenRegister\Middleware\Exception
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Middleware\Exception;

/**
 * The unix time the ceiling's window rolls and the unix time of the call that went over it.
 *
 * @spec openspec/specs/api-surface-governance/spec.md#requirement-every-api-call-records-its-caller-and-a-caller-carries-a-limit-and-an-address-binding-req-avs-003
 */
final readonly class CeilingClock {

	/**
	 * Constructor.
	 *
	 * @param int $resetAt The unix time the window rolls.
	 * @param int $now     The current unix time.
	 */
	public function __construct(
		public int $resetAt,
		public int $now,
	) {
	}//end __construct()
}//end class
