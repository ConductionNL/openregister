<?php

/**
 * On PostgreSQL the batch soft-delete CASE is cast to jsonb: its WHEN/THEN
 * literals make the CASE text, which a jsonb column refuses (SQLSTATE 42804).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\Platforms\MySQL80Platform;
use Doctrine\DBAL\Platforms\PostgreSQL120Platform;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * Tests for the platform cast of the batch soft-delete UPDATE.
 */
#[CoversClass(MagicMapper::class)]
#[UsesClass(ObjectEntity::class)]
class MagicMapperBatchSoftDeletePostgresCastTest extends TestCase {

	/**
	 * The SQL handed to createFunction().
	 *
	 * @var list<string>
	 */
	private array $functions = [];

	public function testThePostgresCaseIsCastToJsonb(): void {
		$this->softDeleteOn(platform: PostgreSQL120Platform::class);

		$this->assertCount(1, $this->functions);
		$this->assertSame('(CASE _uuid WHEN :p THEN :p END)::jsonb', $this->functions[0]);
	}//end testThePostgresCaseIsCastToJsonb()

	public function testTheMySqlCaseIsNotCast(): void {
		$this->softDeleteOn(platform: MySQL80Platform::class);

		$this->assertSame('(CASE _uuid WHEN :p THEN :p END)', $this->functions[0]);
	}//end testTheMySqlCaseIsNotCast()

	/**
	 * Soft-delete one object on a connection of the given platform.
	 *
	 * @param class-string $platform The Doctrine platform class.
	 *
	 * @return void
	 */
	private function softDeleteOn(string $platform): void {
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('in')->willReturn('in');
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturn(':p');
		$qb->method('createFunction')->willReturnCallback(function (string $sql): string {
			$this->functions[] = $sql;
			return $sql;
		});
		foreach (['update', 'set', 'where'] as $verb) {
			$qb->method($verb)->willReturnSelf();
		}

		$qb->expects($this->once())->method('executeStatement')->willReturn(1);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);
		$db->method('getDatabasePlatform')->willReturn($this->createMock($platform));

		$mapper = (new ReflectionClass(MagicMapper::class))->newInstanceWithoutConstructor();
		(new ReflectionProperty(MagicMapper::class, 'db'))->setValue($mapper, $db);
		(new ReflectionProperty(MagicMapper::class, 'objectIndex'))->setValue($mapper, null);

		$entity = new ObjectEntity();
		$entity->setUuid('u-1');
		$entity->setDeleted(['deleted' => '2026-12-10T00:00:00+00:00']);

		(new ReflectionMethod(MagicMapper::class, 'executeBatchSoftDeleteUpdate'))->invoke($mapper, 'openregister_table_1_2', [['entity' => $entity, 'old' => $entity]]);
	}//end softDeleteOn()
}//end class
