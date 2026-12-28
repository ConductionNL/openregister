<?php

/**
 * Unit tests for BaseTableImport.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

use OCA\OpenRegister\Db\ImportPreview;
use OCA\OpenRegister\Db\ImportPreviewRow;
use OCA\OpenRegister\Db\ImportPreviewRowMapperInterface;
use OCA\OpenRegister\Service\Import\BaseImportPass;
use OCA\OpenRegister\Service\Import\BaseSet;
use OCA\OpenRegister\Service\Import\BaseTable;
use OCA\OpenRegister\Service\Import\BaseTableImport;
use OCA\OpenRegister\Service\Import\BaseTableStep;
use OCA\OpenRegister\Service\Import\ImportCommit;
use OCA\OpenRegister\Service\Import\ImportPreviewServiceInterface;
use PHPUnit\Framework\TestCase;

/**
 * One table of a whole-base import is previewed, committed and remembered row by row.
 *
 * @covers \OCA\OpenRegister\Service\Import\BaseTableImport
 * @uses   \OCA\OpenRegister\Service\Import\BaseImportPass
 * @uses   \OCA\OpenRegister\Service\Import\BaseSet
 * @uses   \OCA\OpenRegister\Service\Import\BaseTable
 * @uses   \OCA\OpenRegister\Service\Import\BaseTableStep
 * @uses   \OCA\OpenRegister\Service\Import\ImportCommit
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
 */
class BaseTableImportTest extends TestCase {

	/**
	 * The preview parameters the service was asked for.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $asked = [];

	/**
	 * A pass over one table `Tasks` with rows 1 and 2, written to register 3 and schema 11.
	 *
	 * @return BaseImportPass
	 */
	private static function pass(): BaseImportPass {
		$set = new BaseSet(name: 'Projects', source: 'baserow', tables: [new BaseTable(name: 'Tasks', columns: [], rows: ['1' => [], '2' => []])]);

		return new BaseImportPass(set: $set, proposal: [], registerId: 3, schemaIds: ['Tasks' => 11], policy: 'skip', user: null);
	}//end pass()

	/**
	 * The import over a preview service that commits every row and a row mapper that answers the given rows.
	 *
	 * @param list<ImportPreviewRow> $rows The committed rows.
	 *
	 * @return BaseTableImport
	 */
	private function import(array $rows): BaseTableImport {
		$previews = $this->createMock(ImportPreviewServiceInterface::class);
		$previews->method('createPreview')->willReturnCallback(
			function (array $params): ImportPreview {
				$params['rows'] = json_decode((string) file_get_contents($params['filePath']), true);
				$this->asked[]  = $params;
				$preview = new ImportPreview();
				$preview->setId(7);
				$preview->setUuid('preview-7');
				$preview->setSourceHash('hash-7');
				$preview->setState(ImportPreview::STATE_COMMITTED);
				$preview->setToCreate(1);
				$preview->setToUpdate(1);
				$preview->setApplied(2);
				return $preview;
			}
		);
		$previews->method('runPreview')->willReturnArgument(0);
		$previews->expects($this->once())->method('commit')->willReturnCallback(
			static function (ImportPreview $preview, ImportCommit $commit): ImportPreview {
				self::assertSame('hash-7', $commit->sourceHash);
				return $preview;
			}
		);
		$mapper = $this->createMock(ImportPreviewRowMapperInterface::class);
		$mapper->method('findByPreview')->with(7)->willReturn($rows);

		return new BaseTableImport(previews: $previews, rows: $mapper);
	}//end import()

	/**
	 * A committed row with a decision, its source row id and the object it became.
	 *
	 * @param string      $decision The decision.
	 * @param string      $rowId    The source row id.
	 * @param string|null $uuid     The object's uuid.
	 *
	 * @return ImportPreviewRow
	 */
	private static function row(string $decision, string $rowId, ?string $uuid): ImportPreviewRow {
		$row = new ImportPreviewRow();
		$row->setDecision($decision);
		$row->setPayload(['sourceRowId' => $rowId]);
		$row->setTargetUuid($uuid);
		return $row;
	}//end row()

	/**
	 * The rows pass previews the table's rows matched on the source row id, remembers every object,
	 * and reports only the created ones as created.
	 *
	 * @return void
	 */
	public function testTheRowsPassRemembersEveryRowAndReportsWhatItCreated(): void {
		$pass    = self::pass();
		$outcome = $this->import([self::row(ImportPreviewRow::DECISION_CREATE, '1', 'uuid-1'), self::row(ImportPreviewRow::DECISION_UPDATE, '2', 'uuid-2')])
			->import(step: new BaseTableStep(pass: $pass, table: 'Tasks', withDeferred: false));

		$this->assertSame(3, $this->asked[0]['register']);
		$this->assertSame(11, $this->asked[0]['schema']);
		$this->assertSame(['sourceRowId'], $this->asked[0]['matchKey']);
		$this->assertSame('skip', $this->asked[0]['policy']);
		$this->assertSame('Tasks.json', $this->asked[0]['sourceName']);
		$this->assertSame(['1', '2'], array_column($this->asked[0]['rows'], 'sourceRowId'));
		$this->assertFileDoesNotExist($this->asked[0]['filePath']);

		$this->assertSame('Tasks', $outcome['table']);
		$this->assertSame('rows', $outcome['pass']);
		$this->assertSame('preview-7', $outcome['preview']);
		$this->assertSame(1, $outcome['created']);
		$this->assertSame(1, $outcome['updated']);
		$this->assertSame(2, $outcome['applied']);
		$this->assertSame(['uuid-1'], $outcome['createdUuids']);
		$this->assertArrayNotHasKey('files', $outcome);
		$this->assertSame('uuid-1', $pass->uuidOf(table: 'Tasks', rowId: '1'));
		$this->assertSame('uuid-2', $pass->uuidOf(table: 'Tasks', rowId: '2'));
	}//end testTheRowsPassRemembersEveryRowAndReportsWhatItCreated()

	/**
	 * The links pass creates nothing a rollback removes, and a row without an object is not remembered.
	 *
	 * @return void
	 */
	public function testTheLinksPassReportsNothingCreated(): void {
		$pass    = self::pass();
		$outcome = $this->import([self::row(ImportPreviewRow::DECISION_CREATE, '1', 'uuid-1'), self::row(ImportPreviewRow::DECISION_CREATE, '2', null)])
			->import(step: new BaseTableStep(pass: $pass, table: 'Tasks', withDeferred: true));

		$this->assertSame('links', $outcome['pass']);
		$this->assertSame([], $outcome['createdUuids']);
		$this->assertSame('uuid-1', $pass->uuidOf(table: 'Tasks', rowId: '1'));
		$this->assertNull($pass->uuidOf(table: 'Tasks', rowId: '2'));
	}//end testTheLinksPassReportsNothingCreated()
}//end class
