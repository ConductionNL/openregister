<?php

/**
 * The array-property containment condition: one value, an empty or one-entry list, and several values.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\MagicMapper\RawObjectFieldFilter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RawObjectFieldFilter::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\JsonArrayContainment::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class MagicSearchHandlerArrayContainsTest extends TestCase {

	/**
	 * Filter values and the condition each gives on PostgreSQL and on MySQL.
	 *
	 * @return array<string, array{0: mixed, 1: string, 2: string}>
	 */
	public static function filters(): array {
		return [
			'one value'      => ['a', "COALESCE(tags, '[]')::jsonb @> '[\"a\"]'::jsonb", "JSON_CONTAINS(COALESCE(tags, '[]'), '[\"a\"]')"],
			'an empty list'  => [[], "COALESCE(tags, '[]')::jsonb @> '[\"\"]'::jsonb", "JSON_CONTAINS(COALESCE(tags, '[]'), '[\"\"]')"],
			'one-entry list' => [['b'], "COALESCE(tags, '[]')::jsonb @> '[\"b\"]'::jsonb", "JSON_CONTAINS(COALESCE(tags, '[]'), '[\"b\"]')"],
			'two values'     => [
				['a', 'b'],
				"(COALESCE(tags, '[]')::jsonb @> '[\"a\"]'::jsonb OR COALESCE(tags, '[]')::jsonb @> '[\"b\"]'::jsonb)",
				"(JSON_CONTAINS(COALESCE(tags, '[]'), '[\"a\"]') OR JSON_CONTAINS(COALESCE(tags, '[]'), '[\"b\"]'))",
			],
		];
	}//end filters()

	/**
	 * Each filter value gives the expected condition on both databases.
	 *
	 * @param mixed  $value    The filter value.
	 * @param string $postgres The expected PostgreSQL condition.
	 * @param string $mysql    The expected MySQL condition.
	 *
	 * @return void
	 */
	#[DataProvider('filters')]
	public function testTheConditionContainsAnyOfTheValues(mixed $value, string $postgres, string $mysql): void {
		self::assertSame(expected: $postgres, actual: self::condition(value: $value, isPostgres: true));
		self::assertSame(expected: $mysql, actual: self::condition(value: $value, isPostgres: false));
	}//end testTheConditionContainsAnyOfTheValues()

	/**
	 * The condition the handler builds for a `tags` column.
	 *
	 * @param mixed $value      The filter value.
	 * @param bool  $isPostgres Whether the platform is PostgreSQL.
	 *
	 * @return string The SQL.
	 */
	private static function condition(mixed $value, bool $isPostgres): string {
		$connection = new class {
			public function quote(mixed $value): string {
				return "'" . $value . "'";
			}
		};
		$handler = (new ReflectionClass(MagicSearchHandler::class))->newInstanceWithoutConstructor();
		$method  = new \ReflectionMethod(MagicSearchHandler::class, 'buildArrayPropertyConditionSql');

		return $method->invoke($handler, new RawObjectFieldFilter(quotedCol: 'tags', propertyType: 'array', connection: $connection, isPostgres: $isPostgres), $value);
	}//end condition()
}//end class
