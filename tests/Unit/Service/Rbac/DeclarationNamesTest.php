<?php

/**
 * DeclarationNamesTest: the shape checks a declaration validator asks of a decoded block.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\DeclarationNames;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Names, name lists and maps are told apart from every other decoded value.
 */
#[CoversClass(DeclarationNames::class)]
final class DeclarationNamesTest extends TestCase {

	/**
	 * The checks under test.
	 *
	 * @var DeclarationNames
	 */
	private DeclarationNames $names;

	/**
	 * A fresh instance per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->names = new DeclarationNames();
	}//end setUp()

	/**
	 * Values and whether each is a name.
	 *
	 * @return array<string, array{mixed, bool}>
	 */
	public static function nameCases(): array {
		return [
			'word' => ['read', true],
			'padded word' => ['  read ', true],
			'empty string' => ['', false],
			'blank string' => ["  \t", false],
			'number' => [7, false],
			'null' => [null, false],
			'list' => [['read'], false],
		];
	}//end nameCases()

	/**
	 * A name is a string with something other than whitespace in it.
	 *
	 * @param mixed $value    The value.
	 * @param bool  $expected Whether it is a name.
	 *
	 * @return void
	 */
	#[DataProvider('nameCases')]
	public function testNameIsNonBlankString(mixed $value, bool $expected): void {
		$this->assertSame(expected: $expected, actual: $this->names->isName(value: $value));
	}//end testNameIsNonBlankString()

	/**
	 * Values and whether each is a name list, and a non-empty one.
	 *
	 * @return array<string, array{mixed, bool, bool}>
	 */
	public static function listCases(): array {
		return [
			'two names' => [['read', 'update'], true, true],
			'empty list' => [[], true, false],
			'blank item' => [['read', ' '], false, false],
			'number item' => [['read', 3], false, false],
			'map' => [['a' => 'read'], false, false],
			'string' => ['read', false, false],
			'null' => [null, false, false],
		];
	}//end listCases()

	/**
	 * A name list is a list whose every item is a name; the non-empty check also refuses [].
	 *
	 * @param mixed $value    The value.
	 * @param bool  $isList   Whether it is a name list.
	 * @param bool  $nonEmpty Whether it is a non-empty name list.
	 *
	 * @return void
	 */
	#[DataProvider('listCases')]
	public function testNameListShapes(mixed $value, bool $isList, bool $nonEmpty): void {
		$this->assertSame(expected: $isList, actual: $this->names->isNameList(value: $value));
		$this->assertSame(expected: $nonEmpty, actual: $this->names->isNonEmptyNameList(value: $value));
	}//end testNameListShapes()

	/**
	 * Only an array with keys that is not a list, and not empty, is a map.
	 *
	 * @return void
	 */
	public function testIsNonEmptyMap(): void {
		$this->assertTrue(condition: $this->names->isNonEmptyMap(value: ['guardian' => ['read']]));
		$this->assertFalse(condition: $this->names->isNonEmptyMap(value: []));
		$this->assertFalse(condition: $this->names->isNonEmptyMap(value: ['read', 'update']));
		$this->assertFalse(condition: $this->names->isNonEmptyMap(value: 'guardian'));
		$this->assertFalse(condition: $this->names->isNonEmptyMap(value: null));
	}//end testIsNonEmptyMap()

	/**
	 * The names of a list are trimmed and distinct, in first-seen order, with non-names left out.
	 *
	 * @return void
	 */
	public function testNamesAreTrimmedDistinctAndClean(): void {
		$this->assertSame(
			expected: ['read', 'update'],
			actual: $this->names->names(value: [' read', 'update', 'read ', '', 4, null, 'update'])
		);
		$this->assertSame(expected: ['a'], actual: $this->names->names(value: ['x' => 'a', 'y' => ' a ']));
		$this->assertSame(expected: [], actual: $this->names->names(value: 'read'));
		$this->assertSame(expected: [], actual: $this->names->names(value: null));
	}//end testNamesAreTrimmedDistinctAndClean()
}//end class
