<?php

/**
 * OasMetaChecks hands its validator and verdict cache to the integrity validator it builds.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/oas-validation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Oas;

use OCA\OpenRegister\Service\Oas\OasMetaChecks;
use OCA\OpenRegister\Service\Oas\OasRequestValidator;
use OCA\OpenRegister\Service\Oas\OasValidationReport;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The meta-schema check runs exactly when a validator is given.
 */
class OasMetaChecksTest extends TestCase {

	/**
	 * A minimal OpenAPI document.
	 *
	 * @return array<string, mixed>
	 */
	private function document(): array {
		return ['openapi' => '3.1.0', 'info' => ['title' => 'T', 'version' => '1'], 'paths' => []];
	}//end document()

	public function testTheBuiltValidatorRunsTheGivenMetaSchemaValidator(): void {
		$validator = $this->createMock(originalClassName: OasRequestValidator::class);
		$validator->expects($this->once())->method('validate')->willThrowException(new RuntimeException('meta check ran'));

		$oas   = $this->document();
		$error = (new OasMetaChecks(validator: $validator))->integrityValidator()->validate(oas: $oas, report: new OasValidationReport());

		$this->assertSame(expected: 'meta check ran', actual: $error);
	}//end testTheBuiltValidatorRunsTheGivenMetaSchemaValidator()

	public function testWithoutAValidatorTheMetaSchemaCheckIsSkipped(): void {
		$checks = new OasMetaChecks();
		$oas    = $this->document();

		$this->assertNull(actual: $checks->validator);
		$this->assertNull(actual: $checks->verdicts);
		$this->assertNull(actual: $checks->integrityValidator()->validate(oas: $oas, report: new OasValidationReport()));
	}//end testWithoutAValidatorTheMetaSchemaCheckIsSkipped()

	public function testEachCallBuildsItsOwnValidator(): void {
		$checks = new OasMetaChecks();

		$this->assertNotSame(expected: $checks->integrityValidator(), actual: $checks->integrityValidator());
	}//end testEachCallBuildsItsOwnValidator()
}//end class
