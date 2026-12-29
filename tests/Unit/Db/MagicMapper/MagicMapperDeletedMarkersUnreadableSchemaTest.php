<?php

/**
 * A trash scan that must be narrowed to the caller, on a table whose schema
 * cannot be read, counts none of its deleted rows rather than all of them.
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

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Tests\Unit\Db\MagicMapper\Support\MagicMapperFields;
use OCA\OpenRegister\Db\MagicMapper\DeletedScanTable;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCA\OpenRegister\Service\OrganisationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * Tests for the deleted-marker scan of a table whose schema is gone.
 */
#[CoversClass(MagicMapper::class)]
#[UsesClass(OrganisationContext::class)]
#[UsesClass(DeletedScanTable::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class MagicMapperDeletedMarkersUnreadableSchemaTest extends TestCase {

	public function testAnUnreadableSchemaYieldsNoMarkersAndRunsNoQuery(): void {
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('isNotNull')->willReturn('t._deleted IS NOT NULL');
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		foreach (['select', 'from', 'where'] as $verb) {
			$qb->method($verb)->willReturnSelf();
		}

		$qb->expects($this->never())->method('executeQuery');

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->once())->method('find')
			->with(7, [], false, false)
			->willThrowException(new DoesNotExistException('gone'));

		$search = $this->createMock(MagicSearchHandler::class);
		$search->expects($this->never())->method('applyAccessControlToQuery');

		$mapper = (new ReflectionClass(MagicMapper::class))->newInstanceWithoutConstructor();
		foreach (['db' => $db, 'schemaMapper' => $schemas, 'searchHandler' => $search] as $name => $value) {
			MagicMapperFields::set($name, $mapper, $value);
		}

		$markers = (new ReflectionMethod(MagicMapper::class, 'deletedMarkersInTable'))->invoke(
			$mapper,
			new DeletedScanTable(table: ['registerId' => 3, 'schemaId' => 7], access: ['rbac' => true, 'multitenancy' => false])
		);

		$this->assertSame([], $markers);
	}//end testAnUnreadableSchemaYieldsNoMarkersAndRunsNoQuery()
}//end class
