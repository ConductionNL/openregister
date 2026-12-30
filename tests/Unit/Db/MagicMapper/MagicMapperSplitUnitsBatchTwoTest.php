<?php

/**
 * The small units MagicMapper's lock, catalogue, probe and logging code was split into (second batch).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Exception;
use OCA\OpenRegister\Tests\Unit\Db\MagicMapper\Support\MagicMapperFields;
use OCA\OpenRegister\Db\MagicMapper;
use OCP\BackgroundJob\IJobList;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;

/**
 * Direct calls of the private helpers split out of larger MagicMapper units.
 */
class MagicMapperSplitUnitsBatchTwoTest extends TestCase {

	/**
	 * A mapper without its constructor, with the given collaborators injected.
	 *
	 * @param array<string, mixed> $properties Private properties to set.
	 *
	 * @return MagicMapper
	 */
	private function mapper(array $properties): MagicMapper {
		$mapper = (new \ReflectionClass(MagicMapper::class))->newInstanceWithoutConstructor();
		foreach ($properties as $name => $value) {
			if (property_exists(\OCA\OpenRegister\Db\MagicMapper\MagicWriteState::class, $name) === true) {
				(new ReflectionProperty(\OCA\OpenRegister\Db\MagicMapper\MagicWriteState::class, $name))->setValue((new \ReflectionMethod(MagicMapper::class, 'writeState'))->invoke($mapper), $value);
				continue;
			}

			MagicMapperFields::set($name, $mapper, $value);
		}

		return $mapper;
	}//end mapper()

	/**
	 * Call a private method of the mapper.
	 *
	 * @param MagicMapper $mapper The mapper.
	 * @param string      $method The method name.
	 * @param array       $args   The arguments, in order.
	 *
	 * @return mixed The result.
	 */
	private function call(MagicMapper $mapper, string $method, array $args=[]): mixed {
		return (new ReflectionMethod(MagicMapper::class, $method))->invokeArgs($mapper, $args);
	}//end call()

	/**
	 * A container whose lookup yields the given value or throws.
	 *
	 * @param mixed $result The value to return, or a Throwable to throw.
	 *
	 * @return ContainerInterface
	 */
	private function container(mixed $result): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		if ($result instanceof \Throwable) {
			$container->method('get')->willThrowException($result);
			return $container;
		}

		$container->method('get')->willReturn($result);
		return $container;
	}//end container()

	/**
	 * The job list is returned when the container has one, and null otherwise.
	 *
	 * @return void
	 */
	public function testOptionalJobListIsNullUnlessTheContainerHasOne(): void {
		$jobList = $this->createMock(IJobList::class);

		$this->assertSame($jobList, $this->call($this->mapper(['container' => $this->container($jobList)]), 'optionalJobList'));
		$this->assertNull($this->call($this->mapper(['container' => $this->container(new \stdClass())]), 'optionalJobList'));
		$this->assertNull($this->call($this->mapper(['container' => $this->container(new Exception('none'))]), 'optionalJobList'));
	}//end testOptionalJobListIsNullUnlessTheContainerHasOne()

	/**
	 * The facet cache version service is null when the container lacks it or returns something else.
	 *
	 * @return void
	 */
	public function testFacetCacheVersionsIsNullWithoutAService(): void {
		$this->assertNull($this->call($this->mapper(['container' => $this->container(new \stdClass())]), 'facetCacheVersions'));
		$this->assertNull($this->call($this->mapper(['container' => $this->container(new Exception('none'))]), 'facetCacheVersions'));
	}//end testFacetCacheVersionsIsNullWithoutAService()

	/**
	 * The build lock is null when the cache factory is unavailable or the container throws.
	 *
	 * @return void
	 */
	public function testDistributedBuildLockIsNullWithoutADistributedCache(): void {
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isAvailable')->willReturn(false);

		$this->assertNull($this->call($this->mapper(['container' => $this->container($factory)]), 'distributedBuildLock'));
		$this->assertNull($this->call($this->mapper(['container' => $this->container(new Exception('none'))]), 'buildLocks'));
	}//end testDistributedBuildLockIsNullWithoutADistributedCache()

	/**
	 * A catalogue row is indexed by lower-cased table, with the column name and type.
	 *
	 * @return void
	 */
	public function testWithCatalogueRowIndexesNamesAndTypes(): void {
		$mapper  = $this->mapper([]);
		$columns = $this->call($mapper, 'withCatalogueRow', [[], ['tbl' => 'OC_T', 'col' => 'name', 'col_type' => 'text']]);
		$columns = $this->call($mapper, 'withCatalogueRow', [$columns, ['TBL' => 'oc_t', 'COL' => 'age', 'COL_TYPE' => 'int']]);

		$this->assertSame(['name' => true, 'age' => true], $columns['oc_t']['names']);
		$this->assertSame(['name' => 'text', 'age' => 'int'], $columns['oc_t']['types']);
	}//end testWithCatalogueRowIndexesNamesAndTypes()

	/**
	 * A catalogue row without a table or a column adds nothing.
	 *
	 * @return void
	 */
	public function testWithCatalogueRowIgnoresIncompleteRows(): void {
		$mapper = $this->mapper([]);

		$this->assertSame([], $this->call($mapper, 'withCatalogueRow', [[], ['tbl' => '', 'col' => 'x']]));
		$this->assertSame([], $this->call($mapper, 'withCatalogueRow', [[], ['tbl' => 't', 'col' => '']]));
	}//end testWithCatalogueRowIgnoresIncompleteRows()

	/**
	 * The stored-uuid scan has one placeholder per uuid and carries the flags.
	 *
	 * @return void
	 */
	public function testStoredUuidScanHasOnePlaceholderPerUuid(): void {
		$scan = $this->call($this->mapper([]), 'storedUuidScan', [['a', 'b', 'c'], true]);

		$this->assertSame('_uuid IN (?,?,?)', $scan->predicate);
		$this->assertSame(['a', 'b', 'c'], $scan->parameters);
		$this->assertTrue($scan->includeDeleted);
		$this->assertTrue($scan->storedRows);
	}//end testStoredUuidScanHasOnePlaceholderPerUuid()

	/**
	 * A failed table drop is logged as an error with the table and the failure.
	 *
	 * @return void
	 */
	public function testLogDropFailureNamesTheTable(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			$this->stringContains('Failed to drop table'),
			$this->callback(static fn (array $context): bool => $context['tableName'] === 'oc_x' && $context['error'] === 'boom')
		);

		$this->call($this->mapper(['logger' => $logger]), 'logDropFailure', ['oc_x', new Exception('boom')]);
	}//end testLogDropFailureNamesTheTable()

	/**
	 * A failed column check is logged as a warning with the table, the column and the failure.
	 *
	 * @return void
	 */
	public function testLogColumnCheckFailureNamesTableAndColumn(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('Failed to check column existence'),
			$this->callback(
				static fn (array $context): bool => $context['tableName'] === 'oc_x'
					&& $context['column'] === 'c'
					&& $context['error'] === 'boom'
			)
		);

		$this->call(
			$this->mapper(['logger' => $logger]),
			'logColumnCheckFailure',
			[new Exception('boom'), ['tableName' => 'oc_x', 'column' => 'c']]
		);
	}//end testLogColumnCheckFailureNamesTableAndColumn()

	/**
	 * A recorded live-only refusal is thrown when the guarded update matches no row.
	 *
	 * @return void
	 */
	public function testExecuteLiveGuardedUpdateThrowsTheRecordedRefusalOnNoMatch(): void {
		$qb = $this->createMock(\OCP\DB\QueryBuilder\IQueryBuilder::class);
		$qb->method('expr')->willReturn($this->createMock(\OCP\DB\QueryBuilder\IExpressionBuilder::class));
		$qb->method('executeStatement')->willReturn(0);
		$qb->expects($this->once())->method('andWhere');

		$mapper = $this->mapper(['liveRowOnlyWrites' => ['u1' => new RuntimeException('gone')]]);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('gone');
		$this->call($mapper, 'executeLiveGuardedUpdate', [$qb, 'u1']);
	}//end testExecuteLiveGuardedUpdateThrowsTheRecordedRefusalOnNoMatch()

	/**
	 * Without a live-only record the update runs unrestricted and returns its row count.
	 *
	 * @return void
	 */
	public function testExecuteLiveGuardedUpdateIsUnrestrictedWithoutARecord(): void {
		$qb = $this->createMock(\OCP\DB\QueryBuilder\IQueryBuilder::class);
		$qb->method('executeStatement')->willReturn(2);
		$qb->expects($this->never())->method('andWhere');

		$this->assertSame(2, $this->call($this->mapper(['liveRowOnlyWrites' => []]), 'executeLiveGuardedUpdate', [$qb, 'u1']));
	}//end testExecuteLiveGuardedUpdateIsUnrestrictedWithoutARecord()

	/**
	 * A readable table is added to the pairs and its register and schema are kept once.
	 *
	 * @return void
	 */
	public function testWithReadableTableKeepsEachRegisterAndSchemaOnce(): void {
		$mapper = $this->mapper([]);
		$table  = ['registerJson' => 'R', 'schemaJson' => 'S', 'register' => 'reg', 'schema' => 'sch'];
		$found  = ['pairs' => [], 'registers' => [], 'schemas' => []];

		$found = $this->call($mapper, 'withReadableTable', [$found, ['registerId' => 1, 'schemaId' => 2], $table]);
		$found = $this->call($mapper, 'withReadableTable', [$found, ['registerId' => 1, 'schemaId' => 3], ['registerJson' => 'R2', 'schemaJson' => 'S3', 'register' => 'reg', 'schema' => 'sch3']]);

		$this->assertSame([1 => 'R'], $found['registers']);
		$this->assertSame([2 => 'S', 3 => 'S3'], $found['schemas']);
		$this->assertCount(2, $found['pairs']);
	}//end testWithReadableTableKeepsEachRegisterAndSchemaOnce()

	/**
	 * Identifier lists accept a scalar or an array, drop non-numeric values and de-duplicate.
	 *
	 * @return void
	 */
	public function testIdentifierListNormalisesScalarsAndArrays(): void {
		$mapper = $this->mapper([]);

		$this->assertSame([], $this->call($mapper, 'identifierList', [null]));
		$this->assertSame([5], $this->call($mapper, 'identifierList', ['5']));
		$this->assertSame([1, 2], $this->call($mapper, 'identifierList', [[1, '2', 'x', 1]]));
	}//end testIdentifierListNormalisesScalarsAndArrays()

}//end class
