<?php

/**
 * Direct calls of MagicMapper's carrier write and search entry points no test called by name.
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
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectChange;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectInsert;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchRequest;
use OCA\OpenRegister\Db\MagicMapper\SlugBackfillCursor;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\ObjectLookupFailedException;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use ReflectionProperty;
use RuntimeException;

/**
 * The refusals of insertWith and updateChange, the no-table slug page, and searches that select nothing.
 */
class MagicMapperCarrierWritesAndSearchesDirectTest extends TestCase {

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
		(new ReflectionProperty(MagicMapper::class, 'db'))->setValue($mapper, $db);
		(new ReflectionProperty(MagicMapper::class, 'logger'))->setValue($mapper, ($logger ?? new NullLogger()));

		return $mapper;
	}//end mapper()

	/**
	 * An object that names no register and no schema.
	 *
	 * @return ObjectEntity
	 */
	private function unplacedObject(): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('u-unplaced');

		return $entity;
	}//end unplacedObject()

	public function testAnInsertThatCannotBePlacedIsRefusedBeforeAnyWrite(): void {
		$mapper = $this->mapper(['insertObjectEntity']);
		$mapper->expects($this->never())->method('insertObjectEntity');

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Cannot insert object without register and schema context');

		$mapper->insertWith(new MagicObjectInsert(entity: $this->unplacedObject()));
	}//end testAnInsertThatCannotBePlacedIsRefusedBeforeAnyWrite()

	public function testAnUpdateThatCannotReadTheStoredObjectIsRefusedAndWarns(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('the update is refused'),
			$this->callback(static fn (array $context): bool => $context['entityUuid'] === 'u-unplaced')
		);

		$mapper = $this->mapper(['find', 'updateObjectEntity'], $logger);
		$mapper->expects($this->once())->method('find')->willThrowException(new RuntimeException('gone'));
		$mapper->expects($this->never())->method('updateObjectEntity');

		try {
			$mapper->updateChange(new MagicObjectChange(entity: $this->unplacedObject()));
			$this->fail('The update went on without the stored object.');
		} catch (ObjectLookupFailedException $e) {
			$this->assertSame('The stored object could not be read, so it was not updated.', $e->getMessage());
			$this->assertSame('gone', $e->getPrevious()?->getMessage());
		}
	}//end testAnUpdateThatCannotReadTheStoredObjectIsRefusedAndWarns()

	public function testAnUpdateWithItsOldObjectButNoPlaceIsRefusedWithoutReading(): void {
		$mapper = $this->mapper(['find', 'updateObjectEntity']);
		$mapper->expects($this->never())->method('find');
		$mapper->expects($this->never())->method('updateObjectEntity');

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Cannot update object without register and schema context');

		$mapper->updateChange(new MagicObjectChange(entity: $this->unplacedObject(), oldEntity: new ObjectEntity()));
	}//end testAnUpdateWithItsOldObjectButNoPlaceIsRefusedWithoutReading()

	public function testASlugBackfillPageOfAMissingTableIsEmptyAndKeepsTheCursor(): void {
		$table  = new RegisterSchema(register: new Register(), schema: new Schema());
		$mapper = $this->mapper(['existsTableForRegisterSchema']);
		$mapper->expects($this->once())->method('existsTableForRegisterSchema')
			->with($table->register, $table->schema)->willReturn(false);

		$page = $mapper->findSlugBackfillPageIn($table, new SlugBackfillCursor(afterId: 42, pageSize: 500));

		$this->assertSame(['rows' => [], 'fetched' => 0, 'lastId' => 42], $page);
	}//end testASlugBackfillPageOfAMissingTableIsEmptyAndKeepsTheCursor()

	public function testASearchOverAnEmptyIdListFindsAndCountsNothing(): void {
		$mapper = $this->mapper(['getTableNameForRegisterSchema']);
		$mapper->expects($this->never())->method('getTableNameForRegisterSchema');
		$search = new MagicSearchRequest(query: ['@self' => ['register' => 3, 'schema' => 7]], ids: []);

		$this->assertSame([], $mapper->searchBy($search));
		$this->assertSame(0, $mapper->countBy($search));
	}//end testASearchOverAnEmptyIdListFindsAndCountsNothing()

	public function testASearchWhoseIdsMissTheQuerysOwnIdsFindsAndCountsNothing(): void {
		$mapper = $this->mapper(['getTableNameForRegisterSchema']);
		$mapper->expects($this->never())->method('getTableNameForRegisterSchema');
		$search = new MagicSearchRequest(query: ['_ids' => ['u-1', 'u-2']], ids: ['u-3']);

		$this->assertSame([], $mapper->searchBy($search, false, false));
		$this->assertSame(0, $mapper->countBy($search, false, false));
	}//end testASearchWhoseIdsMissTheQuerysOwnIdsFindsAndCountsNothing()
}//end class
