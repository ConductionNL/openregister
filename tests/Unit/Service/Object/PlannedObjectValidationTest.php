<?php

/**
 * PlannedObjectValidationTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\ObjectValidatorInterface;
use OCA\OpenRegister\Service\Object\PlannedAccountsCheck;
use OCA\OpenRegister\Service\Object\PlannedObjectValidation;
use Opis\JsonSchema\ValidationResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The Kernel validation contract answers the validator's message, or '' when the object passes.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-check-validates-every-object-against-its-real-schema-without-writing-req-exs-004
 */
#[CoversClass(PlannedObjectValidation::class)]
#[UsesClass(PlannedAccountsCheck::class)]
final class PlannedObjectValidationTest extends TestCase {

	public function testAnAcceptedObjectHasNoRefusalAndThePlannedAccountsReachTheValidator(): void {
		$validator = $this->createMock(ObjectValidatorInterface::class);
		$validator->expects($this->once())
			->method('validateWithPlannedAccounts')
			->with(['assignee' => 'daan'], new PlannedAccountsCheck(schema: 42, plannedUsers: ['daan']))
			->willReturn(new ValidationResult(null));
		$validator->expects($this->never())->method('generateErrorMessage');

		$this->assertSame('', (new PlannedObjectValidation(validator: $validator))->refusal(schemaId: 42, object: ['assignee' => 'daan'], plannedUsers: ['daan']));
	}

	public function testARefusedObjectAnswersTheValidatorsMessage(): void {
		$result = $this->createMock(ValidationResult::class);
		$result->method('isValid')->willReturn(false);
		$validator = $this->createMock(ObjectValidatorInterface::class);
		$validator->method('validateWithPlannedAccounts')->willReturn($result);
		$validator->expects($this->once())->method('generateErrorMessage')->with($result)->willReturn('title is required');

		$this->assertSame('title is required', (new PlannedObjectValidation(validator: $validator))->refusal(schemaId: 7, object: []));
	}

	public function testAValidatorThatCannotRunThrows(): void {
		$validator = $this->createMock(ObjectValidatorInterface::class);
		$validator->method('validateWithPlannedAccounts')->willThrowException(new RuntimeException('schema is broken'));

		$this->expectExceptionMessage('schema is broken');
		(new PlannedObjectValidation(validator: $validator))->refusal(schemaId: 7, object: []);
	}
}
