<?php

/**
 * ImportProvenanceLedger over a fluent query-builder double: lookups, the
 * first-write-wins insert, the unique-violation race and the row remember path.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-migration-record-is-matched-on-its-provenance
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ImportPreview;
use OCA\OpenRegister\Db\ImportPreviewRow;
use OCA\OpenRegister\Service\Import\ImportProvenanceLedger;
use OCA\OpenRegister\Service\Import\Provenance;
use OCP\DB\Exception as DbException;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The provenance ledger.
 */
#[CoversClass(\OCA\OpenRegister\Service\Import\ImportProvenanceLedger::class)]
#[CoversClass(\OCA\OpenRegister\Service\Import\Provenance::class)]
#[UsesClass(\OCA\OpenRegister\Db\ImportPreview::class)]
#[UsesClass(\OCA\OpenRegister\Db\ImportPreviewRow::class)]
class ImportProvenanceLedgerTest extends TestCase {

	/**
	 * The query builder double.
	 *
	 * @var IQueryBuilder&MockObject
	 */
	private IQueryBuilder&MockObject $qb;

	/**
	 * The database double.
	 *
	 * @var IDBConnection&MockObject
	 */
	private IDBConnection&MockObject $db;

	/**
	 * Values passed to the insert.
	 *
	 * @var array<string, mixed>
	 */
	private array $inserted = [];

	/**
	 * Named parameters created, in order.
	 *
	 * @var array<int, mixed>
	 */
	private array $params = [];

	/**
	 * Build the fluent query-builder double.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->db = $this->createMock(IDBConnection::class);
		$this->qb = $this->createMock(IQueryBuilder::class);
		foreach (['select', 'from', 'where', 'andWhere', 'setMaxResults', 'insert'] as $fluent) {
			$this->qb->method($fluent)->willReturn($this->qb);
		}

		$this->qb->method('values')->willReturnCallback(function (array $values): IQueryBuilder {
			$this->inserted = $values;
			return $this->qb;
		});
		$this->qb->method('createNamedParameter')->willReturnCallback(function (mixed $v): string {
			$this->params[] = $v;
			return ':p'.count($this->params);
		});
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturn('eq');
		$this->qb->method('expr')->willReturn($expr);
		$this->db->method('getQueryBuilder')->willReturn($this->qb);
	}//end setUp()

	/**
	 * Make the lookup answer this value.
	 *
	 * @param mixed $one The fetchOne answer.
	 *
	 * @return void
	 */
	private function lookupAnswers(mixed $one): void {
		$result = $this->createMock(IResult::class);
		$result->method('fetchOne')->willReturn($one);
		$result->expects($this->atLeastOnce())->method('closeCursor');
		$this->qb->method('executeQuery')->willReturn($result);
	}//end lookupAnswers()

	/**
	 * A preview naming register 3 and schema 4.
	 *
	 * @return ImportPreview The preview.
	 */
	private function preview(): ImportPreview {
		$preview = new ImportPreview();
		$preview->setRegisterId(3);
		$preview->setSchemaId(4);

		return $preview;
	}//end preview()

	/**
	 * A known record answers its object uuid.
	 *
	 * @return void
	 */
	public function testObjectOfAnswersTheStoredUuid(): void {
		$this->lookupAnswers('uuid-1');

		$ledger = new ImportProvenanceLedger($this->db);
		$this->assertSame('uuid-1', $ledger->objectOf(registerId: 3, schemaId: 4, provenance: new Provenance('airtable', 'rec1', true)));
		$this->assertSame([3, 4, 'airtable', 'rec1'], $this->params);
	}//end testObjectOfAnswersTheStoredUuid()

	/**
	 * An unknown record, or an empty uuid, answers null.
	 *
	 * @return void
	 */
	public function testObjectOfAnswersNullForNoOrEmptyRow(): void {
		$result = $this->createMock(IResult::class);
		$result->method('fetchOne')->willReturnOnConsecutiveCalls(false, '');
		$this->qb->method('executeQuery')->willReturn($result);

		$ledger = new ImportProvenanceLedger($this->db);
		$this->assertNull($ledger->objectOf(registerId: 3, schemaId: 4, provenance: new Provenance('a', 'b', true)));
		$this->assertNull($ledger->objectOf(registerId: 3, schemaId: 4, provenance: new Provenance('a', 'b', true)));
	}//end testObjectOfAnswersNullForNoOrEmptyRow()

	/**
	 * A record already remembered is left alone.
	 *
	 * @return void
	 */
	public function testRecordLeavesAKnownRecordAlone(): void {
		$this->lookupAnswers('uuid-1');
		$this->qb->expects($this->never())->method('executeStatement');

		$ledger = new ImportProvenanceLedger($this->db);
		$this->assertFalse($ledger->record(registerId: 3, schemaId: 4, provenance: new Provenance('a', 'b', true), objectUuid: 'uuid-2'));
	}//end testRecordLeavesAKnownRecordAlone()

	/**
	 * A new record inserts one row with every column.
	 *
	 * @return void
	 */
	public function testRecordInsertsANewRow(): void {
		$this->lookupAnswers(false);
		$this->qb->expects($this->once())->method('executeStatement')->willReturn(1);

		$ledger = new ImportProvenanceLedger($this->db);
		$this->assertTrue($ledger->record(registerId: 3, schemaId: 4, provenance: new Provenance('a', 'b', true), objectUuid: 'uuid-2'));
		$this->assertSame(['register_id', 'schema_id', 'provider', 'source_identifier', 'object_uuid', 'created'], array_keys($this->inserted));
		$this->assertContains('uuid-2', $this->params);
	}//end testRecordInsertsANewRow()

	/**
	 * A concurrent writer winning the unique index is not an error.
	 *
	 * @return void
	 */
	public function testRecordReturnsFalseWhenAConcurrentWriteWon(): void {
		$this->lookupAnswers(false);
		$violation = $this->createMock(DbException::class);
		$violation->method('getReason')->willReturn(DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION);
		$this->qb->method('executeStatement')->willThrowException($violation);

		$ledger = new ImportProvenanceLedger($this->db);
		$this->assertFalse($ledger->record(registerId: 3, schemaId: 4, provenance: new Provenance('a', 'b', true), objectUuid: 'uuid-2'));
	}//end testRecordReturnsFalseWhenAConcurrentWriteWon()

	/**
	 * Any other database failure propagates.
	 *
	 * @return void
	 */
	public function testRecordRethrowsOtherDatabaseFailures(): void {
		$this->lookupAnswers(false);
		$other = $this->createMock(DbException::class);
		$other->method('getReason')->willReturn(DbException::REASON_CONNECTION_LOST);
		$this->qb->method('executeStatement')->willThrowException($other);

		$ledger = new ImportProvenanceLedger($this->db);
		$this->expectException(DbException::class);
		$ledger->record(registerId: 3, schemaId: 4, provenance: new Provenance('a', 'b', true), objectUuid: 'uuid-2');
	}//end testRecordRethrowsOtherDatabaseFailures()

	/**
	 * Candidates: null without provenance, none when unknown, the uuid when known.
	 *
	 * @return void
	 */
	public function testCandidatesFor(): void {
		$result = $this->createMock(IResult::class);
		$result->method('fetchOne')->willReturnOnConsecutiveCalls(false, 'uuid-9');
		$this->qb->method('executeQuery')->willReturn($result);

		$ledger = new ImportProvenanceLedger($this->db);
		$this->assertNull($ledger->candidatesFor($this->preview(), null));
		$this->assertSame([], $ledger->candidatesFor($this->preview(), new Provenance('a', 'b', true)));
		$this->assertSame(['uuid-9'], $ledger->candidatesFor($this->preview(), new Provenance('a', 'b', true)));
		$this->assertSame([3, 4, 'a', 'b', 3, 4, 'a', 'b'], $this->params);
	}//end testCandidatesFor()

	/**
	 * A row without provenance, an unmatchable one, or one without a uuid is not remembered.
	 *
	 * @return void
	 */
	public function testRememberSkipsRowsThatCannotBeMatched(): void {
		$this->db->expects($this->never())->method('getQueryBuilder');
		$ledger = new ImportProvenanceLedger($this->db);

		$plain = new ImportPreviewRow();
		$plain->setSource(['name' => 'x']);
		$plain->setTargetUuid('u');
		$ledger->remember($this->preview(), $plain);

		$unmatchable = new ImportPreviewRow();
		$unmatchable->setSource([Provenance::ROW_KEY => ['provider' => 'a', 'sourceIdentifier' => 'b', 'matchable' => false]]);
		$unmatchable->setTargetUuid('u');
		$ledger->remember($this->preview(), $unmatchable);

		$noUuid = new ImportPreviewRow();
		$noUuid->setSource([Provenance::ROW_KEY => ['provider' => 'a', 'sourceIdentifier' => 'b']]);
		$ledger->remember($this->preview(), $noUuid);

		$noSource = new ImportPreviewRow();
		$ledger->remember($this->preview(), $noSource);
		$this->assertSame([], $this->params);
	}//end testRememberSkipsRowsThatCannotBeMatched()

	/**
	 * A matchable written row is recorded under the preview's register and schema.
	 *
	 * @return void
	 */
	public function testRememberRecordsAMatchableRow(): void {
		$this->lookupAnswers(false);
		$this->qb->expects($this->once())->method('executeStatement')->willReturn(1);

		$row = new ImportPreviewRow();
		$row->setSource(['name' => 'x', Provenance::ROW_KEY => ['provider' => 'nocodb', 'sourceIdentifier' => 'r7']]);
		$row->setTargetUuid('uuid-7');

		(new ImportProvenanceLedger($this->db))->remember($this->preview(), $row);
		$this->assertSame([3, 4, 'nocodb', 'r7', 3, 4, 'nocodb', 'r7', 'uuid-7'], array_slice($this->params, 0, 9));
	}//end testRememberRecordsAMatchableRow()

	/**
	 * A provenance block with a non-scalar or blank provider or identifier is no provenance.
	 *
	 * @return void
	 */
	public function testFromArrayRefusesNonScalarAndBlankIdentities(): void {
		$this->assertNull(Provenance::fromArray(['provider' => ['x'], 'sourceIdentifier' => 'b']));
		$this->assertNull(Provenance::fromArray(['provider' => 'a']));
		$this->assertNull(Provenance::fromArray(['provider' => '  ', 'sourceIdentifier' => 'b']));
		$this->assertNull(Provenance::fromArray(['provider' => 'a', 'sourceIdentifier' => str_repeat('x', 256)]));
		$this->assertNotNull(Provenance::fromArray(['provider' => 'a', 'sourceIdentifier' => 'b']));
	}//end testFromArrayRefusesNonScalarAndBlankIdentities()

	/**
	 * The provider may be 64 bytes and the identifier 255; both are trimmed, and one byte more is refused.
	 *
	 * @return void
	 */
	public function testFromArrayTrimsAndBoundsBothParts(): void {
		$this->assertNull(Provenance::fromArray(['provider' => str_repeat('p', 65), 'sourceIdentifier' => 'b']));

		$block = ['provider' => ' '.str_repeat('p', 64).' ', 'sourceIdentifier' => ' '.str_repeat('x', 255).' ', 'matchable' => false];
		$read  = Provenance::fromArray($block);
		$this->assertNotNull($read);
		$this->assertSame(str_repeat('p', 64), $read->provider);
		$this->assertSame(str_repeat('x', 255), $read->sourceIdentifier);
		$this->assertFalse($read->matchable);
		$this->assertSame('7', Provenance::fromArray(['provider' => 'a', 'sourceIdentifier' => 7])?->sourceIdentifier);
	}//end testFromArrayTrimsAndBoundsBothParts()
}//end class
