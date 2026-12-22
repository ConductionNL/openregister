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
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaCheck;

/**
 * Asks the object validator the save uses, and answers with its error message.
 *
 * @spec openspec/specs/flow-object-write-node/spec.md
 */
final class ObjectWriteValidation implements ObjectWriteValidationInterface {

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
}//end class
