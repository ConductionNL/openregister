<?php

/**
 * ObjectWriteChecks: the validation half of ObjectWrites.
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

use OCA\OpenRegister\Db\Schema;
use Opis\JsonSchema\ValidationResult;

/**
 * Validates object data and words a failed result; ObjectWrites delegates to it.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
final class ObjectWriteChecks {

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
	 * Validate object data against a schema.
	 *
	 * @param array<string, mixed>    $object The object data.
	 * @param Schema|int|string|null $schema The schema, its id, or null.
	 *
	 * @return ValidationResult
	 */
	public function validate(array $object, Schema|int|string|null $schema=null): ValidationResult {
		return $this->validator->validateObject(object: $object, schema: $schema);
	}//end validate()

	/**
	 * A readable message for a failed validation result.
	 *
	 * @param ValidationResult $result The validation result.
	 *
	 * @return string The message.
	 */
	public function generateErrorMessage(ValidationResult $result): string {
		return $this->validator->generateErrorMessage(result: $result);
	}//end generateErrorMessage()
}//end class
