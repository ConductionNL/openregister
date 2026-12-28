<?php

/**
 * The Kernel write-validation port answers with the save validator's own refusal.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-object-write-node/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriteValidationInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaCheck;
use OCA\OpenRegister\Kernel\Contracts\Core\PlannedAccountsObject;
use OCA\OpenRegister\Kernel\Contracts\Core\PlannedAccountsValidationInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Object\ObjectValidatorInterface;
use OCA\OpenRegister\Service\Object\ObjectWriteValidation;
use OCA\OpenRegister\Service\Object\PlannedAccountsCheck;
use Opis\JsonSchema\ValidationResult;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * @covers \OCA\OpenRegister\Service\Object\ObjectWriteValidation
 * @covers \OCA\OpenRegister\Kernel\Contracts\Core\SchemaCheck
 * @covers \OCA\OpenRegister\Kernel\Contracts\Core\PlannedAccountsObject
 */
final class ObjectWriteValidationTest extends TestCase {

	/**
	 * A validator whose result is valid or not, recording what it was asked.
	 *
	 * @param bool                     $valid Whether the object is valid.
	 * @param array<int, array<mixed>> $asked Receives each call's arguments.
	 *
	 * @return ObjectValidatorInterface
	 */
	private function validator(bool $valid, array &$asked): ObjectValidatorInterface {
		$result = $this->createMock(ValidationResult::class);
		$result->method('isValid')->willReturn($valid);
		$validator = $this->createMock(ObjectValidatorInterface::class);
		$validator->method('validateObject')->willReturnCallback(function (array $object, $schema = null, $schemaObject = null, array $notSupplied = []) use (&$asked, $result): ValidationResult {
			$asked[] = [$object, $schema, $notSupplied];
			return $result;
		});
		$validator->method('generateErrorMessage')->willReturn('title is required');

		return $validator;
	}//end validator()

	public function testThePortIsBoundToItsCoreImplementation(): void {
		$this->assertSame(ObjectWriteValidation::class, CoreServiceBindings::BINDINGS[ObjectWriteValidationInterface::class] ?? null);
	}//end testThePortIsBoundToItsCoreImplementation()

	public function testAValidObjectHasNoRefusalAndTheCheckIsPassedOn(): void {
		$asked  = [];
		$schema = new Schema();
		$answer = (new ObjectWriteValidation($this->validator(valid: true, asked: $asked)))
			->refusal(object: ['title' => 'x'], check: new SchemaCheck(schema: $schema, notSupplied: ['title' => 'draft']));

		$this->assertNull($answer);
		$this->assertSame([[['title' => 'x'], $schema, ['title' => 'draft']]], $asked);
	}//end testAValidObjectHasNoRefusalAndTheCheckIsPassedOn()

	public function testAnInvalidObjectIsRefusedInTheValidatorsWords(): void {
		$asked = [];
		$this->assertSame(
			'title is required',
			(new ObjectWriteValidation($this->validator(valid: false, asked: $asked)))->refusal(object: [], check: new SchemaCheck(schema: new Schema()))
		);
	}//end testAnInvalidObjectIsRefusedInTheValidatorsWords()

	public function testACheckWithoutASchemaEntityIsRefused(): void {
		$asked = [];
		$this->expectException(InvalidArgumentException::class);
		(new ObjectWriteValidation($this->validator(valid: true, asked: $asked)))->refusal(object: [], check: new SchemaCheck(schema: new stdClass()));
	}//end testACheckWithoutASchemaEntityIsRefused()
	/**
	 * A validator whose planned-accounts result is valid or not, recording the check it was given.
	 *
	 * @param bool                       $valid Whether the object is valid.
	 * @param array<int, array<mixed>>   $asked Receives each call's object and check.
	 *
	 * @return ObjectValidatorInterface
	 */
	private function plannedValidator(bool $valid, array &$asked): ObjectValidatorInterface {
		$result = $this->createMock(ValidationResult::class);
		$result->method('isValid')->willReturn($valid);
		$validator = $this->createMock(ObjectValidatorInterface::class);
		$validator->expects($this->never())->method('validateObject');
		$validator->method('validateWithPlannedAccounts')->willReturnCallback(function (array $object, PlannedAccountsCheck $check) use (&$asked, $result): ValidationResult {
			$asked[] = [$object, $check->schema, $check->plannedUsers];
			return $result;
		});
		$validator->method('generateErrorMessage')->willReturn('owner is not a user');

		return $validator;
	}//end plannedValidator()

	public function testThePlannedAccountsPortIsBoundToTheSameImplementation(): void {
		$this->assertSame(ObjectWriteValidation::class, CoreServiceBindings::BINDINGS[PlannedAccountsValidationInterface::class] ?? null);
	}//end testThePlannedAccountsPortIsBoundToTheSameImplementation()

	public function testAnObjectNamingAPlannedAccountIsAcceptedAndTheAccountsArePassedOn(): void {
		$asked  = [];
		$answer = (new ObjectWriteValidation($this->plannedValidator(valid: true, asked: $asked)))
			->refusalWithPlannedAccounts(schemaId: 7, check: new PlannedAccountsObject(object: ['owner' => 'sanne'], plannedUsers: ['sanne']));

		$this->assertNull($answer);
		$this->assertSame([[['owner' => 'sanne'], 7, ['sanne']]], $asked);
	}//end testAnObjectNamingAPlannedAccountIsAcceptedAndTheAccountsArePassedOn()

	public function testAnObjectThePlannedAccountsDoNotSaveIsRefusedInTheValidatorsWords(): void {
		$asked = [];
		$this->assertSame(
			'owner is not a user',
			(new ObjectWriteValidation($this->plannedValidator(valid: false, asked: $asked)))
				->refusalWithPlannedAccounts(schemaId: 7, check: new PlannedAccountsObject(object: ['owner' => 'ghost']))
		);
		$this->assertSame([[['owner' => 'ghost'], 7, []]], $asked);
	}//end testAnObjectThePlannedAccountsDoNotSaveIsRefusedInTheValidatorsWords()
}//end class
