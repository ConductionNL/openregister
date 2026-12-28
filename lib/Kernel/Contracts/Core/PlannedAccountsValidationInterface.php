<?php
/**
 * PlannedAccountsValidationInterface: what a schema's validator refuses in an object, counting accounts still to be created.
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
 * Validates an object against a schema without writing it, for an area above Core.
 *
 * An example set checks its objects before it creates the accounts they name, so an
 * account id it plans to create passes a property of format `user`.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface PlannedAccountsValidationInterface {

	/**
	 * The validator's error message for this object, or null when the schema accepts it.
	 *
	 * @param array<string, mixed> $object       The object's data.
	 * @param int                  $schemaId     The id of the schema to validate against.
	 * @param array<int, string>   $plannedUsers Account ids that will exist before the object is written.
	 *
	 * @return string|null The refusal, or null.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function refusalWithPlannedAccounts(array $object, int $schemaId, array $plannedUsers): ?string;
}//end interface
