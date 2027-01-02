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
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Object\ObjectValidatorInterface;
use OCA\OpenRegister\Service\Object\ObjectWriteValidation;
use Opis\JsonSchema\ValidationResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(\OCA\OpenRegister\Service\Object\ObjectWriteValidation::class)]
#[CoversClass(\OCA\OpenRegister\Kernel\Contracts\Core\SchemaCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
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
		$this->assertSame(ObjectWriteValidation::class, CoreServiceBindings::bindings()[ObjectWriteValidationInterface::class] ?? null);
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
}//end class
