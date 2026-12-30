<?php

/**
 * The SQL a nested `match` key compiles to on both platforms (openregister#1472).
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Db\MagicMapper\RbacMatchSql;
use OCA\OpenRegister\Db\MagicMapper\RbacSqlDialect;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Pins RbacNestedPathSql through RbacMatchSql.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\RbacNestedPathSql::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\RbacMatchSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacSqlDialect::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\NestedMatchPath::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RuleColumns::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RecordMetadataConditions::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacMatchValue::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacOperatorTerm::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\NestedColumnRef::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class RbacNestedPathSqlTest extends TestCase {

	/**
	 * The JSON at `permissions.viewers` on PostgreSQL.
	 *
	 * @var string
	 */
	private const PG_JSON = "((\"permissions\")::jsonb #> '{viewers}')";

	/**
	 * The JSON at `permissions.viewers` on MySQL.
	 *
	 * @var string
	 */
	private const MY_JSON = "JSON_EXTRACT(`permissions`, '$.\"viewers\"')";

	/**
	 * A compiler on one platform.
	 *
	 * `$user.none` resolves to null, `$user.groups` to a list with a null in it,
	 * `$user.count` to a number, anything else to itself.
	 *
	 * @param bool $postgres PostgreSQL rather than MySQL.
	 *
	 * @return RbacMatchSql
	 */
	private function compiler(bool $postgres): RbacMatchSql {
		$matcher = $this->createMock(ConditionMatcher::class);
		$matcher->method('namesUnknownMetadata')->willReturn(false);
		$matcher->method('resolveDynamicValue')->willReturnCallback(
			static fn (mixed $value): mixed => match ($value) {
				'$user.none' => null,
				'$user.groups' => ['editors', null, 'admins'],
				'$user.count' => 5,
				default => $value,
			}
		);

		$connection = $this->createMock(IDBConnection::class);
		if ($postgres === true) {
			$connection->method('getDatabasePlatform')->willReturn($this->createMock(PostgreSQLPlatform::class));
			$connection->method('getDatabaseProvider')->willReturn(IDBConnection::PLATFORM_POSTGRES);
		} else {
			$connection->method('getDatabasePlatform')->willReturn($this->createMock(MySQLPlatform::class));
			$connection->method('getDatabaseProvider')->willReturn(IDBConnection::PLATFORM_MYSQL);
		}

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($connection);

		return new RbacMatchSql($matcher, new RbacSqlDialect($container, $this->createMock(LoggerInterface::class)));
	}//end compiler()

	/**
	 * `$contains` of the caller's groups: an array at the path holding any non-null group.
	 *
	 * @return void
	 */
	public function testContainsGroupsOnPostgres(): void {
		$j = self::PG_JSON;
		$this->assertSame(
			"COALESCE(jsonb_typeof({$j}) = 'array' AND ({$j} @> to_jsonb('editors'::text) OR {$j} @> to_jsonb('admins'::text)), FALSE)",
			$this->compiler(true)->matchConditions(['permissions.viewers' => ['$contains' => '$user.groups']])
		);
	}//end testContainsGroupsOnPostgres()

	/**
	 * The same on MySQL, with the column qualified by an alias.
	 *
	 * @return void
	 */
	public function testContainsGroupsOnMysqlWithPrefix(): void {
		$j = "JSON_EXTRACT(t.`permissions`, '$.\"viewers\"')";
		$this->assertSame(
			"COALESCE(JSON_TYPE({$j}) = 'ARRAY' AND (JSON_CONTAINS({$j}, JSON_QUOTE('editors')) OR JSON_CONTAINS({$j}, JSON_QUOTE('admins'))), FALSE)",
			$this->compiler(false)->matchConditions(['permissions.viewers' => ['$contains' => '$user.groups']], 't.')
		);
	}//end testContainsGroupsOnMysqlWithPrefix()

	/**
	 * A plain string is `$eq`: only a JSON string equal to it.
	 *
	 * @return void
	 */
	public function testPlainStringIsStringEquality(): void {
		$j = self::PG_JSON;
		$this->assertSame(
			"COALESCE(CASE WHEN jsonb_typeof({$j}) = 'string' THEN ((\"permissions\")::jsonb #>> '{viewers}') END = 'alice', FALSE)",
			$this->compiler(true)->matchConditions(['permissions.viewers' => 'alice'])
		);

		$m = self::MY_JSON;
		$this->assertSame(
			"COALESCE(CASE WHEN LOWER(JSON_TYPE({$m})) = 'string' THEN JSON_UNQUOTE({$m}) END = 'alice', FALSE)",
			$this->compiler(false)->matchConditions(['permissions.viewers' => 'alice'])
		);
	}//end testPlainStringIsStringEquality()

	/**
	 * `$ne` and `$nin` hold for any present value but the excluded strings, never for a missing one.
	 *
	 * @return void
	 */
	public function testNegationsNeedAPresentValue(): void {
		$j = self::PG_JSON;
		$present = "COALESCE(jsonb_typeof({$j}) <> 'null', FALSE)";
		$string = "CASE WHEN jsonb_typeof({$j}) = 'string' THEN ((\"permissions\")::jsonb #>> '{viewers}') END";
		$this->assertSame(
			"({$present} AND COALESCE({$string} != 'x', TRUE))",
			$this->compiler(true)->matchConditions(['permissions.viewers' => ['$ne' => 'x']])
		);
		$this->assertSame(
			"({$present} AND COALESCE({$string} NOT IN ('x', 'y'), TRUE))",
			$this->compiler(true)->matchConditions(['permissions.viewers' => ['$nin' => ['x', 'y']]])
		);
		$this->assertSame($present, $this->compiler(true)->matchConditions(['permissions.viewers' => ['$nin' => []]]));
	}//end testNegationsNeedAPresentValue()

	/**
	 * `$in` over strings; an empty `$in` admits nothing.
	 *
	 * @return void
	 */
	public function testIn(): void {
		$j = self::PG_JSON;
		$string = "CASE WHEN jsonb_typeof({$j}) = 'string' THEN ((\"permissions\")::jsonb #>> '{viewers}') END";
		$this->assertSame(
			"COALESCE({$string} IN ('a', 'b'), FALSE)",
			$this->compiler(true)->matchConditions(['permissions.viewers' => ['$in' => ['a', 'b']]])
		);
		$this->assertSame(RbacMatchSql::IMPOSSIBLE, $this->compiler(true)->matchConditions(['permissions.viewers' => ['$in' => []]]));
	}//end testIn()

	/**
	 * `$exists` tests for a value other than JSON null, two-valued both ways; a plain null is `$exists: false`.
	 *
	 * @return void
	 */
	public function testExists(): void {
		$m = self::MY_JSON;
		$present = "COALESCE(LOWER(JSON_TYPE({$m})) <> 'null', FALSE)";
		$this->assertSame($present, $this->compiler(false)->matchConditions(['permissions.viewers' => ['$exists' => true]]));
		$this->assertSame('NOT '.$present, $this->compiler(false)->matchConditions(['permissions.viewers' => ['$exists' => false]]));
		$this->assertSame('NOT '.$present, $this->compiler(false)->matchConditions(['permissions.viewers' => null]));
	}//end testExists()

	/**
	 * Several operators all apply, next to an ordinary column condition.
	 *
	 * @return void
	 */
	public function testOperatorsAndColumnsCombine(): void {
		$sql = $this->compiler(true)->matchConditions(['status' => 'open', 'permissions.viewers' => ['$exists' => true, '$ne' => 'x']]);
		$this->assertStringStartsWith('("status" = \'open\' AND (COALESCE(jsonb_typeof(', (string)$sql);
		$this->assertStringContainsString(") <> 'null', FALSE) AND (COALESCE(", (string)$sql);
	}//end testOperatorsAndColumnsCombine()

	/**
	 * A deeper path and a camelCase property: the property is the column, the keys stay verbatim.
	 *
	 * @return void
	 */
	public function testDeepPathKeepsKeysVerbatim(): void {
		$pg = (string)$this->compiler(true)->matchConditions(['accessList.teamA.viewerGroups' => ['$exists' => true]]);
		$this->assertStringContainsString("((\"access_list\")::jsonb #> '{teamA,viewerGroups}')", $pg);

		$my = (string)$this->compiler(false)->matchConditions(['accessList.teamA.viewerGroups' => ['$exists' => true]]);
		$this->assertStringContainsString("JSON_EXTRACT(`access_list`, '$.\"teamA\".\"viewerGroups\"')", $my);
	}//end testDeepPathKeepsKeysVerbatim()

	/**
	 * Quotes in a value are escaped, never break out of the literal.
	 *
	 * @return void
	 */
	public function testValuesAreQuoted(): void {
		$sql = (string)$this->compiler(true)->matchConditions(['permissions.viewers' => "o'brien"]);
		$this->assertStringContainsString("= 'o''brien'", $sql);
	}//end testValuesAreQuoted()

	/**
	 * Every unsupported, malformed or unresolvable condition is the impossible predicate.
	 *
	 * @return void
	 */
	public function testFailsClosed(): void {
		foreach ([
			['permissions.viewers' => ['$gt' => 'a']],
			['permissions.viewers' => ['$contains' => 'x', '$lt' => 'y']],
			['permissions.viewers' => 5],
			['permissions.viewers' => ['a', 'b']],
			['permissions.viewers' => ['$contains' => '$user.none']],
			['permissions.viewers' => '$user.none'],
			['permissions.viewers' => '$user.groups'],
			['permissions.viewers' => ['$eq' => '$user.count']],
			["permissions.view'ers" => 'x'],
			['permissions..viewers' => 'x'],
		] as $block) {
			foreach ([true, false] as $postgres) {
				$this->assertSame(RbacMatchSql::IMPOSSIBLE, $this->compiler($postgres)->matchConditions($block), json_encode($block));
			}
		}
	}//end testFailsClosed()
}//end class
