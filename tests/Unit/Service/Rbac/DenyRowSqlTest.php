<?php

/**
 * The not-denied row predicate, asserted as the exact SQL each platform receives.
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
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\DenyResolver;
use OCA\OpenRegister\Service\Rbac\DenyRowSql;
use OCA\OpenRegister\Service\Rbac\DenyRowTest;
use PHPUnit\Framework\TestCase;

/**
 * Tests for DenyRowSql.
 */
class DenyRowSqlTest extends TestCase {

	/**
	 * The builder under test.
	 *
	 * @var DenyRowSql
	 */
	private DenyRowSql $rowSql;

	/**
	 * Builds a fresh builder.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->rowSql = new DenyRowSql();
	}//end setUp()

	/**
	 * MariaDB/MySQL: the key probe first, then one JSON_CONTAINS term per candidate shape.
	 *
	 * @return void
	 */
	public function testMysqlPredicateIsTheProbeOrNoContainedCandidate(): void {
		$sql = $this->rowSql->notDeniedRowSql(new DenyRowTest('t._authorization', 'read', false), ['hr']);

		$expected = "((COALESCE(t._authorization, '') NOT LIKE '%\"deny\"%') OR NOT ("
			."(COALESCE(JSON_CONTAINS(COALESCE(JSON_EXTRACT(t._authorization, '$.deny.read'), JSON_ARRAY()), '[\"hr\"]'), 0) = 1)"
			." OR (COALESCE(JSON_CONTAINS(COALESCE(JSON_EXTRACT(t._authorization, '$.deny.read'), JSON_ARRAY()), '[{\"group\":\"hr\"}]'), 0) = 1)"
			."))";
		$this->assertSame($expected, $sql);
	}//end testMysqlPredicateIsTheProbeOrNoContainedCandidate()

	/**
	 * PostgreSQL: a text cast in the probe and jsonb containment, the user shape unwrapped from its prefix.
	 *
	 * @return void
	 */
	public function testPostgresPredicateUsesJsonbContainmentAndTheUserShape(): void {
		$sql = $this->rowSql->notDeniedRowSql(new DenyRowTest('o._authorization', 'update', true), ['user:bob']);

		$expected = "((COALESCE(o._authorization::text, '') NOT LIKE '%\"deny\"%') OR NOT ("
			."(COALESCE(COALESCE(o._authorization, '{}')::jsonb -> 'deny' -> 'update', '[]'::jsonb) @> '[\"user:bob\"]'::jsonb)"
			." OR (COALESCE(COALESCE(o._authorization, '{}')::jsonb -> 'deny' -> 'update', '[]'::jsonb) @> '[{\"user\":\"bob\"}]'::jsonb)"
			."))";
		$this->assertSame($expected, $sql);
	}//end testPostgresPredicateUsesJsonbContainmentAndTheUserShape()

	/**
	 * No principals, or none that can be encoded, deny no row.
	 *
	 * @return void
	 */
	public function testNoUsablePrincipalDeniesNoRow(): void {
		$this->assertSame('1 = 1', $this->rowSql->notDeniedRowSql(new DenyRowTest('t._authorization', 'read', false), []));
		$this->assertSame('1 = 1', $this->rowSql->notDeniedRowSql(new DenyRowTest('t._authorization', 'read', false), ["\xB1"]));
	}//end testNoUsablePrincipalDeniesNoRow()

	/**
	 * An action that cannot be a JSON path segment denies every row.
	 *
	 * @return void
	 */
	public function testAnUnsafeActionDeniesEveryRow(): void {
		$this->assertSame('1 = 0', $this->rowSql->notDeniedRowSql(new DenyRowTest('t._authorization', 'read.x', false), ['hr']));
		$this->assertSame('1 = 0', $this->rowSql->notDeniedRowSql(new DenyRowTest('t._authorization', '', true), ['hr']));
	}//end testAnUnsafeActionDeniesEveryRow()

	/**
	 * MySQL escapes backslashes and quotes; PostgreSQL only quotes.
	 *
	 * @return void
	 */
	public function testLiteralEscapingFollowsThePlatform(): void {
		$mysql = $this->rowSql->notDeniedRowSql(new DenyRowTest('t._authorization', 'read', false), ["o'b\\c"]);
		$this->assertStringContainsString("'[\"o''b\\\\\\\\c\"]'", $mysql);

		$postgres = $this->rowSql->notDeniedRowSql(new DenyRowTest('t._authorization', 'read', true), ["o'b"]);
		$this->assertStringContainsString("'[\"o''b\"]'::jsonb", $postgres);
	}//end testLiteralEscapingFollowsThePlatform()

	/**
	 * The resolver hands the question to this builder unchanged.
	 *
	 * @return void
	 */
	public function testTheResolverDelegatesToTheBuilder(): void {
		$test       = new DenyRowTest('t._authorization', 'delete', true);
		$principals = ['public', 'authenticated', 'user:ann', 'hr'];

		$this->assertSame(
			$this->rowSql->notDeniedRowSql(test: $test, principals: $principals),
			(new DenyResolver())->notDeniedRowSql(test: $test, principals: $principals)
		);
	}//end testTheResolverDelegatesToTheBuilder()
}//end class
