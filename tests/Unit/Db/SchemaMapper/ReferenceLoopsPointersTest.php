<?php

/**
 * The `$ref` holders of a schema document that lead back to themselves
 * without descending into an instance: a reference to itself, a cycle of
 * definitions, a cycle through allOf/anyOf/oneOf or not/if/then/else. A
 * reference that goes down a property is recursion, not a loop.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\SchemaMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\SchemaMapper\ReferenceLoops;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * ReferenceLoops::pointers.
 */
#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper\ReferenceLoops::class)]
class ReferenceLoopsPointersTest extends TestCase {

	private static function loops(array $document): array {
		return (new ReferenceLoops($document))->pointers();
	}//end loops()

	public function testARootThatReferencesItselfLoops(): void {
		$this->assertSame([''], self::loops(['$ref' => '#']));
	}//end testARootThatReferencesItselfLoops()

	public function testTwoDefinitionsThatReferenceEachOtherBothLoop(): void {
		$this->assertSame(
			['/$defs/a', '/$defs/b'],
			self::loops(['$defs' => ['a' => ['$ref' => '#/$defs/b'], 'b' => ['$ref' => '#/$defs/a']]])
		);
	}//end testTwoDefinitionsThatReferenceEachOtherBothLoop()

	public function testALoopThroughACompositionListLoops(): void {
		foreach (['allOf', 'anyOf', 'oneOf'] as $keyword) {
			$this->assertSame(
				['/$defs/a/' . $keyword . '/1'],
				self::loops(['$defs' => ['a' => [$keyword => [['type' => 'object'], ['$ref' => '#/$defs/a']]]]]),
				$keyword
			);
		}
	}//end testALoopThroughACompositionListLoops()

	public function testALoopThroughASubschemaKeywordLoops(): void {
		foreach (['not', 'if', 'then', 'else'] as $keyword) {
			$this->assertSame(
				['/$defs/a/' . $keyword],
				self::loops(['$defs' => ['a' => [$keyword => ['$ref' => '#/$defs/a']]]]),
				$keyword
			);
		}
	}//end testALoopThroughASubschemaKeywordLoops()

	public function testRecursionThroughAPropertyIsNotALoop(): void {
		$this->assertSame([], self::loops(['type' => 'object', 'properties' => ['child' => ['$ref' => '#']]]));
		$this->assertSame([], self::loops(['$defs' => ['node' => ['properties' => ['next' => ['$ref' => '#/$defs/node']]]]]));
	}//end testRecursionThroughAPropertyIsNotALoop()

	public function testExternalAndDanglingReferencesAreNotLoops(): void {
		$this->assertSame([], self::loops(['$ref' => 'https://example.org/schema.json']));
		$this->assertSame([], self::loops(['$ref' => '#/$defs/missing']));
		$this->assertSame([], self::loops(['$ref' => 'other.json#/$defs/a']));
		$this->assertSame([], self::loops(['$defs' => ['a' => ['$ref' => 'a#/$defs/a']]]));
		$this->assertSame([], self::loops(['$defs' => ['a' => ['$ref' => 42]]]));
	}//end testExternalAndDanglingReferencesAreNotLoops()

	public function testKeysWithSlashOrTildeAreEscapedInThePointer(): void {
		$this->assertSame(['/$defs/a~1b'], self::loops(['$defs' => ['a/b' => ['$ref' => '#/$defs/a~1b']]]));
		$this->assertSame(['/$defs/c~0d'], self::loops(['$defs' => ['c~d' => ['$ref' => '#/$defs/c~0d']]]));
	}//end testKeysWithSlashOrTildeAreEscapedInThePointer()

	public function testAReferenceIntoALoopIsNotItselfALoop(): void {
		$this->assertSame(
			['/$defs/a'],
			self::loops(['properties' => ['x' => ['$ref' => '#/$defs/a']], '$defs' => ['a' => ['$ref' => '#/$defs/a']]])
		);
	}//end testAReferenceIntoALoopIsNotItselfALoop()
}//end class
