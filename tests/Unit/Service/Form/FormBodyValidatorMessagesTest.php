<?php

/**
 * Every rule a form body can break reads back in Ajv's wording, and an error outside the form page is not the form's.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-form-body-must-validate-through-the-canonical-manifest-validator
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

use OCA\OpenRegister\Service\Form\FormBodyValidator;
use Opis\JsonSchema\Errors\ValidationError;
use Opis\JsonSchema\Info\DataInfo;
use Opis\JsonSchema\Schema;
use Opis\JsonSchema\ValidationResult;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The fixture-driven FormBodyValidatorTest only meets the rules its recorded form breaks; the
 * other keywords' wording is pinned here against the strings Ajv writes for them.
 */
class FormBodyValidatorMessagesTest extends TestCase {

	/**
	 * A leaf error for a keyword at a path.
	 *
	 * @param string                $keyword The failing rule.
	 * @param array<string, mixed>  $args    The rule's arguments.
	 * @param list<string|int>      $path    The data path.
	 * @param list<ValidationError> $sub     Sub-errors.
	 *
	 * @return ValidationError The error.
	 */
	private function error(string $keyword, array $args=[], array $path=['pages', 0, 'config'], array $sub=[]): ValidationError {
		return new ValidationError($keyword, $this->createMock(originalClassName: Schema::class), new DataInfo(null, null, null, $path), '', $args, $sub);
	}//end error()

	/**
	 * The messages the validator writes for one leaf.
	 *
	 * @param ValidationError $error The leaf.
	 *
	 * @return list<string> The messages.
	 */
	private function messages(ValidationError $error): array {
		$method = (new ReflectionClass(FormBodyValidator::class))->getMethod('ajvMessages');
		return $method->invoke(null, $error);
	}//end messages()

	/**
	 * Keyword, arguments and the message Ajv writes for them.
	 *
	 * @return array<string, array{string, array<string, mixed>, list<string>}>
	 */
	public static function keywords(): array {
		return [
			'required, two missing' => ['required', ['missing' => ['a', 'b']], ["must have required property 'a'", "must have required property 'b'"]],
			'additionalProperties' => ['additionalProperties', [], ['must NOT have additional properties']],
			'type, two expected' => ['type', ['expected' => ['string', 'null']], ['must be string,null']],
			'minItems' => ['minItems', ['min' => 1], ['must NOT have fewer than 1 items']],
			'maxItems' => ['maxItems', ['max' => 3], ['must NOT have more than 3 items']],
			'minLength' => ['minLength', ['min' => 2], ['must NOT have fewer than 2 characters']],
			'maxLength' => ['maxLength', ['max' => 40], ['must NOT have more than 40 characters']],
			'minimum' => ['minimum', ['min' => 0], ['must be >= 0']],
			'maximum' => ['maximum', ['max' => 9], ['must be <= 9']],
			'enum' => ['enum', [], ['must be equal to one of the allowed values']],
			'const' => ['const', [], ['must be equal to constant']],
			'pattern' => ['pattern', ['pattern' => '^[a-z]+$'], ['must match pattern "^[a-z]+$"']],
			'format' => ['format', ['format' => 'email'], ['must match format "email"']],
			'not' => ['not', [], ['must NOT be valid']],
			'oneOf' => ['oneOf', [], ['must match exactly one schema in oneOf']],
			'uniqueItems' => ['uniqueItems', [], ['must NOT have duplicate items']],
			'unknown keyword' => ['contains', [], ['must pass "contains" keyword validation']],
			'maxItems without args' => ['maxItems', [], ['must NOT have more than  items']],
		];
	}//end keywords()

	/**
	 * Each keyword's message.
	 *
	 * @param string               $keyword  The rule.
	 * @param array<string, mixed> $args     Its arguments.
	 * @param list<string>         $expected The messages.
	 *
	 * @return void
	 */
	#[DataProvider('keywords')]
	public function testKeywordMessage(string $keyword, array $args, array $expected): void {
		$this->assertSame(expected: $expected, actual: $this->messages(error: $this->error(keyword: $keyword, args: $args)));
	}//end testKeywordMessage()

	/**
	 * A validator that fails with the given error tree.
	 *
	 * @param ValidationError $error The error.
	 *
	 * @return FormBodyValidator The validator under test.
	 */
	private function failingWith(ValidationError $error): FormBodyValidator {
		$opis = $this->createMock(originalClassName: Validator::class);
		$opis->method('validate')->willReturn(new ValidationResult($error));

		$validator = new FormBodyValidator();
		$reflection = new ReflectionClass($validator);
		$reflection->getProperty('validator')->setValue($validator, $opis);
		$reflection->getProperty('schemaId')->setValue($validator, 'urn:test');
		return $validator;
	}//end failingWith()

	/**
	 * An error on the manifest around the page is not reported against the form; one on the page is, relative to it.
	 *
	 * @return void
	 */
	public function testOnlyErrorsOnThePageAreTheForms(): void {
		$tree = $this->error(
			keyword: 'allOf',
			path: [],
			sub: [
				$this->error(keyword: 'required', args: ['missing' => ['icon']], path: ['menu', 0]),
				$this->error(keyword: 'maxLength', args: ['max' => 5], path: ['pages', 0, 'config', 'fields', 1, 'label']),
			]
		);

		$this->assertSame(
			expected: [
				[
					'path' => 'config/fields[1]/label',
					'keyword' => 'maxLength',
					'message' => 'config/fields[1]/label: must NOT have more than 5 characters',
				],
			],
			actual: $this->failingWith(error: $tree)->validate(config: ['fields' => []])
		);
	}//end testOnlyErrorsOnThePageAreTheForms()

	/**
	 * The same message at the same path is reported once.
	 *
	 * @return void
	 */
	public function testDuplicateFindingsCollapse(): void {
		$leaf = fn (): ValidationError => $this->error(keyword: 'enum', path: ['pages', 0, 'config', 'mode']);
		$tree = $this->error(keyword: 'anyOf', path: [], sub: [$leaf(), $leaf()]);

		$this->assertCount(expectedCount: 1, haystack: $this->failingWith(error: $tree)->validate(config: []));
	}//end testDuplicateFindingsCollapse()
}//end class
