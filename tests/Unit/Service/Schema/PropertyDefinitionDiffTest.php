<?php

/**
 * Unit tests for PropertyDefinitionDiff.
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

use OCA\OpenRegister\Service\Schema\PropertyDefinitionDiff;
use OCA\OpenRegister\Service\Schema\PropertyDefinitionPair;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each constraint change of one property is typed as tightened or relaxed.
 *
 * @spec openspec/specs/schema-migration/spec.md
 */
final class PropertyDefinitionDiffTest extends TestCase {

	/**
	 * The changes between two definitions of property `p`.
	 *
	 * @param array<string, mixed> $old The old definition.
	 * @param array<string, mixed> $new The new definition.
	 *
	 * @return array<int, array<string, mixed>> The changes.
	 */
	private static function changes(array $old, array $new): array {
		return (new PropertyDefinitionDiff())->diff(pair: new PropertyDefinitionPair(name: 'p', old: $old, new: $new));
	}//end changes()

	/**
	 * Single-keyword changes and the kind each must get.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>, 2: string}>
	 */
	public static function singleChanges(): array {
		return [
			'minLength raised' => [['minLength' => 1], ['minLength' => 3], 'constraint_tightened'],
			'minLength lowered' => [['minLength' => 3], ['minLength' => 1], 'constraint_relaxed'],
			'maximum lowered' => [['maximum' => 10], ['maximum' => 5], 'constraint_tightened'],
			'maximum raised' => [['maximum' => 5], ['maximum' => 10], 'constraint_relaxed'],
			'maxItems introduced' => [[], ['maxItems' => 4], 'constraint_tightened'],
			'minimum dropped' => [['minimum' => 0], [], 'constraint_relaxed'],
			'pattern changed' => [['pattern' => '^a'], ['pattern' => '^b'], 'constraint_tightened'],
			'format introduced' => [[], ['format' => 'email'], 'constraint_tightened'],
			'format dropped' => [['format' => 'email'], [], 'constraint_relaxed'],
			'enum introduced' => [[], ['enum' => ['a']], 'constraint_tightened'],
			'enum dropped' => [['enum' => ['a']], [], 'constraint_relaxed'],
			'enum member removed' => [['enum' => ['a', 'b']], ['enum' => ['a']], 'constraint_tightened'],
			'enum member added' => [['enum' => ['a']], ['enum' => ['a', 'b']], 'constraint_relaxed'],
			'type changed' => [['type' => 'string'], ['type' => 'integer'], 'type_changed'],
		];
	}//end singleChanges()

	/**
	 * One changed keyword gives exactly one change of the expected kind.
	 *
	 * @param array<string, mixed> $old  The old definition.
	 * @param array<string, mixed> $new  The new definition.
	 * @param string               $kind The expected kind.
	 *
	 * @return void
	 */
	#[DataProvider('singleChanges')]
	public function testASingleChangeGetsItsKind(array $old, array $new, string $kind): void {
		$changes = self::changes(old: $old, new: $new);

		$this->assertCount(expectedCount: 1, haystack: $changes);
		$this->assertSame(expected: 'p', actual: $changes[0]['property']);
		$this->assertSame(expected: $kind, actual: $changes[0]['kind']);
	}//end testASingleChangeGetsItsKind()

	/**
	 * Equal definitions, a reordered type list and a reordered enum give no change.
	 *
	 * @return void
	 */
	public function testUnchangedDefinitionsGiveNoChange(): void {
		$definition = ['type' => 'string', 'minLength' => 1, 'pattern' => '^a', 'enum' => ['a', 'b']];

		$this->assertSame(expected: [], actual: self::changes(old: $definition, new: $definition));
		$this->assertSame(expected: [], actual: self::changes(old: ['type' => ['string', 'null']], new: ['type' => ['null', 'string']]));
		$this->assertSame(expected: [], actual: self::changes(old: ['enum' => ['a', 'b']], new: ['enum' => ['b', 'a']]));
	}//end testUnchangedDefinitionsGiveNoChange()

	/**
	 * Several changes come in the fixed order: type, numeric bounds, enum, pattern, format.
	 *
	 * @return void
	 */
	public function testChangesComeInTheFixedOrder(): void {
		$changes = self::changes(
			old: ['type' => 'string', 'format' => 'email', 'pattern' => '^a', 'enum' => ['a'], 'maxLength' => 9, 'minLength' => 1],
			new: ['type' => 'integer', 'format' => 'uri', 'pattern' => '^b', 'enum' => ['b'], 'maxLength' => 5, 'minLength' => 2]
		);

		$this->assertSame(
			expected: [
				['type_changed', 'integer'],
				['constraint_tightened', ['minLength' => 2]],
				['constraint_tightened', ['maxLength' => 5]],
				['constraint_tightened', ['enum' => ['b']]],
				['constraint_tightened', ['pattern' => '^b']],
				['constraint_tightened', ['format' => 'uri']],
			],
			actual: array_map(static fn (array $change): array => [$change['kind'], $change['new']], $changes)
		);
	}//end testChangesComeInTheFixedOrder()

	/**
	 * A bound change carries the old and new value under its keyword.
	 *
	 * @return void
	 */
	public function testABoundChangeCarriesBothValues(): void {
		$this->assertSame(
			expected: [['property' => 'p', 'kind' => 'constraint_tightened', 'old' => ['minimum' => 0], 'new' => ['minimum' => 1]]],
			actual: self::changes(old: ['minimum' => 0], new: ['minimum' => 1])
		);
	}//end testABoundChangeCarriesBothValues()
}//end class
