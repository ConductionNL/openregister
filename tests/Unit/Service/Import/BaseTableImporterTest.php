<?php

/**
 * BaseTableImporter previews and commits one table of a base and remembers the rows it created.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCA\OpenRegister\Db\ImportPreview;
use OCA\OpenRegister\Db\ImportPreviewRow;
use OCA\OpenRegister\Db\ImportPreviewRowMapperInterface;
use OCA\OpenRegister\Service\ConfigurationTransferInterface;
use OCA\OpenRegister\Service\Import\BaseImportPass;
use OCA\OpenRegister\Service\Import\BaseImportWriteMode;
use OCA\OpenRegister\Service\Import\BaseImportTarget;
use OCA\OpenRegister\Service\Import\BaseImportPlanner;
use OCA\OpenRegister\Service\Import\BaseImportRun;
use OCA\OpenRegister\Service\Import\BaseImportRunServices;
use OCA\OpenRegister\Service\Import\BaseImportWriters;
use OCA\OpenRegister\Service\Import\BaserowBaseReader;
use OCA\OpenRegister\Service\Import\BaseSchemaProposer;
use OCA\OpenRegister\Service\Import\BaseSet;
use OCA\OpenRegister\Service\Import\BaseSetReader;
use OCA\OpenRegister\Service\Import\BaseTable;
use OCA\OpenRegister\Service\Import\BaseTableImporter;
use OCA\OpenRegister\Service\Import\BaseTableStep;
use OCA\OpenRegister\Service\Import\ImportCommit;
use OCA\OpenRegister\Service\Import\ImportPreviewServiceInterface;
use OCP\BackgroundJob\IJobList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Import\BaseTableImporter::class)]
#[UsesClass(\OCA\OpenRegister\Db\ImportPreview::class)]
#[UsesClass(\OCA\OpenRegister\Db\ImportPreviewRow::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseImportPass::class)]
#[UsesClass(BaseImportTarget::class)]
#[UsesClass(BaseImportWriteMode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseImportPlanner::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseImportRunServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseImportWriters::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseSchemaProposer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseSet::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseSetReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseTable::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseTableStep::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaserowBaseReader::class)]
final class BaseTableImporterTest extends TestCase {

	/** @var list<array<string, mixed>> */
	private array $params = [];

	/** @var list<array<string, mixed>> */
	private array $written = [];

	/** @var list<ImportPreviewRow> */
	private array $rows = [];

	private function importer(): BaseTableImporter {
		$previews = $this->createMock(ImportPreviewServiceInterface::class);
		$previews->method('createPreview')->willReturnCallback(
			function (array $params): ImportPreview {
				$this->params[] = $params;
				$this->written  = json_decode((string) file_get_contents($params['filePath']), true);
				$preview = new ImportPreview();
				$preview->setId(5);
				$preview->setUuid('preview-5');
				$preview->setSourceHash('hash-5');
				$preview->setState(ImportPreview::STATE_COMMITTED);
				$preview->setToCreate(1);
				$preview->setToUpdate(1);
				$preview->setApplied(2);
				return $preview;
			}
		);
		$previews->method('runPreview')->willReturnArgument(0);
		$previews->method('commit')->willReturnCallback(
			static function (ImportPreview $preview, ImportCommit $commit): ImportPreview {
				self::assertSame('hash-5', $commit->sourceHash);
				return $preview;
			}
		);
		$rows = $this->createMock(ImportPreviewRowMapperInterface::class);
		$rows->method('findByPreview')->willReturnCallback(fn (): array => $this->rows);

		return new BaseTableImporter(
			services: new BaseImportRunServices(
				records: new InMemoryRunRecords(),
				jobList: $this->createMock(IJobList::class),
				planner: new BaseImportPlanner(reader: new BaseSetReader(new BaserowBaseReader()), proposer: new BaseSchemaProposer()),
				writers: new BaseImportWriters(
					transfer: $this->createMock(ConfigurationTransferInterface::class),
					configurations: $this->createMock(ConfigurationMapperInterface::class),
					previews: $previews,
					rows: $rows
				)
			)
		);
	}

	private static function pass(): BaseImportPass {
		return new BaseImportPass(
			set: new BaseSet(name: 'crm', source: 'baserow', tables: [new BaseTable(name: 'klanten', columns: [], rows: ['r1' => [], 'r2' => []])]),
			proposal: [],
			target: new BaseImportTarget(registerId: 3, schemaIds: ['klanten' => 10]),
			mode: new BaseImportWriteMode(policy: 'upsert', user: null)
		);
	}

	private static function row(string $rowId, string $uuid, string $decision): ImportPreviewRow {
		$row = new ImportPreviewRow();
		$row->setTargetUuid($uuid);
		$row->setDecision($decision);
		$row->setPayload([BaseImportRun::SOURCE_ID => $rowId]);
		return $row;
	}

	public function testTheTableIsPreviewedIntoItsSchemaMatchedOnTheSourceRowId(): void {
		$this->importer()->importTable(step: new BaseTableStep(pass: self::pass(), table: 'klanten', withDeferred: false));

		self::assertSame(3, $this->params[0]['register']);
		self::assertSame(10, $this->params[0]['schema']);
		self::assertSame('klanten.json', $this->params[0]['sourceName']);
		self::assertSame('upsert', $this->params[0]['policy']);
		self::assertSame([BaseImportRun::SOURCE_ID], $this->params[0]['matchKey']);
		self::assertSame([[BaseImportRun::SOURCE_ID => 'r1'], [BaseImportRun::SOURCE_ID => 'r2']], $this->written);
		self::assertFileDoesNotExist($this->params[0]['filePath']);
	}

	public function testTheOutcomeListsOnlyTheCreatedObjectsAndThePassRemembersEveryRow(): void {
		$this->rows = [
			self::row(rowId: 'r1', uuid: 'u-1', decision: ImportPreviewRow::DECISION_CREATE),
			self::row(rowId: 'r2', uuid: 'u-2', decision: ImportPreviewRow::DECISION_UPDATE),
		];
		$pass       = self::pass();

		$outcome = $this->importer()->importTable(step: new BaseTableStep(pass: $pass, table: 'klanten', withDeferred: false));

		self::assertSame('klanten', $outcome['table']);
		self::assertSame('rows', $outcome['pass']);
		self::assertSame('preview-5', $outcome['preview']);
		self::assertSame(2, $outcome['applied']);
		self::assertSame(['u-1'], $outcome['createdUuids']);
		self::assertSame('u-1', $pass->uuidOf(table: 'klanten', rowId: 'r1'));
		self::assertSame('u-2', $pass->uuidOf(table: 'klanten', rowId: 'r2'));
	}

	public function testTheLinksPassCreatesNothingAndAttachesNoFiles(): void {
		$this->rows = [self::row(rowId: 'r1', uuid: 'u-1', decision: ImportPreviewRow::DECISION_CREATE)];

		$outcome = $this->importer()->importTable(step: new BaseTableStep(pass: self::pass(), table: 'klanten', withDeferred: true));

		self::assertSame('links', $outcome['pass']);
		self::assertSame([], $outcome['createdUuids']);
		self::assertArrayNotHasKey('files', $outcome);
	}
}//end class
