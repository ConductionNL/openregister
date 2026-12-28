<?php
/**
 * PlannedAccountsObject: an object to validate, and the account ids that will exist before it is written.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * The object's data and the account ids a caller creates before writing it.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
final class PlannedAccountsObject {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $object       The object's data.
	 * @param array<int, string>   $plannedUsers Account ids that will exist before the object is written.
	 */
	public function __construct(
		public readonly array $object,
		public readonly array $plannedUsers = [],
	) {
	}//end __construct()
}//end class
