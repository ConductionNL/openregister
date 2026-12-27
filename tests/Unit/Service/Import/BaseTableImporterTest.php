<?php

/**
 * BaseTableImporterTest: one table is previewed and committed and its rows remembered.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;
use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCA\OpenRegister\Db\ImportPreview;
use OCA\OpenRegister\Db\ImportPreviewRow;
use OCA\OpenRegister\Db\ImportPreviewRowMapperInterface;
use OCA\OpenRegister\Service\ConfigurationTransferInterface;
use OCA\OpenRegister\Service\Import\BaseImportPass;
use OCA\OpenRegister\Service\Import\BaseImportRun;
use OCA\OpenRegister\Service\Import\BaseImportWriters;
use OCA\OpenRegister\Service\Import\BaserowBaseReader;
use OCA\OpenRegister\Service\Import\BaseSchemaProposer;
use OCA\OpenRegister\Service\Import\BaseSetReader;
use OCA\OpenRegister\Service\Import\BaseTableImporter;
use OCA\OpenRegister\Service\Import\BaseTableStep;
use OCA\OpenRegister\Service\Import\ImportCommit;
use OCA\OpenRegister\Service\Import\ImportPreviewServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */
#[CoversClass(BaseTableImporter::class)]
#[UsesClass(ImportPreview::class)]
#[UsesClass(ImportPreviewRow::class)]
#[UsesClass(BaseImportPass::class)]
#[UsesClass(BaseImportWriters::class)]
#[UsesClass(BaseSchemaProposer::class)]
#[UsesClass(BaseSetReader::class)]
#[UsesClass(BaseTableStep::class)]
#[UsesClass(BaserowBaseReader::class)]
final class BaseTableImporterTest extends TestCase {
	private const FIXTURE = __DIR__.'/../../../Fixtures/import/baserow-projecten-taken.json';

	/**
	 * The rows each preview was created with.
	 *
	 * @var array<int, array<int, array<string, mixed>>>
	 */
	private array $created = [];

	private function importer(): BaseTableImporter {
		$service = $this->createMock(ImportPreviewServiceInterface::class);
		$service->method('createPreview')->willReturnCallback(
			function (array $params): ImportPreview {
				$rows = json_decode((string) file_get_contents($params['filePath']), true);
				$id   = count($this->created) + 1;
				$this->created[$id] = $rows;
				$preview = new ImportPreview();
				$preview->setId($id);
				$preview->setUuid('preview-'.$id);
				$preview->setSourceHash('hash-'.$id);
				$preview->setState(ImportPreview::STATE_COMMITTED);
				$preview->setToCreate(count($rows));
				$preview->setApplied(count($rows));
				return $preview;
			}
		);
		$service->method('runPreview')->willReturnArgument(0);
		$service->method('commit')->willReturnCallback(
			static fn (ImportPreview $preview, ImportCommit $commit): ImportPreview => $preview
		);
		$rowMapper = $this->createMock(ImportPreviewRowMapperInterface::class);
		$rowMapper->method('findByPreview')->willReturnCallback(
			function (int $previewId): array {
				$rows = [];
				foreach ($this->created[$previewId] as $data) {
					$row = new ImportPreviewRow();
					$row->setTargetUuid('uuid-'.$previewId.'-'.$data[BaseImportRun::SOURCE_ID]);
					$row->setDecision(ImportPreviewRow::DECISION_CREATE);
					$row->setPayload($data);
					$rows[] = $row;
				}

				return $rows;
			}
		);

		return new BaseTableImporter(
			writers: new BaseImportWriters(
				transfer: $this->createMock(ConfigurationTransferInterface::class),
				configurations: $this->createMock(ConfigurationMapperInterface::class),
				previews: $service,
				rows: $rowMapper
			),
			files: null
		);
	}//end importer()

	private function pass(): BaseImportPass {
		$set      = (new BaseSetReader(new BaserowBaseReader()))->read(format: 'baserow', filePath: self::FIXTURE);
		$proposal = (new BaseSchemaProposer())->propose(set: $set);
		$ids      = [];
		foreach (array_keys($proposal['schemas']) as $index => $table) {
			$ids[$table] = 10 + $index;
		}

		return new BaseImportPass(set: $set, proposal: $proposal, registerId: 3, schemaIds: $ids, policy: 'upsert', user: null);
	}//end pass()

	public function testARowsPassPreviewsTheTableAndRemembersWhatEachRowBecame(): void {
		$pass  = $this->pass();
		$table = array_key_first($pass->schemaIds);
		$out   = $this->importer()->importTable(step: new BaseTableStep(pass: $pass, table: $table, withDeferred: false));

		$this->assertSame($table, $out['table']);
		$this->assertSame('rows', $out['pass']);
		$this->assertSame(ImportPreview::STATE_COMMITTED, $out['state']);
		$this->assertNotEmpty($out['createdUuids']);
		$this->assertSame(count($out['createdUuids']), $out['applied']);
		$firstRow = (string) array_key_first($pass->set->table(name: $table)->rows);
		$this->assertSame('uuid-1-'.$firstRow, $pass->uuidOf(table: $table, rowId: $firstRow));
	}//end testARowsPassPreviewsTheTableAndRemembersWhatEachRowBecame()

	public function testALinksPassReportsLinksAndCountsNothingForARollbackNorAttachesFiles(): void {
		$pass  = $this->pass();
		$table = array_key_first($pass->schemaIds);
		$out   = $this->importer()->importTable(step: new BaseTableStep(pass: $pass, table: $table, withDeferred: true));

		$this->assertSame('links', $out['pass']);
		$this->assertSame([], $out['createdUuids']);
		$this->assertArrayNotHasKey('files', $out);
	}//end testALinksPassReportsLinksAndCountsNothingForARollbackNorAttachesFiles()

	public function testATableWithoutAttachmentsReportsNoFileEntries(): void {
		$pass  = $this->pass();
		$table = array_key_first($pass->schemaIds);
		$out   = $this->importer()->importTable(step: new BaseTableStep(pass: $pass, table: $table, withDeferred: false));

		$this->assertArrayNotHasKey('filesSkipped', $out);
	}//end testATableWithoutAttachmentsReportsNoFileEntries()
}//end class
