<?php

/**
 * Direct calls of MagicMapper entry points no test called by name: paged search, relation reads, folder and delete refusals.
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
use OCA\OpenRegister\Db\MagicMapper\FolderRecord;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectDelete;
use OCA\OpenRegister\Db\MagicMapper\MagicPaginatedSearch;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use ReflectionProperty;
use RuntimeException;

/**
 * What these entry points answer before they reach a table.
 */
class MagicMapperCarrierReadsAndRefusalsDirectTest extends TestCase {

	/**
	 * A mapper with the given methods doubled and a database that must not be asked.
	 *
	 * @param string[]             $methods Methods to double.
	 * @param LoggerInterface|null $logger  Logger to inject.
	 *
	 * @return MagicMapper&MockObject
	 */
	private function mapper(array $methods, ?LoggerInterface $logger=null): MagicMapper {
		$mapper = $this->getMockBuilder(MagicMapper::class)
			->disableOriginalConstructor()
			->onlyMethods($methods)
			->getMock();

		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->never())->method('getQueryBuilder');
		$this->inject($mapper, 'db', $db);
		$this->inject($mapper, 'logger', ($logger ?? new NullLogger()));

		return $mapper;
	}//end mapper()

	/**
	 * Set a private property of the mapper.
	 *
	 * @param MagicMapper $mapper The mapper.
	 * @param string      $name   Property name.
	 * @param mixed       $value  Value.
	 *
	 * @return void
	 */
	private function inject(MagicMapper $mapper, string $name, mixed $value): void {
		MagicMapperFields::set($name, $mapper, $value);
	}//end inject()

	public function testAPagedSearchOverAnEmptyIdListAnswersAnEmptyPage(): void {
		$mapper = $this->mapper(['getAllRegisterSchemaPairs']);
		$mapper->expects($this->never())->method('getAllRegisterSchemaPairs');

		$page = $mapper->searchPaginatedBy(new MagicPaginatedSearch(searchQuery: ['_limit' => 20], countQuery: [], ids: []));

		$this->assertSame(['results' => [], 'total' => 0, 'registers' => [], 'schemas' => []], $page);
	}//end testAPagedSearchOverAnEmptyIdListAnswersAnEmptyPage()

	public function testAPagedSearchWhoseIdsMissTheQuerysOwnIdsAnswersAnEmptyPage(): void {
		$mapper = $this->mapper(['getAllRegisterSchemaPairs']);
		$mapper->expects($this->never())->method('getAllRegisterSchemaPairs');

		$page = $mapper->searchPaginatedBy(
			new MagicPaginatedSearch(searchQuery: ['_ids' => ['u-1']], countQuery: ['_ids' => ['u-1']], ids: ['u-2']),
			false,
			false,
			'org-1'
		);

		$this->assertSame(0, $page['total']);
		$this->assertSame([], $page['results']);
	}//end testAPagedSearchWhoseIdsMissTheQuerysOwnIdsAnswersAnEmptyPage()

	public function testARelationReadWithoutUuidFindsNothing(): void {
		$this->assertSame([], $this->mapper(['getAllRegisterSchemaPairs'])->findRelatedTo(''));
	}//end testARelationReadWithoutUuidFindsNothing()

	public function testAFolderIsNotRecordedForAnObjectWithoutUuid(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Cannot record an object folder without the object uuid');

		$this->mapper(['getTableNameForRegisterSchema'])->recordFolderOf(new ObjectEntity(), new FolderRecord(expected: null, folderId: '12'));
	}//end testAFolderIsNotRecordedForAnObjectWithoutUuid()

	public function testAFolderIsNotRecordedForAnObjectThatNamesNoPlace(): void {
		$entity = new ObjectEntity();
		$entity->setUuid('u-unplaced');

		$mapper = $this->mapper(['getTableNameForRegisterSchema']);
		$mapper->expects($this->never())->method('getTableNameForRegisterSchema');

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Cannot record an object folder without register and schema context');

		$mapper->recordFolderOf($entity, new FolderRecord(expected: '11', folderId: '12'));
	}//end testAFolderIsNotRecordedForAnObjectThatNamesNoPlace()

	public function testAnObjectWithoutUuidIsNotDeleted(): void {
		$mapper = $this->mapper(['getTableNameForRegisterSchema', 'assertDeletable']);
		$mapper->method('getTableNameForRegisterSchema')->willReturn('openregister_table_3_7');
		// Without events the delete guard is not asked.
		$mapper->expects($this->never())->method('assertDeletable');

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Cannot delete object entity without UUID');

		$mapper->deleteObjectIn(
			new RegisterSchema(register: new Register(), schema: new Schema()),
			new MagicObjectDelete(entity: new ObjectEntity(), hardDelete: true, dispatchEvents: false)
		);
	}//end testAnObjectWithoutUuidIsNotDeleted()

	public function testADeleteWithEventsAsksTheDeleteGuardFirst(): void {
		$entity = new ObjectEntity();
		$mapper = $this->mapper(['getTableNameForRegisterSchema', 'assertDeletable']);
		$mapper->expects($this->once())->method('assertDeletable')->with($entity)
			->willThrowException(new RuntimeException('held by a legal hold'));
		$mapper->expects($this->never())->method('getTableNameForRegisterSchema');

		$this->expectExceptionMessage('held by a legal hold');

		$mapper->deleteObjectIn(new RegisterSchema(register: new Register(), schema: new Schema()), new MagicObjectDelete(entity: $entity));
	}//end testADeleteWithEventsAsksTheDeleteGuardFirst()

	public function testListingBySchemaReadsOnlyThatSchemasPairsAndSurvivesOneThatFails(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('Failed to search table for findBySchema'),
			$this->callback(static fn (array $context): bool => $context['registerId'] === 2 && $context['schemaId'] === 5)
		);

		$mapper = $this->mapper(['getRegisterSchemaPairsForSchema'], $logger);
		$mapper->expects($this->once())->method('getRegisterSchemaPairsForSchema')->with(5)->willReturn(
			[['registerId' => 2, 'schemaId' => 5]]
		);

		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->expects($this->once())->method('find')->with(2)->willThrowException(new RuntimeException('register gone'));
		$this->inject($mapper, 'registerMapper', $registers);

		$this->assertSame([], $mapper->findBySchemaListed(5, new ListQuery(limit: 10, offset: 0)));
	}//end testListingBySchemaReadsOnlyThatSchemasPairsAndSurvivesOneThatFails()
}//end class
