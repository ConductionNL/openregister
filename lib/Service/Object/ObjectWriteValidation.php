<?php
/**
 * ObjectWriteValidation: the object validator behind the Kernel write-validation port.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriteValidationInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PlannedAccountsObject;
use OCA\OpenRegister\Kernel\Contracts\Core\PlannedAccountsValidationInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaCheck;

/**
 * Asks the object validator the save uses, and answers with its error message.
 *
 * @spec openspec/specs/flow-object-write-node/spec.md
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
final class ObjectWriteValidation implements ObjectWriteValidationInterface, PlannedAccountsValidationInterface {

	/**
	 * Constructor.
	 *
	 * @param ObjectValidatorInterface $validator The object validator the save uses.
	 */
	public function __construct(
		private readonly ObjectValidatorInterface $validator,
	) {
	}//end __construct()

	/**
	 * Why the save would refuse this object, or null when it would accept it.
	 *
	 * @param array       $object The object as it would be saved.
	 * @param SchemaCheck $check  The schema and the excused properties.
	 *
	 * @return string|null The refusal, or null.
	 *
	 * @throws InvalidArgumentException When the check names no schema entity.
	 *
	 * @spec openspec/specs/flow-object-write-node/spec.md
	 */
	#[\Override]
	public function refusal(array $object, SchemaCheck $check): ?string {
		if ($check->schema instanceof Schema === false) {
			throw new InvalidArgumentException('A write is validated against a schema entity.');
		}

		$result = $this->validator->validateObject(object: $object, schema: $check->schema, notSupplied: $check->notSupplied);
		if ($result->isValid() === true) {
			return null;
		}

		return $this->validator->generateErrorMessage(result: $result);
	}//end refusal()

	/**
	 * The validator's error message for this object, or null when the schema accepts it.
	 *
	 * An account id in the check's planned users passes a property of format `user` although the
	 * account does not exist yet.
	 *
	 * @param int                   $schemaId The id of the schema to validate against.
	 * @param PlannedAccountsObject $check    The object's data and the account ids that will exist before it is written.
	 *
	 * @return string|null The refusal, or null.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function refusalWithPlannedAccounts(int $schemaId, PlannedAccountsObject $check): ?string {
		$result = $this->validator->validateWithPlannedAccounts(
			object: $check->object,
			check: new PlannedAccountsCheck(schema: $schemaId, plannedUsers: $check->plannedUsers)
		);
		if ($result->isValid() === true) {
			return null;
		}

		return $this->validator->generateErrorMessage(result: $result);
	}//end refusalWithPlannedAccounts()
}//end class
