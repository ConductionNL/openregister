<?php

/**
 * FormsAppRows: the NC Forms rows the forms link service reads, as picker rows and link-time metadata.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\FormsAppRows;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Reading the NC Forms tables for the picker and for the metadata snapshot taken when a form is linked.
 */
#[CoversClass(\OCA\OpenRegister\Service\FormsAppRows::class)]
final class FormsAppRowsTest extends TestCase {

	private IDBConnection&MockObject $db;

	private FormsAppRows $rows;

	protected function setUp(): void {
		$this->db   = $this->createMock(originalClassName: IDBConnection::class);
		$this->rows = new FormsAppRows(db: $this->db);
	}//end setUp()

	public function testAPickerRowCarriesTheFormsFieldsItsStatusAndWhetherItIsLinked(): void {
		$this->queries(results: [$this->rowsResult(rows: [], one: 4)]);
		$row = ['id' => 7, 'hash' => 'h7', 'title' => 'Intake', 'description' => 'D', 'expires' => 0, 'state' => 0];

		$picker = $this->rows->pickerRow(row: $row, linkedSet: [7 => true]);

		self::assertSame(
			expected: [
				'id' => 7,
				'hash' => 'h7',
				'title' => 'Intake',
				'description' => 'D',
				'status' => 'open',
				'expiresAt' => null,
				'submissionCount' => 4,
				'linked' => true,
			],
			actual: $picker
		);
	}//end testAPickerRowCarriesTheFormsFieldsItsStatusAndWhetherItIsLinked()

	public function testAPickerRowOfAnExpiringFormHasAnAtomExpiryAndIsNotLinkedUnlessListed(): void {
		$this->queries(results: [$this->rowsResult(rows: [], one: 0)]);
		$expires = (time() + 86400);

		$picker = $this->rows->pickerRow(row: ['id' => 3, 'expires' => $expires, 'state' => 2], linkedSet: [9 => true]);

		self::assertSame(expected: gmdate(DATE_ATOM, $expires), actual: $picker['expiresAt']);
		self::assertSame(expected: 'draft', actual: $picker['status']);
		self::assertFalse(condition: $picker['linked']);
		self::assertSame(expected: '', actual: $picker['title']);
	}//end testAPickerRowOfAnExpiringFormHasAnAtomExpiryAndIsNotLinkedUnlessListed()

	public function testTheMetadataOfARowHasNoExpiryDateWhenTheFormNeverExpires(): void {
		$metadata = $this->rows->metadata(row: ['title' => 'Intake', 'hash' => 'h1', 'state' => 1, 'expires' => 0]);

		self::assertSame(expected: ['title' => 'Intake', 'hash' => 'h1', 'status' => 'archived', 'expiresAt' => null], actual: $metadata);
	}//end testTheMetadataOfARowHasNoExpiryDateWhenTheFormNeverExpires()

	public function testTheMetadataOfAnExpiringRowHasItsExpiryAsADate(): void {
		$metadata = $this->rows->metadata(row: ['title' => 'T', 'hash' => 'h', 'state' => 0, 'expires' => 1893456000]);

		self::assertSame(expected: 1893456000, actual: $metadata['expiresAt']->getTimestamp());
		self::assertSame(expected: 'open', actual: $metadata['status']);
	}//end testTheMetadataOfAnExpiringRowHasItsExpiryAsADate()

	public function testTheOwnedFormsAreEveryRowTheQueryYields(): void {
		$first  = ['id' => 2, 'title' => 'B'];
		$second = ['id' => 1, 'title' => 'A'];
		$this->queries(results: [$this->rowsResult(rows: [$first, $second], one: null)]);

		self::assertSame(expected: [$first, $second], actual: $this->rows->ownedBy(uid: 'alice'));
	}//end testTheOwnedFormsAreEveryRowTheQueryYields()

	public function testAFailingOwnedQueryIsNotSwallowedHere(): void {
		$this->queries(results: [new RuntimeException('gone')]);

		$this->expectException(exception: RuntimeException::class);
		$this->rows->ownedBy(uid: 'alice');
	}//end testAFailingOwnedQueryIsNotSwallowedHere()

	public function testAFormRowIsFoundByIdOrIsFalse(): void {
		$this->queries(results: [$this->rowsResult(rows: [['id' => 5, 'hash' => 'h5']], one: null), $this->rowsResult(rows: [], one: null)]);

		self::assertSame(expected: ['id' => 5, 'hash' => 'h5'], actual: $this->rows->row(formId: 5));
		self::assertFalse(condition: $this->rows->row(formId: 6));
	}//end testAFormRowIsFoundByIdOrIsFalse()

	public function testAnOwnedRowIsFoundOnlyForItsOwner(): void {
		$this->queries(results: [$this->rowsResult(rows: [['id' => 5]], one: null), $this->rowsResult(rows: [], one: null)]);

		self::assertSame(expected: ['id' => 5], actual: $this->rows->ownedRow(formId: 5, uid: 'alice'));
		self::assertFalse(condition: $this->rows->ownedRow(formId: 5, uid: 'mallory'));
	}//end testAnOwnedRowIsFoundOnlyForItsOwner()

	/**
	 * Query results the db hands out, one per executeQuery() call.
	 *
	 * @param list<IResult|RuntimeException> $results The results in order.
	 *
	 * @return void
	 */
	private function queries(array $results): void {
		$expr = $this->createMock(originalClassName: IExpressionBuilder::class);
		$qb   = $this->createMock(originalClassName: IQueryBuilder::class);
		foreach (['select', 'from', 'where', 'andWhere', 'setMaxResults', 'orderBy'] as $fluent) {
			$qb->method($fluent)->willReturnSelf();
		}

		$qb->method('expr')->willReturn($expr);
		$qb->method('executeQuery')->willReturnCallback(
			static function () use (&$results): IResult {
				$next = array_shift($results);
				if ($next instanceof RuntimeException) {
					throw $next;
				}

				return $next;
			}
		);
		$this->db->method('getQueryBuilder')->willReturn($qb);
	}//end queries()

	/**
	 * A result that yields these rows from fetch() and this value from fetchOne().
	 *
	 * @param list<array<string, mixed>> $rows The rows.
	 * @param mixed                      $one  The fetchOne() value.
	 *
	 * @return IResult
	 */
	private function rowsResult(array $rows, mixed $one): IResult {
		$result = $this->createMock(originalClassName: IResult::class);
		$result->method('fetch')->willReturnCallback(
			static function () use (&$rows): array|false {
				return (array_shift($rows) ?? false);
			}
		);
		$result->method('fetchOne')->willReturn($one);
		return $result;
	}//end rowsResult()
}//end class
