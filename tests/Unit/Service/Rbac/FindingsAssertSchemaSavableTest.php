<?php

/**
 * Direct tests for assertSchemaSavable on MetadataConditionFindings and UnknownRuleKeyFindings: a clean
 * schema saves without reading the stored row, a new dead condition is refused, and one the stored schema
 * already held is let through.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\AuthorizationBlockException;
use OCA\OpenRegister\Service\Rbac\MetadataConditionFindings;
use OCA\OpenRegister\Service\Rbac\UnknownRuleKeyFindings;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Rbac\MetadataConditionFindings::class)]
#[CoversClass(\OCA\OpenRegister\Service\Rbac\UnknownRuleKeyFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AuthorizationEdit::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RecordMetadataConditions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RuleColumns::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\SchemaSave::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\StoredRuleBlocks::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\NestedMatchPath::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class FindingsAssertSchemaSavableTest extends TestCase {

	/**
	 * A schema whose rules only name known metadata saves, and the stored row is never read.
	 *
	 * @return void
	 */
	public function testACleanSchemaSavesWithoutReadingTheStoredRow(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->never())->method('getQueryBuilder');
		$schema = $this->schema(['_owner' => '$userId', 'status' => 'open']);

		(new MetadataConditionFindings($db))->assertSchemaSavable($schema);
		(new UnknownRuleKeyFindings($db))->assertSchemaSavable($schema);
		$this->addToAssertionCount(1);
	}

	/**
	 * A new condition on metadata records do not carry is refused, naming the schema and the key.
	 *
	 * @return void
	 */
	public function testANewDeadMetadataConditionIsRefused(): void {
		$this->expectException(AuthorizationBlockException::class);
		$this->expectExceptionMessageMatches('/The read rule for group "kcc" in schema "zaken" has a condition on "_bogus"/');

		(new MetadataConditionFindings($this->storing(null)))->assertSchemaSavable($this->schema(['_bogus' => 1]));
	}

	/**
	 * The same dead condition, already held by the stored schema, is let through.
	 *
	 * @return void
	 */
	public function testAStoredDeadMetadataConditionIsLetThrough(): void {
		$stored = ['authorization' => json_encode(self::authorization(['_bogus' => 1])), 'properties' => '{}'];

		(new MetadataConditionFindings($this->storing($stored)))->assertSchemaSavable($this->schema(['_bogus' => 1]));
		$this->addToAssertionCount(1);
	}

	/**
	 * A changed value is a new condition, so the stored one does not cover it.
	 *
	 * @return void
	 */
	public function testAChangedDeadMetadataConditionIsRefused(): void {
		$stored = ['authorization' => json_encode(self::authorization(['_bogus' => 1])), 'properties' => '{}'];
		$this->expectException(AuthorizationBlockException::class);

		(new MetadataConditionFindings($this->storing($stored)))->assertSchemaSavable($this->schema(['_bogus' => 2]));
	}

	/**
	 * A new condition on a key that is no property of the schema is refused.
	 *
	 * @return void
	 */
	public function testANewUnknownPropertyConditionIsRefused(): void {
		$this->expectException(AuthorizationBlockException::class);
		$this->expectExceptionMessageMatches('/in schema "zaken" has a condition on "bestaatniet", which names no property/');

		(new UnknownRuleKeyFindings($this->storing(null)))->assertSchemaSavable($this->schema(['bestaatniet' => 'x']));
	}

	/**
	 * The same unknown-key condition, already stored, is let through.
	 *
	 * @return void
	 */
	public function testAStoredUnknownPropertyConditionIsLetThrough(): void {
		$stored = ['authorization' => json_encode(self::authorization(['bestaatniet' => 'x'])), 'properties' => '{}'];

		(new UnknownRuleKeyFindings($this->storing($stored)))->assertSchemaSavable($this->schema(['bestaatniet' => 'x']));
		$this->addToAssertionCount(1);
	}

	/**
	 * A database whose schemas table answers the given row for id 7.
	 *
	 * @param array<string, mixed>|null $row The stored row, or null for none.
	 *
	 * @return IDBConnection
	 */
	private function storing(?array $row): IDBConnection {
		$result = $this->createMock(IResult::class);
		$result->method('fetch')->willReturn($row ?? false);
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('select')->willReturnSelf();
		$qb->method('from')->willReturnSelf();
		$qb->method('where')->willReturnSelf();
		$qb->method('expr')->willReturn($this->createMock(IExpressionBuilder::class));
		$qb->method('executeQuery')->willReturn($result);
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		return $db;
	}

	/**
	 * Schema `zaken` (id 7) with a `status` property and one read rule for group kcc matching on the given keys.
	 *
	 * @param array<string, mixed> $match The rule's match.
	 *
	 * @return Schema
	 */
	private function schema(array $match): Schema {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setSlug('zaken');
		$schema->setProperties(['status' => ['type' => 'string']]);
		$schema->setAuthorization(self::authorization($match));

		return $schema;
	}

	/**
	 * One read rule for group kcc.
	 *
	 * @param array<string, mixed> $match The rule's match.
	 *
	 * @return array<string, mixed>
	 */
	private static function authorization(array $match): array {
		return ['read' => [['group' => 'kcc', 'match' => $match]]];
	}
}
