<?php

/**
 * DependentValueValidator: every way a dependent value table can be wrong is refused.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rules;

use OCA\OpenRegister\Service\Rules\DependentValueDeclaration;
use OCA\OpenRegister\Service\Rules\DependentValuePairCheck;
use OCA\OpenRegister\Service\Rules\DependentValueTable;
use OCA\OpenRegister\Service\Rules\DependentValueValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DependentValueValidator::class)]
#[UsesClass(DependentValueDeclaration::class)]
#[UsesClass(DependentValuePairCheck::class)]
#[UsesClass(DependentValueTable::class)]
final class DependentValueValidatorTest extends TestCase {

	/**
	 * A schema with a `country` controlling a `city`, the city carrying the given table.
	 *
	 * @param mixed $table The table declared on the city property.
	 *
	 * @return array<string, mixed> The schema shape.
	 */
	private function schema(mixed $table): array {
		return [
			'properties' => [
				'country' => ['type' => 'string', 'enum' => ['nl', 'be']],
				'city'    => ['type' => 'string', 'enum' => ['amsterdam', 'brussels'], DependentValueTable::ANNOTATION => $table],
			],
		];
	}//end schema()

	/**
	 * The codes of the errors a schema earns.
	 *
	 * @param array<string, mixed> $schema The schema shape.
	 *
	 * @return array<int, string> The codes.
	 */
	private function codes(array $schema): array {
		return array_column((new DependentValueValidator())->validate(schema: $schema), 'code');
	}//end codes()

	/**
	 * A sound table earns no error, and neither does a schema with no table or no properties.
	 *
	 * @return void
	 */
	public function testASoundTableIsAccepted(): void {
		$table = ['controlledBy' => 'country', 'allowed' => ['nl' => ['amsterdam'], 'be' => ['brussels']]];

		$this->assertSame(expected: [], actual: $this->codes(schema: $this->schema(table: $table)));
		$this->assertSame(expected: [], actual: $this->codes(schema: ['properties' => ['a' => ['type' => 'string']]]));
		$this->assertSame(expected: [], actual: $this->codes(schema: []));
		$this->assertSame(expected: [], actual: $this->codes(schema: ['properties' => 'nope']));
	}//end testASoundTableIsAccepted()

	/**
	 * A table that is not a non-empty object is malformed.
	 *
	 * @return void
	 */
	public function testATableThatIsNotAnObjectIsMalformed(): void {
		$this->assertSame(expected: [DependentValueValidator::CODE_MALFORMED], actual: $this->codes(schema: $this->schema(table: 'x')));
		$this->assertSame(expected: [DependentValueValidator::CODE_MALFORMED], actual: $this->codes(schema: $this->schema(table: [])));
	}//end testATableThatIsNotAnObjectIsMalformed()

	/**
	 * A table without a controlling property name is malformed.
	 *
	 * @return void
	 */
	public function testAMissingControlledByIsMalformed(): void {
		$codes = $this->codes(schema: $this->schema(table: ['allowed' => ['nl' => ['amsterdam']]]));

		$this->assertSame(expected: [DependentValueValidator::CODE_MALFORMED], actual: $codes);
	}//end testAMissingControlledByIsMalformed()

	/**
	 * A property cannot control its own allowed values.
	 *
	 * @return void
	 */
	public function testASelfControlledTableIsRefused(): void {
		$codes = $this->codes(schema: $this->schema(table: ['controlledBy' => 'city', 'allowed' => ['amsterdam' => ['amsterdam']]]));

		$this->assertSame(expected: [DependentValueValidator::CODE_SELF_CONTROLLED], actual: $codes);
	}//end testASelfControlledTableIsRefused()

	/**
	 * A controlling property the schema does not declare is refused, with the name in the message.
	 *
	 * @return void
	 */
	public function testAnUnknownControllingPropertyIsRefused(): void {
		$errors = (new DependentValueValidator())->validate(schema: $this->schema(table: ['controlledBy' => 'planet', 'allowed' => ['x' => ['y']]]));

		$this->assertSame(expected: [DependentValueValidator::CODE_UNKNOWN_PROPERTY], actual: array_column($errors, 'code'));
		$this->assertStringContainsString(needle: '"planet"', haystack: $errors[0]['message']);
	}//end testAnUnknownControllingPropertyIsRefused()

	/**
	 * An `allowed` that pairs nothing is malformed.
	 *
	 * @return void
	 */
	public function testAnEmptyAllowedMapIsMalformed(): void {
		$codes = $this->codes(schema: $this->schema(table: ['controlledBy' => 'country', 'allowed' => []]));

		$this->assertSame(expected: [DependentValueValidator::CODE_MALFORMED], actual: $codes);
	}//end testAnEmptyAllowedMapIsMalformed()

	/**
	 * A pair that does not carry a list is malformed.
	 *
	 * @return void
	 */
	public function testAPairWithoutAListIsMalformed(): void {
		$codes = $this->codes(schema: $this->schema(table: ['controlledBy' => 'country', 'allowed' => ['nl' => 'amsterdam']]));

		$this->assertSame(expected: [DependentValueValidator::CODE_MALFORMED], actual: $codes);
	}//end testAPairWithoutAListIsMalformed()

	/**
	 * A controlling value the controlling property cannot take, and a listed value the dependent cannot take, are both refused.
	 *
	 * @return void
	 */
	public function testValuesThatCannotBeTakenAreRefused(): void {
		$table = ['controlledBy' => 'country', 'allowed' => ['de' => ['amsterdam'], 'nl' => ['paris', 'amsterdam']]];

		$this->assertSame(
			expected: [DependentValueValidator::CODE_UNKNOWN_CONTROLLING_VALUE, DependentValueValidator::CODE_UNKNOWN_VALUE],
			actual: $this->codes(schema: $this->schema(table: $table))
		);
	}//end testValuesThatCannotBeTakenAreRefused()

	/**
	 * An empty list is a pair that allows no value, and is accepted.
	 *
	 * @return void
	 */
	public function testAnEmptyListIsAccepted(): void {
		$codes = $this->codes(schema: $this->schema(table: ['controlledBy' => 'country', 'allowed' => ['nl' => []]]));

		$this->assertSame(expected: [], actual: $codes);
	}//end testAnEmptyListIsAccepted()
}//end class
