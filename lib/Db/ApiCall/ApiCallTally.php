<?php

/**
 * OpenRegister ApiCallTally
 *
 * How many calls one write of the API caller record adds, and when the last of them happened.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\ApiCall
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/api-surface-governance/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\ApiCall;

use DateTime;

/**
 * The calls one count adds to a caller record: at least one, the last of them at a moment.
 *
 * @spec openspec/specs/api-surface-governance/spec.md#requirement-every-api-call-records-its-caller-and-a-caller-carries-a-limit-and-an-address-binding-req-avs-003
 */
final class ApiCallTally {

	/**
	 * How many calls to add; never below one.
	 *
	 * @var integer
	 */
	public readonly int $calls;

	/**
	 * Constructor.
	 *
	 * @param DateTime $moment When the last of the calls happened.
	 * @param integer  $calls  How many calls to add; anything below one counts one.
	 */
	public function __construct(
		public readonly DateTime $moment,
		int $calls=1,
	) {
		$this->calls = max(1, $calls);
	}//end __construct()
}//end class
