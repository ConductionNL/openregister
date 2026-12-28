<?php

/**
 * PlannedObjectValidation: the Core side of PlannedObjectValidationInterface.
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
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Kernel\Contracts\Core\PlannedObjectValidationInterface;

/**
 * Asks the object validator about an object with planned accounts, and answers its message.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-check-validates-every-object-against-its-real-schema-without-writing-req-exs-004
 */
final class PlannedObjectValidation implements PlannedObjectValidationInterface {
	/**
	 * Constructor.
	 *
	 * @param ObjectValidatorInterface $validator The schema validator.
	 */
	public function __construct(
		private readonly ObjectValidatorInterface $validator,
	) {
	}//end __construct()

	/**
	 * What the schema refuses in the object; '' when the schema accepts it.
	 *
	 * @param int                $schemaId     The schema's id.
	 * @param array              $object       The object's data.
	 * @param array<int, string> $plannedUsers The account ids created before the object is written.
	 *
	 * @return string The validator's message, or '' when the object passes.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-check-validates-every-object-against-its-real-schema-without-writing-req-exs-004
	 */
	#[\Override]
	public function refusal(int $schemaId, array $object, array $plannedUsers=[]): string {
		$result = $this->validator->validateWithPlannedAccounts(
			object: $object,
			check: new PlannedAccountsCheck(schema: $schemaId, plannedUsers: $plannedUsers)
		);
		if ($result->isValid() === true) {
			return '';
		}

		return $this->validator->generateErrorMessage(result: $result);
	}//end refusal()
}//end class
