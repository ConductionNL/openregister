<?php

/**
 * BaseImportPipelineTest: a staged base is written table by table with progress saved after each.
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
use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCA\OpenRegister\Db\ImportPreview;
use OCA\OpenRegister\Db\ImportPreviewRow;
use OCA\OpenRegister\Db\ImportPreviewRowMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ConfigurationTransferInterface;
use OCA\OpenRegister\Service\Import\BaseImportExtras;
use OCA\OpenRegister\Service\Import\BaseImportPipeline;
use OCA\OpenRegister\Service\Import\BaseImportPlanner;
use OCA\OpenRegister\Service\Import\BaseImportRun;
use OCA\OpenRegister\Service\Import\BaseImportRunServices;
use OCA\OpenRegister\Service\Import\BaseImportWriters;
use OCA\OpenRegister\Service\Import\BaserowBaseReader;
use OCA\OpenRegister\Service\Import\BaseSchemaProposer;
use OCA\OpenRegister\Service\Import\BaseSetReader;
use OCA\OpenRegister\Service\Import\BaseStagedImport;
use OCA\OpenRegister\Service\Import\ImportCommit;
use OCA\OpenRegister\Service\Import\ImportPreviewServiceInterface;
use OCP\BackgroundJob\IJobList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */
#[CoversClass(BaseImportPipeline::class)]
#[UsesClass(Configuration::class)]
#[UsesClass(ImportPreview::class)]
#[UsesClass(ImportPreviewRow::class)]
#[UsesClass(Register::class)]
#[UsesClass(Schema::class)]
#[UsesClass(BaseImportExtras::class)]
#[UsesClass(BaseImportPlanner::class)]
#[UsesClass(BaseImportRunServices::class)]
#[UsesClass(BaseImportWriters::class)]
#[UsesClass(BaseSchemaProposer::class)]
#[UsesClass(BaseSetReader::class)]
#[UsesClass(BaseStagedImport::class)]
#[UsesClass(BaserowBaseReader::class)]
final class BaseImportPipelineTest extends TestCase {
	private const FIXTURE = __DIR__.'/../../../Fixtures/import/baserow-projecten-taken.json';

	private InMemoryRunRecords $records;

	/**
	 * The rows each preview was created with.
	 *
	 * @var array<int, array<int, array<string, mixed>>>
	 */
	private array $created = [];

	protected function setUp(): void {
		$this->records = new InMemoryRunRecords();
		$this->created = [];
	}//end setUp()

	private function pipeline(): BaseImportPipeline {
		$transfer = $this->createMock(ConfigurationTransferInterface::class);
		$transfer->method('importFromJson')->willReturnCallback(
			static function (array $data): array {
				$register = new Register();
				$register->setId(3);
				$schemas = [];
				foreach (array_keys($data['components']['schemas']) as $index => $slug) {
					$schema = new Schema();
					$schema->setId(10 + $index);
					$schema->setSlug($slug);
					$schemas[] = $schema;
				}

				return ['registers' => [$register], 'schemas' => $schemas];
			}
		);
		$configurations = $this->createMock(ConfigurationMapperInterface::class);
		$configurations->method('createFromArray')->willReturn(new Configuration());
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

		return new BaseImportPipeline(
			new BaseImportRunServices(
				records: $this->records,
				jobList: $this->createMock(IJobList::class),
				planner: new BaseImportPlanner(reader: new BaseSetReader(new BaserowBaseReader()), proposer: new BaseSchemaProposer()),
				writers: new BaseImportWriters(transfer: $transfer, configurations: $configurations, previews: $service, rows: $rowMapper)
			),
			new BaseImportExtras(views: null, files: null, history: null)
		);
	}//end pipeline()

	public function testEveryTableIsWrittenInLoadOrderAndProgressIsSavedAfterEach(): void {
		$job    = $this->records->open(['parameters' => ['format' => 'baserow'], 'startedBy' => 'beheer', 'action' => BaseImportRun::ACTION]);
		$report = $this->pipeline()->import(staged: new BaseStagedImport(job: $job, path: self::FIXTURE, user: null));

		$this->assertSame(3, $report['register']);
		$this->assertCount(count($report['order']), array_filter($report['tables'], static fn (array $table): bool => $table['pass'] === 'rows'));
		$this->assertSame($report['order'], array_column(array_filter($report['tables'], static fn (array $table): bool => $table['pass'] === 'rows'), 'table'));
		$this->assertGreaterThanOrEqual(count($report['order']), $this->records->saves);
		$this->assertSame(5, $this->records->find($job['id'])['applied'] ?? null);
		$this->assertArrayHasKey('links', $report);
		$this->assertArrayNotHasKey('history', $report);
		$this->assertArrayNotHasKey('views', $report);
	}//end testEveryTableIsWrittenInLoadOrderAndProgressIsSavedAfterEach()
}//end class
