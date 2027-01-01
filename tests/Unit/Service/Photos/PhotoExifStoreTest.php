<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The EXIF cache rows are read by file id and replaced when a file is read again.
 *
 * @spec openspec/specs/integration-photos/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Photos;

use OCA\OpenRegister\Service\Photos\PhotoExifStamp;
use OCA\OpenRegister\Service\Photos\PhotoExifStore;
use OCP\DB\Exception;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for PhotoExifStore.
 */
#[CoversClass(PhotoExifStore::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(PhotoExifStamp::class)]
final class PhotoExifStoreTest extends TestCase {

	/**
	 * Every value bound to a query, in order.
	 *
	 * @var array<int, mixed>
	 */
	private array $bound = [];

	/**
	 * The statements run: delete and insert.
	 *
	 * @var array<int, string>
	 */
	private array $statements = [];

	/**
	 * A file without a row has no cached EXIF.
	 *
	 * @return void
	 */
	public function testAFileWithoutARowHasNoCache(): void {
		$this->assertNull(actual: (new PhotoExifStore(db: $this->db(row: false)))->find(fileId: 41));
		$this->assertSame(expected: [41], actual: $this->bound);
	}//end testAFileWithoutARowHasNoCache()

	/**
	 * A row gives its etag and the decoded EXIF; unreadable JSON gives an empty EXIF.
	 *
	 * @return void
	 */
	public function testARowGivesItsEtagAndExif(): void {
		$store = new PhotoExifStore(db: $this->db(row: ['etag' => 'etag-1', 'exif_metadata' => '{"Make":"Canon"}']));
		$this->assertSame(expected: ['etag' => 'etag-1', 'exif' => ['Make' => 'Canon']], actual: $store->find(fileId: 41));

		$broken = new PhotoExifStore(db: $this->db(row: ['etag' => 'etag-1', 'exif_metadata' => 'not json']));
		$this->assertSame(expected: ['etag' => 'etag-1', 'exif' => []], actual: $broken->find(fileId: 41));
	}//end testARowGivesItsEtagAndExif()

	/**
	 * A save replaces the file's earlier row with one holding the etag and the EXIF as JSON.
	 *
	 * @return void
	 */
	public function testASaveReplacesTheFilesRow(): void {
		(new PhotoExifStore(db: $this->db(row: false)))->save(stamp: new PhotoExifStamp(fileId: 41, etag: 'etag-2'), exif: ['Make' => 'Canon']);

		$this->assertSame(expected: ['delete', 'insert'], actual: $this->statements);
		$this->assertSame(expected: [41, 41, 'etag-2', '{"Make":"Canon"}'], actual: array_slice($this->bound, 0, 4));
		$this->assertInstanceOf(expected: \DateTimeImmutable::class, actual: $this->bound[4]);
	}//end testASaveReplacesTheFilesRow()

	/**
	 * The rows after a file id come back with their decoded EXIF, and the page is bound to the id and the limit.
	 *
	 * @return void
	 */
	public function testRowsAfterGivesDecodedRows(): void {
		$store = new PhotoExifStore(db: $this->db(row: ['file_id' => '7', 'etag' => 'e', 'exif_metadata' => '{"Make":"Canon"}']));

		$this->assertSame(expected: [['fileId' => 7, 'exif' => ['Make' => 'Canon']]], actual: $store->rowsAfter(afterFileId: 5, limit: 200));
		$this->assertSame(expected: [5], actual: $this->bound);
	}//end testRowsAfterGivesDecodedRows()

	/**
	 * Replacing a file's EXIF is one update that binds the JSON and the file id.
	 *
	 * @return void
	 */
	public function testReplaceExifUpdatesTheRow(): void {
		(new PhotoExifStore(db: $this->db(row: false)))->replaceExif(fileId: 41, exif: ['Make' => 'Canon']);

		$this->assertSame(expected: ['update'], actual: $this->statements);
		$this->assertSame(expected: ['{"Make":"Canon"}', 41], actual: $this->bound);
	}//end testReplaceExifUpdatesTheRow()

	/**
	 * Scenario "two first views at once": the request that loses the insert race stores nothing and does not fail.
	 *
	 * @return void
	 */
	public function testALostInsertRaceIsNotAnError(): void {
		$duplicate = $this->createMock(type: Exception::class);
		$duplicate->method('getReason')->willReturn(value: Exception::REASON_UNIQUE_CONSTRAINT_VIOLATION);

		$store = new PhotoExifStore(db: $this->db(row: false, insertFails: $duplicate));
		$store->save(stamp: new PhotoExifStamp(fileId: 41, etag: 'etag-2'), exif: ['Make' => 'Canon']);

		$this->assertSame(expected: ['delete', 'insert'], actual: $this->statements);
	}//end testALostInsertRaceIsNotAnError()

	/**
	 * Any other insert failure still reaches the caller.
	 *
	 * @return void
	 */
	public function testAnotherInsertFailureIsThrown(): void {
		$failure = $this->createMock(type: Exception::class);
		$failure->method('getReason')->willReturn(value: Exception::REASON_CONNECTION_LOST);

		$this->expectException(exception: Exception::class);
		$store = new PhotoExifStore(db: $this->db(row: false, insertFails: $failure));
		$store->save(stamp: new PhotoExifStamp(fileId: 41, etag: 'etag-2'), exif: ['Make' => 'Canon']);
	}//end testAnotherInsertFailureIsThrown()

	/**
	 * A connection whose queries record their bound values and answer one row.
	 *
	 * @param array<string, mixed>|false $row         The row a select answers.
	 * @param Exception|null             $insertFails What an insert throws, if anything.
	 *
	 * @return IDBConnection
	 */
	private function db(array|false $row, ?Exception $insertFails = null): IDBConnection {
		$db = $this->createMock(type: IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(
			function () use ($row, $insertFails): IQueryBuilder {
				$expr = $this->createMock(type: IExpressionBuilder::class);
				$expr->method('eq')->willReturn('eq');
				$expr->method('gt')->willReturn('gt');
				$qb = $this->createMock(type: IQueryBuilder::class);
				foreach (['select', 'from', 'where', 'setMaxResults', 'values', 'orderBy', 'set'] as $fluent) {
					$qb->method($fluent)->willReturnSelf();
				}

				$qb->method('delete')->willReturnCallback(
					function () use ($qb): IQueryBuilder {
						$this->statements[] = 'delete';
						return $qb;
					}
				);
				$qb->method('update')->willReturnCallback(
					function () use ($qb): IQueryBuilder {
						$this->statements[] = 'update';
						return $qb;
					}
				);
				$qb->method('insert')->willReturnCallback(
					function () use ($qb): IQueryBuilder {
						$this->statements[] = 'insert';
						return $qb;
					}
				);
				$qb->method('expr')->willReturn($expr);
				$qb->method('createNamedParameter')->willReturnCallback(
					function (mixed $value): string {
						$this->bound[] = $value;
						return ':p' . count($this->bound);
					}
				);
				$result = $this->createMock(type: IResult::class);
				$result->method('fetchAll')->willReturn(($row === false) ? [] : [$row]);
				$qb->method('executeQuery')->willReturn($result);
				$qb->method('executeStatement')->willReturnCallback(
					function () use ($insertFails): int {
						if ($insertFails !== null && end(array: $this->statements) === 'insert') {
							throw $insertFails;
						}

						return 1;
					}
				);

				return $qb;
			}
		);

		return $db;
	}//end db()
}//end class
