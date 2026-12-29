<?php

/**
 * Core port role: validating object data against its schema.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Db\Schema;
use Opis\JsonSchema\ValidationResult;

/**
 * Validates object data against a schema and words a failed result. One role of
 * ObjectWriterInterface, which extends it, implemented by Service/Object/ObjectWrites.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface ObjectSchemaValidatorInterface {

	/**
	 * Validate object data against a schema.
	 *
	 * @param array<string, mixed>    $object The object data.
	 * @param Schema|int|string|null $schema The schema, its id, or null for the data's own.
	 *
	 * @return ValidationResult
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function validate(array $object, Schema|int|string|null $schema=null): ValidationResult;

	/**
	 * A readable message for a failed validation result of {@see validate()}.
	 *
	 * @param ValidationResult $result The validation result.
	 *
	 * @return string The message.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function generateErrorMessage(ValidationResult $result): string;
}//end interface
