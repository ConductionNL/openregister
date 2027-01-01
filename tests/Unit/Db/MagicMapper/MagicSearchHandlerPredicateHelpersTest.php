<?php

/**
 * MagicSearchHandler's small predicates: the ranked enum, the declared match type and the empty `_where`.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Characterisation of the predicates split out of applyRankedEnumOrder(),
 * isListSearchable() and conditionGroupOf().
 */
#[CoversClass(MagicSearchHandler::class)]
class MagicSearchHandlerPredicateHelpersTest extends TestCase {

	/**
	 * Call a private method of a handler built without its services.
	 *
	 * @param string            $method The method.
	 * @param array<int, mixed> $args   Its arguments.
	 *
	 * @return mixed The answer.
	 */
	private static function call(string $method, array $args): mixed {
		$handler = (new ReflectionClass(objectOrClass: MagicSearchHandler::class))->newInstanceWithoutConstructor();

		return (new ReflectionMethod(objectOrMethod: MagicSearchHandler::class, method: $method))->invokeArgs(object: $handler, args: $args);
	}//end call()

	/**
	 * Property definitions and the ranked enum they carry.
	 *
	 * @return array<string, array{0: mixed, 1: array<int, mixed>|null}>
	 */
	public static function rankedEnums(): array {
		return [
			'not an array'        => ['ranked', null],
			'not ranked'          => [['enum' => ['a', 'b']], null],
			'ranked is not true'  => [['x-enum-ranked' => 'yes', 'enum' => ['a']], null],
			'ranked without enum' => [['x-enum-ranked' => true], null],
			'enum not a list'     => [['x-enum-ranked' => true, 'enum' => 'a'], null],
			'empty enum'          => [['x-enum-ranked' => true, 'enum' => []], null],
			'keyed enum'          => [['x-enum-ranked' => true, 'enum' => [3 => 'low', 7 => 'high']], ['low', 'high']],
		];
	}//end rankedEnums()

	/**
	 * Only a non-empty enum marked `x-enum-ranked: true` is ranked, renumbered from 0.
	 *
	 * @param mixed                   $config   The property definition.
	 * @param array<int, mixed>|null $expected The ranked enum.
	 *
	 * @return void
	 */
	#[DataProvider('rankedEnums')]
	public function testRankedEnumOf(mixed $config, ?array $expected): void {
		$this->assertSame(expected: $expected, actual: self::call(method: 'rankedEnumOf', args: [$config]));
	}//end testRankedEnumOf()

	/**
	 * Property definitions and whether they declare a match type.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: bool}>
	 */
	public static function matchTypes(): array {
		return [
			'absent'     => [[], false],
			'not string' => [['matchType' => 3], false],
			'blank'      => [['matchType' => '  '], false],
			'declared'   => [['matchType' => 'exact'], true],
		];
	}//end matchTypes()

	/**
	 * A match type counts only as a non-blank string.
	 *
	 * @param array<string, mixed> $property The property definition.
	 * @param bool                 $expected Whether it declares one.
	 *
	 * @return void
	 */
	#[DataProvider('matchTypes')]
	public function testDeclaresMatchType(array $property, bool $expected): void {
		$this->assertSame(expected: $expected, actual: self::call(method: 'declaresMatchType', args: [$property]));
	}//end testDeclaresMatchType()

	/**
	 * An absent, empty-string or empty-array `_where` reads as no tree.
	 *
	 * @return void
	 */
	public function testAnEmptyWhereIsNoTree(): void {
		foreach ([null, '', []] as $where) {
			$this->assertNull(actual: self::call(method: 'conditionGroupOf', args: [$where]));
		}
	}//end testAnEmptyWhereIsNoTree()

	/**
	 * The offset of a page needs both the page and the limit.
	 *
	 * @return void
	 */
	public function testOffsetOfPage(): void {
		$this->assertNull(actual: self::call(method: 'offsetOfPage', args: [null, 10]));
		$this->assertNull(actual: self::call(method: 'offsetOfPage', args: [2, null]));
		$this->assertSame(expected: 10, actual: self::call(method: 'offsetOfPage', args: ['2', 10]));
	}//end testOffsetOfPage()
}//end class
