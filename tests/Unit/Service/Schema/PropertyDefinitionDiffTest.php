<?php

/**
 * Unit tests for PropertyDefinitionDiff: the typed changes of one property definition.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schema
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schema;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Schema\PropertyDefinitionDiff;
use OCA\OpenRegister\Service\Schema\PropertyDefinitionPair;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Schema\PropertyDefinitionDiff
 * @uses   \OCA\OpenRegister\Service\Schema\PropertyDefinitionPair
 */
final class PropertyDefinitionDiffTest extends TestCase {

	/**
	 * The changes between two definitions of the property `age`.
	 *
	 * @param array<string, mixed> $old The old definition.
	 * @param array<string, mixed> $new The new definition.
	 *
	 * @return array<int, array<string, mixed>> The changes.
	 */
	private static function changes(array $old, array $new): array {
		return (new PropertyDefinitionDiff())->changes(new PropertyDefinitionPair('age', $old, $new));
	}

	private static function tightened(?array $old, ?array $new): array {
		return ['property' => 'age', 'kind' => 'constraint_tightened', 'old' => $old, 'new' => $new];
	}

	private static function relaxed(?array $old, ?array $new): array {
		return ['property' => 'age', 'kind' => 'constraint_relaxed', 'old' => $old, 'new' => $new];
	}

	public function testAnUnchangedDefinitionHasNoChanges(): void {
		$definition = ['type' => ['string', 'null'], 'minLength' => 2, 'enum' => ['a', 'b'], 'pattern' => '^a', 'format' => 'email'];

		$this->assertSame([], self::changes($definition, $definition));
	}

	public function testAListTypeComparesRegardlessOfOrder(): void {
		$this->assertSame([], self::changes(['type' => ['null', 'string']], ['type' => ['string', 'null']]));
		$this->assertSame(
			[['property' => 'age', 'kind' => 'type_changed', 'old' => 'string', 'new' => 'integer']],
			self::changes(['type' => 'string'], ['type' => 'integer'])
		);
		$this->assertSame(
			[['property' => 'age', 'kind' => 'type_changed', 'old' => null, 'new' => 'string']],
			self::changes([], ['type' => 'string'])
		);
	}

	public function testALowerBoundTightensUpwardsAndAnUpperBoundDownwards(): void {
		$this->assertSame([self::tightened(['minimum' => 0], ['minimum' => 18])], self::changes(['minimum' => 0], ['minimum' => 18]));
		$this->assertSame([self::relaxed(['minimum' => 18], ['minimum' => 0])], self::changes(['minimum' => 18], ['minimum' => 0]));
		$this->assertSame([self::tightened(['maxLength' => 10], ['maxLength' => 5])], self::changes(['maxLength' => 10], ['maxLength' => 5]));
		$this->assertSame([self::relaxed(['maxItems' => 5], ['maxItems' => 10])], self::changes(['maxItems' => 5], ['maxItems' => 10]));
	}

	public function testIntroducingAConstraintTightensAndDroppingItRelaxes(): void {
		$this->assertSame([self::tightened(null, ['minLength' => 3])], self::changes([], ['minLength' => 3]));
		$this->assertSame([self::relaxed(['format' => 'email'], null)], self::changes(['format' => 'email'], []));
	}

	public function testAChangedPatternOrFormatIsConservativelyTightened(): void {
		$this->assertSame(
			[self::tightened(['pattern' => '^a'], ['pattern' => '^b'])],
			self::changes(['pattern' => '^a'], ['pattern' => '^b'])
		);
	}

	public function testEnumChangesTightenOnARemovedValueAndRelaxOnlyWhenWidened(): void {
		$this->assertSame([self::tightened(null, ['enum' => ['a']])], self::changes([], ['enum' => ['a']]));
		$this->assertSame([self::relaxed(['enum' => ['a']], null)], self::changes(['enum' => ['a']], []));
		$this->assertSame(
			[self::tightened(['enum' => ['a', 'b']], ['enum' => ['a', 'c']])],
			self::changes(['enum' => ['a', 'b']], ['enum' => ['a', 'c']])
		);
		$this->assertSame(
			[self::relaxed(['enum' => ['a']], ['enum' => ['a', 'b']])],
			self::changes(['enum' => ['a']], ['enum' => ['a', 'b']])
		);
	}

	public function testChangesComeInTheFixedOrderTypeBoundsEnumPatternFormat(): void {
		$kinds = array_map(
			static fn (array $change): string => $change['kind'] . ':' . (string) array_key_first((array) ($change['new'] ?? $change['old'])),
			self::changes(
				['type' => 'string', 'maximum' => 5, 'format' => 'a', 'pattern' => 'x', 'enum' => ['a']],
				['type' => 'integer', 'format' => 'b', 'pattern' => 'y', 'enum' => ['b'], 'minLength' => 1]
			)
		);

		$this->assertSame(
			[
				'type_changed:0',
				'constraint_tightened:minLength',
				'constraint_relaxed:maximum',
				'constraint_tightened:enum',
				'constraint_tightened:pattern',
				'constraint_tightened:format',
			],
			$kinds
		);
	}
}//end class
