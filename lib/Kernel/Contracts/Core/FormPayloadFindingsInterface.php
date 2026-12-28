<?php
/**
 * FormPayloadFindingsInterface: a refused payload as per-property findings.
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

use Opis\JsonSchema\ValidationResult;
use Throwable;

/**
 * Turns a refused payload into the per-property findings a form shows.
 *
 * The object write path (Core) knows its refusals; the form submit (Processes) asks
 * through this port, so it does not name the Core class that reads them.
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-a-submit-must-create-the-destination-in-one-request-and-return-its-reference
 */
interface FormPayloadFindingsInterface {

	/**
	 * The findings of a schema validation; none when the result is valid.
	 *
	 * @param ValidationResult $result The validation result.
	 * @param string|null      $write  The write label each finding carries, if any.
	 *
	 * @return array<int, array<string, string>> The findings: property, code, message (and write).
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-a-submit-must-create-the-destination-in-one-request-and-return-its-reference
	 */
	public function fromResult(ValidationResult $result, ?string $write=null): array;

	/**
	 * The findings of a refusal thrown by the object write path.
	 *
	 * @param Throwable   $exception The refusal.
	 * @param string|null $write     The write label each finding carries, if any.
	 *
	 * @return array<int, array<string, string>> The findings: property, code, message (and write).
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-a-submit-must-create-the-destination-in-one-request-and-return-its-reference
	 */
	public function fromThrowable(Throwable $exception, ?string $write=null): array;

	/**
	 * Whether the exception refuses the payload itself, rather than failing the write.
	 *
	 * @param Throwable $exception The exception.
	 *
	 * @return bool True for a validation, hook, uniqueness or duplicate refusal.
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-a-submit-must-create-the-destination-in-one-request-and-return-its-reference
	 */
	public function isPayloadRefusal(Throwable $exception): bool;
}//end interface
