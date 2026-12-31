<?php

/**
 * A caller's call that went over its administered ceiling.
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
 * The ceiling a caller went over, the window it applies over, when that window rolls, and the time of the call.
 *
 * @category Middleware
 * @package  OCA\OpenRegister\Middleware\Exception
 *
 * @spec openspec/specs/api-surface-governance/spec.md#requirement-every-api-call-records-its-caller-and-a-caller-carries-a-limit-and-an-address-binding-req-avs-003
 */
final class CeilingBreach {

	/**
	 * The administered ceiling.
	 *
	 * @var integer
	 */
	public readonly int $limit;

	/**
	 * The window the ceiling applies over, in seconds.
	 *
	 * @var integer
	 */
	public readonly int $windowSeconds;

	/**
	 * The unix time the window rolls.
	 *
	 * @var integer
	 */
	public readonly int $resetAt;

	/**
	 * The current unix time.
	 *
	 * @var integer
	 */
	public readonly int $now;

	/**
	 * Constructor.
	 *
	 * @param CeilingRate  $rate  The administered ceiling and the window it applies over.
	 * @param CeilingClock $clock When the window rolls, and the time of the call.
	 */
	public function __construct(CeilingRate $rate, CeilingClock $clock) {
		$this->limit         = $rate->limit;
		$this->windowSeconds = $rate->windowSeconds;
		$this->resetAt       = $clock->resetAt;
		$this->now           = $clock->now;
	}//end __construct()

	/**
	 * The seconds until the window rolls, never less than one.
	 *
	 * @return int The seconds a caller should wait.
	 *
	 * @spec openspec/specs/api-surface-governance/spec.md#requirement-every-api-call-records-its-caller-and-a-caller-carries-a-limit-and-an-address-binding-req-avs-003
	 */
	public function retryAfter(): int {
		return max(1, ($this->resetAt - $this->now));
	}//end retryAfter()
}//end class
