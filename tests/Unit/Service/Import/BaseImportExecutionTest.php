<?php

/**
 * BaseImportExecution writes a staged base: register and schemas, each table in load order, then the links.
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

use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCA\OpenRegister\Db\ImportPreview;
use OCA\OpenRegister\Db\ImportPreviewRow;
use OCA\OpenRegister\Db\ImportPreviewRowMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ConfigurationTransferInterface;
use OCA\OpenRegister\Service\Import\BaseImportExecution;
use OCA\OpenRegister\Service\Import\BaseImportParts;
use OCA\OpenRegister\Service\Import\BaseImportPlanner;
use OCA\OpenRegister\Service\Import\BaseImportRunServices;
use OCA\OpenRegister\Service\Import\BaseImportWriters;
use OCA\OpenRegister\Service\Import\BaserowBaseReader;
use OCA\OpenRegister\Service\Import\BaseSchemaProposer;
use OCA\OpenRegister\Service\Import\BaseSetReader;
use OCA\OpenRegister\Service\Import\BaseStagedImport;
use OCA\OpenRegister\Service\Import\ImportPreviewServiceInterface;
use OCP\BackgroundJob\IJobList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Import\BaseImportExecution::class)]
#[UsesClass(\OCA\OpenRegister\Db\Configuration::class)]
#[UsesClass(\OCA\OpenRegister\Db\ImportPreview::class)]
#[UsesClass(\OCA\OpenRegister\Db\ImportPreviewRow::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseImportParts::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseImportPlanner::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseImportRunServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseImportWriters::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseSchemaProposer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseSetReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseStagedImport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaserowBaseReader::class)]
final class BaseImportExecutionTest extends TestCase {

	private const FIXTURE = __DIR__.'/../../../Fixtures/import/baserow-projecten-taken.json';

	/** @var InMemoryRunRecords The job records progress is saved on. */
	private InMemoryRunRecords $records;

	/** @var list<string> */
	private array $previewed = [];

	/** @var list<string> */
	private array $writtenSlugs = [];

	protected function setUp(): void {
		$this->records = new InMemoryRunRecords();
	}

	private function execution(): BaseImportExecution {
		$transfer = $this->createMock(ConfigurationTransferInterface::class);
		$transfer->method('importFromJson')->willReturnCallback(
			function (array $data): array {
				$this->writtenSlugs = array_keys($data['components']['schemas']);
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

		$created  = [];
		$previews = $this->createMock(ImportPreviewServiceInterface::class);
		$previews->method('createPreview')->willReturnCallback(
			function (array $params) use (&$created): ImportPreview {
				$this->previewed[] = $params['sourceName'];
				$preview = new ImportPreview();
				$preview->setId(count($this->previewed));
				$preview->setApplied(1);
				$created[$preview->getId()] = json_decode((string) file_get_contents($params['filePath']), true);
				return $preview;
			}
		);
		$previews->method('runPreview')->willReturnArgument(0);
		$previews->method('commit')->willReturnArgument(0);
		$rows = $this->createMock(ImportPreviewRowMapperInterface::class);
		$rows->method('findByPreview')->willReturnCallback(
			static function (int $previewId) use (&$created): array {
				return array_map(
					static function (array $data) use ($previewId): ImportPreviewRow {
						$row = new ImportPreviewRow();
						$row->setTargetUuid('uuid-'.$previewId.'-'.$data['sourceRowId']);
						$row->setDecision(ImportPreviewRow::DECISION_CREATE);
						$row->setPayload($data);
						return $row;
					},
					$created[$previewId]
				);
			}
		);

		$services = new BaseImportRunServices(
			records: $this->records,
			jobList: $this->createMock(IJobList::class),
			planner: new BaseImportPlanner(reader: new BaseSetReader(new BaserowBaseReader()), proposer: new BaseSchemaProposer()),
			writers: new BaseImportWriters(transfer: $transfer, configurations: $configurations, previews: $previews, rows: $rows)
		);

		return new BaseImportExecution(services: $services, parts: new BaseImportParts(services: $services));
	}

	private function staged(array $parameters): BaseStagedImport {
		$job = $this->records->open(['parameters' => ['format' => 'baserow', 'policy' => 'upsert'] + $parameters]);
		return new BaseStagedImport(job: $job, path: self::FIXTURE, user: null);
	}

	public function testTheReportNamesTheRegisterTheSchemasAndEachTableInLoadOrder(): void {
		$report = $this->execution()->import(staged: $this->staged(parameters: []));

		self::assertSame(3, $report['register']);
		self::assertSame(['Projecten' => 10, 'Taken' => 11], $report['schemas']);
		self::assertSame(['Projecten', 'Taken'], $report['order']);
		self::assertSame(['Projecten', 'Taken'], array_column($report['tables'], 'table'));
		self::assertSame(['Projecten.json', 'Taken.json'], $this->previewed);
		self::assertArrayNotHasKey('views', $report);
		self::assertArrayNotHasKey('history', $report);
	}

	public function testProgressIsSavedOnTheJobAfterEachTable(): void {
		$staged = $this->staged(parameters: []);

		$this->execution()->import(staged: $staged);

		$job = $this->records->find($staged->jobId());
		self::assertSame(2, $job['applied']);
		self::assertSame(2, $job['processed']);
		self::assertCount(2, $job['report']['tables']);
		self::assertSame(2, $this->records->saves);
	}

	public function testTheAdministratorsOverridesReachTheWrittenSchemas(): void {
		$report = $this->execution()->import(staged: $this->staged(parameters: ['overrides' => ['schemas' => ['Taken' => ['slug' => 'werk']]]]));

		self::assertSame(['projecten', 'werk'], $this->writtenSlugs);
		self::assertSame(['Projecten' => 10, 'Taken' => 11], $report['schemas']);
	}
}//end class
