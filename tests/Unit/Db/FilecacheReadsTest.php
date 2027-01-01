<?php

/**
 * FilecacheReadsTest
 *
 * Covers FilecacheReads on its own: the folder named after an object uuid,
 * the batched file ids per uuid, the owning object of a file and the
 * instance-wide inventory, against a query builder that answers queued rows.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Files\Db\FilecacheReads;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IFunctionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

/**
 * FilecacheReads answers from the rows each query fetches.
 *
 * @covers \OCA\OpenRegister\Files\Db\FilecacheReads
 */
class FilecacheReadsTest extends TestCase {

	/**
	 * How many queries ran.
	 *
	 * @var int
	 */
	private int $queries = 0;

	/**
	 * An object without a uuid has no folder, and no query runs.
	 *
	 * @return void
	 */
	public function testNoUuidMeansNoFolder(): void {
		$reads = $this->reads(answers: []);

		self::assertNull($reads->folderIdForUuid(uuid: null));
		self::assertSame(0, $this->queries);
	}//end testNoUuidMeansNoFolder()

	/**
	 * Of several folders named after the uuid the oldest (lowest fileid) wins; none gives null.
	 *
	 * @return void
	 */
	public function testTheOldestFolderNamedAfterTheUuidWins(): void {
		$reads = $this->reads(answers: [[['fileid' => '9'], ['fileid' => '4'], ['fileid' => '6']], []]);

		self::assertSame(4, $reads->folderIdForUuid(uuid: 'uuid-a'));
		self::assertNull($reads->folderIdForUuid(uuid: 'uuid-b'));
	}//end testTheOldestFolderNamedAfterTheUuidWins()

	/**
	 * File ids per uuid: unusable uuids are dropped, the first (oldest) folder per name counts, and a uuid without a folder gets none.
	 *
	 * @return void
	 */
	public function testFileIdsPerUuidComeFromTheOldestFolder(): void {
		$folders = [
			['name' => 'a', 'fileid' => '10'],
			['name' => 'a', 'fileid' => '12'],
			['name' => 'b', 'fileid' => '11'],
		];
		$children = [
			['parent' => '10', 'fileid' => '100'],
			['parent' => '10', 'fileid' => '101'],
			['parent' => '12', 'fileid' => '999'],
		];
		$reads = $this->reads(answers: [$folders, $children]);

		self::assertSame(
			['a' => [100, 101], 'b' => [], 'c' => []],
			$reads->fileIdsForObjects(uuids: ['a', 'b', 'c', '', 7])
		);
		self::assertSame(2, $this->queries);
	}//end testFileIdsPerUuidComeFromTheOldestFolder()

	/**
	 * Without any usable uuid nothing is queried; without any folder only the folder query runs.
	 *
	 * @return void
	 */
	public function testFileIdsStopEarly(): void {
		$reads = $this->reads(answers: [[]]);

		self::assertSame([], $reads->fileIdsForObjects(uuids: ['', null]));
		self::assertSame(0, $this->queries);
		self::assertSame(['a' => []], $reads->fileIdsForObjects(uuids: ['a']));
		self::assertSame(1, $this->queries);
	}//end testFileIdsStopEarly()

	/**
	 * The owning object is the parent folder's name; no name, false or '' gives null.
	 *
	 * @return void
	 */
	public function testTheOwningObjectIsTheParentFolderName(): void {
		$reads = $this->reads(answers: ['uuid-x', false, '', null]);

		self::assertSame('uuid-x', $reads->owningObjectUuid(fileId: 5));
		self::assertNull($reads->owningObjectUuid(fileId: 6));
		self::assertNull($reads->owningObjectUuid(fileId: 7));
		self::assertNull($reads->owningObjectUuid(fileId: 8));
	}//end testTheOwningObjectIsTheParentFolderName()

	/**
	 * The inventory reads its counts and totals as integers, a missing total as 0, and untracked files as rows.
	 *
	 * @return void
	 */
	public function testTheInventoryReadsCountsAndRows(): void {
		$untracked = [['fileid' => 3, 'path' => 'files/a.pdf'], ['fileid' => 4, 'path' => 'files/b.pdf']];
		$reads = $this->reads(answers: [[['count' => '5']], [['total_size' => null]], $untracked, '7']);

		self::assertSame(5, $reads->countAllFiles());
		self::assertSame(0, $reads->getTotalFilesSize());
		self::assertSame($untracked, $reads->findUntrackedFiles(limit: 2, offset: 0));
		self::assertSame(7, $reads->countUntrackedFiles());
	}//end testTheInventoryReadsCountsAndRows()

	/**
	 * A FilecacheReads whose queries answer in turn: a list of rows to fetch, or one value for fetchOne.
	 *
	 * @param array<int, mixed> $answers What each query answers.
	 *
	 * @return FilecacheReads
	 */
	private function reads(array $answers): FilecacheReads {
		$expr = $this->createMock(IExpressionBuilder::class);
		$func = $this->createMock(IFunctionBuilder::class);
		$func->method('count')->willReturn($this->createMock(IQueryFunction::class));

		$qb = $this->createMock(IQueryBuilder::class);
		foreach (['select', 'selectAlias', 'from', 'where', 'andWhere', 'leftJoin', 'innerJoin', 'orderBy', 'setMaxResults', 'setFirstResult'] as $fluent) {
			$qb->method($fluent)->willReturnSelf();
		}

		$qb->method('expr')->willReturn($expr);
		$qb->method('func')->willReturn($func);
		$qb->method('createFunction')->willReturn($this->createMock(IQueryFunction::class));
		$qb->method('createNamedParameter')->willReturnArgument(0);
		$qb->method('executeQuery')->willReturnCallback(
			function () use (&$answers): IResult {
				$this->queries++;
				$answer = array_shift($answers);
				$result = $this->createMock(IResult::class);
				$rows   = (is_array($answer) === true) ? $answer : [];
				$result->method('fetch')->willReturnOnConsecutiveCalls(...[...$rows, false]);
				$result->method('fetchOne')->willReturn($answer);

				return $result;
			}
		);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		return new FilecacheReads(db: $db);
	}//end reads()
}//end class
