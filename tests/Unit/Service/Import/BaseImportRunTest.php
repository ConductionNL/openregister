<?php

/**
 * BaseImportRun writes a confirmed base: register, schemas, then each table in order.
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

use InvalidArgumentException;
use OCA\OpenRegister\BackgroundJob\ConfigurationJobHandlesInterface;
use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCA\OpenRegister\Db\ImportPreview;
use OCA\OpenRegister\Db\ImportPreviewRow;
use OCA\OpenRegister\Db\ImportPreviewRowMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\RunRecordsInterface;
use OCA\OpenRegister\Service\ConfigurationTransferInterface;
use OCA\OpenRegister\Service\Import\BaseImportPlanner;
use OCA\OpenRegister\Service\Import\BaseImportOptions;
use OCA\OpenRegister\Service\Import\BaseImportRun;
use OCA\OpenRegister\Service\Import\BaseImportRunServices;
use OCA\OpenRegister\Service\Import\BaseImportUpload;
use OCA\OpenRegister\Service\Import\BaseImportWriters;
use OCA\OpenRegister\Service\Import\BaserowBaseReader;
use OCA\OpenRegister\Service\Import\BaseSchemaProposer;
use OCA\OpenRegister\Service\Import\BaseSetReader;
use OCA\OpenRegister\Service\Import\ImportCommit;
use OCA\OpenRegister\Service\Import\ImportPreviewServiceInterface;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use OCP\BackgroundJob\IJobList;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * An exported base becomes a register (REQ-IPC-006).
 */
final class BaseImportRunTest extends TestCase {

	private const FIXTURE = __DIR__.'/../../../Fixtures/import/baserow-projecten-taken.json';

	private InMemoryRunRecords $records;

	/** @var array<string, mixed>|null */
	private ?array $document = null;

	/** @var list<array{params: array<string, mixed>, rows: list<array<string, mixed>>}> */
	private array $previews = [];

	/** @var list<array{0: string, 1: array<string, mixed>}> */
	private array $queued = [];

	private bool $transferFails = false;

	/**
	 * What the transfer answers instead of the register and schemas it wrote, when set.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $transferAnswer = null;

	protected function setUp(): void {
		$this->records = new InMemoryRunRecords();
	}

	private function baseRun(
		?\OCA\OpenRegister\Service\Import\BaseImportViews $views=null,
		?\OCA\OpenRegister\Service\Import\BaseImportFiles $files=null,
		?\OCA\OpenRegister\Service\Import\BaseImportHistory $history=null
	): BaseImportRun {
		$jobList = $this->createMock(IJobList::class);
		$jobList->method('add')->willReturnCallback(
			function (string $job, array $argument): void {
				$this->queued[] = [$job, $argument];
			}
		);

		$transfer = $this->createMock(ConfigurationTransferInterface::class);
		$transfer->method('importFromJson')->willReturnCallback(
			function (array $data): array {
				if ($this->transferFails === true) {
					throw new RuntimeException('slug taken');
				}

				$this->document = $data;
				if ($this->transferAnswer !== null) {
					return $this->transferAnswer;
				}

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

		$created = [];
		$service = $this->createMock(ImportPreviewServiceInterface::class);
		$service->method('createPreview')->willReturnCallback(
			function (array $params) use (&$created): ImportPreview {
				$rows = json_decode((string) file_get_contents($params['filePath']), true);
				$this->previews[] = ['params' => $params, 'rows' => $rows];
				$preview = new ImportPreview();
				$preview->setId(count($this->previews));
				$preview->setUuid('preview-'.count($this->previews));
				$preview->setSourceHash('hash-'.count($this->previews));
				$preview->setState(ImportPreview::STATE_COMMITTED);
				$preview->setToCreate(count($rows));
				$preview->setApplied(count($rows));
				$created[$preview->getId()] = $rows;
				return $preview;
			}
		);
		$service->method('runPreview')->willReturnArgument(0);
		$service->method('commit')->willReturnCallback(
			static function (ImportPreview $preview, ImportCommit $commit): ImportPreview {
				self::assertSame($preview->getSourceHash(), $commit->sourceHash);
				return $preview;
			}
		);

		$rowMapper = $this->createMock(ImportPreviewRowMapperInterface::class);
		$rowMapper->method('findByPreview')->willReturnCallback(
			static function (int $previewId) use (&$created): array {
				$rows = [];
				foreach ($created[$previewId] as $data) {
					$row = new ImportPreviewRow();
					$row->setTargetUuid('uuid-'.$previewId.'-'.$data['sourceRowId']);
					$row->setDecision(ImportPreviewRow::DECISION_CREATE);
					$row->setPayload($data);
					$rows[] = $row;
				}

				return $rows;
			}
		);

		return new BaseImportRun(
			new BaseImportRunServices(
				records: $this->records,
				jobList: $jobList,
				planner: new BaseImportPlanner(reader: new BaseSetReader(new BaserowBaseReader()), proposer: new BaseSchemaProposer()),
				writers: new BaseImportWriters(transfer: $transfer, configurations: $configurations, previews: $service, rows: $rowMapper)
			),
			new \OCA\OpenRegister\Service\Import\BaseImportExtras(views: $views, files: $files, history: $history)
		);
	}

	private function queueAndRun(array $overrides=[], ?string $policy=null): array {
		$upload = (string) tempnam(sys_get_temp_dir(), 'upload');
		copy(self::FIXTURE, $upload);
		$run = $this->baseRun();
		$job = $run->queue(new BaseImportUpload(uid: 'beheer', format: 'baserow', filePath: $upload), new BaseImportOptions(overrides: $overrides, policy: $policy, trial: false, views: false));
		unlink($upload);

		return $run->run($run->runnable($job['id']), null);
	}

	public function testConfirmingQueuesOneBulkJobOnTheRunner(): void {
		$upload = (string) tempnam(sys_get_temp_dir(), 'upload');
		copy(self::FIXTURE, $upload);

		$job = $this->baseRun()->queue(new BaseImportUpload(uid: 'beheer', format: 'baserow', filePath: $upload), new BaseImportOptions(overrides: [], policy: null, trial: false, views: false));
		unlink($upload);
		@unlink($job['selection']['path']);

		$this->assertSame(BaseImportRun::ACTION, $job['action']);
		$this->assertSame(RunRecordsInterface::STATE_RUNNING, $job['state']);
		$this->assertSame('upsert', $job['parameters']['policy']);
		$this->assertSame(5, $job['total']);
		$this->assertSame(
			[[ConfigurationJobHandlesInterface::IMPORT_PREVIEW_RUNNER, ['phase' => 'base', 'job_id' => $job['id']]]],
			$this->queued
		);
	}

	public function testATrialImportCountsAndWritesAtMostTheTrialRowsPerTable(): void {
		$upload = (string) tempnam(sys_get_temp_dir(), 'upload');
		copy(self::FIXTURE, $upload);
		$run = $this->baseRun();
		$job = $run->queue(new BaseImportUpload(uid: 'beheer', format: 'baserow', filePath: $upload), new BaseImportOptions(overrides: [], policy: null, trial: true, views: false));
		unlink($upload);

		$this->assertTrue($job['parameters']['trial']);
		$this->assertSame(5, $job['total']);

		$done = $run->run($run->runnable($job['id']), null);

		$this->assertSame(RunRecordsInterface::STATE_COMPLETED, $done['state']);
		$this->assertSame([2, 3], array_map(static fn (array $p): int => count($p['rows']), $this->previews));
	}

	public function testTheBaseViewsBecomeSavedViewsWhenAsked(): void {
		$views = $this->createMock(\OCA\OpenRegister\Service\Import\BaseImportViews::class);
		$views->expects($this->once())->method('save')
			->with(
				$this->callback(static fn ($set): bool => $set->table('Taken')->views === ['Alle taken', 'Per status']),
				3,
				['Projecten' => 10, 'Taken' => 11],
				'beheer'
			)
			->willReturn(['saved' => 2, 'failed' => 0, 'ids' => [41, 42]]);
		$upload = (string) tempnam(sys_get_temp_dir(), 'upload');
		copy(self::FIXTURE, $upload);
		$run = $this->baseRun(views: $views);
		$job = $run->queue(new BaseImportUpload(uid: 'beheer', format: 'baserow', filePath: $upload), new BaseImportOptions(overrides: [], policy: null, trial: false, views: true));
		unlink($upload);

		$this->assertTrue($job['parameters']['views']);
		$done = $run->run($run->runnable($job['id']), null);

		$this->assertSame(['saved' => 2, 'failed' => 0, 'ids' => [41, 42]], $done['report']['views']);
	}

	public function testNoViewsAreSavedUnlessAsked(): void {
		$views = $this->createMock(\OCA\OpenRegister\Service\Import\BaseImportViews::class);
		$views->expects($this->never())->method('save');
		$upload = (string) tempnam(sys_get_temp_dir(), 'upload');
		copy(self::FIXTURE, $upload);
		$run = $this->baseRun(views: $views);
		$job = $run->queue(new BaseImportUpload(uid: 'beheer', format: 'baserow', filePath: $upload), new BaseImportOptions(overrides: [], policy: null, trial: false, views: false));
		unlink($upload);

		$done = $run->run($run->runnable($job['id']), null);

		$this->assertArrayNotHasKey('views', $done['report']);
	}

	public function testAFullImportIsNoTrial(): void {
		$upload = (string) tempnam(sys_get_temp_dir(), 'upload');
		copy(self::FIXTURE, $upload);
		$job = $this->baseRun()->queue(new BaseImportUpload(uid: 'beheer', format: 'baserow', filePath: $upload), new BaseImportOptions(overrides: [], policy: null, trial: false, views: false));
		unlink($upload);
		@unlink($job['selection']['path']);

		$this->assertFalse($job['parameters']['trial']);
	}

	public function testAnExportThatCannotBeStagedIsRefusedBeforeAnythingIsQueued(): void {
		$upload = (string) tempnam(sys_get_temp_dir(), 'upload');
		copy(self::FIXTURE, $upload);
		FunctionShadow::override(
			'copy',
			static fn (array $args, callable $real): bool => $args[0] === $upload ? false : $real(...$args)
		);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The base export could not be staged for the import.');
		try {
			$this->baseRun()->queue(new BaseImportUpload(uid: 'beheer', format: 'baserow', filePath: $upload), new BaseImportOptions(overrides: [], policy: null, trial: false, views: false));
		} finally {
			FunctionShadow::reset();
			unlink($upload);
			$this->assertSame([], $this->queued);
			$this->assertSame([], $this->records->records);
		}
	}

	public function testAnUnreadableBaseIsRefusedBeforeAnythingIsQueued(): void {
		$this->expectException(InvalidArgumentException::class);
		try {
			$this->baseRun()->queue(new BaseImportUpload(uid: 'beheer', format: 'grist', filePath: self::FIXTURE), new BaseImportOptions(overrides: [], policy: null, trial: false, views: false));
		} finally {
			$this->assertSame([], $this->queued);
			$this->assertSame([], $this->records->records);
		}
	}

	public function testTheRegisterAndSchemasAreWrittenWithTheRelationAndASourceRowId(): void {
		$done = $this->queueAndRun();

		$this->assertSame(RunRecordsInterface::STATE_COMPLETED, $done['state']);
		$this->assertSame(['projecten', 'taken'], $this->document['components']['registers']['projectbeheer']['schemas']);
		$taken = $this->document['components']['schemas']['taken']['properties'];
		$this->assertSame('projecten', $taken['project']['$ref']);
		$this->assertSame('string', $taken[BaseImportRun::SOURCE_ID]['type']);
		$this->assertSame(3, $done['report']['register']);
		$this->assertSame(['Projecten' => 10, 'Taken' => 11], $done['report']['schemas']);
	}

	/**
	 * Each table is previewed in load order; every task points at its imported project, and the task whose project is
	 * not in the export is imported without the link.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#scenario-a-link-to-a-row-that-was-not-exported
	 *
	 * @return void
	 */
	public function testEachTableIsPreviewedInOrderAndEveryTaskPointsAtItsProject(): void {
		$done = $this->queueAndRun();

		$this->assertSame(['Projecten.json', 'Taken.json'], array_map(static fn (array $p): string => $p['params']['sourceName'], $this->previews));
		$this->assertSame([3, 10, 'upsert', ['sourceRowId']], [$this->previews[0]['params']['register'], $this->previews[0]['params']['schema'], $this->previews[0]['params']['policy'], $this->previews[0]['params']['matchKey']]);

		$tasks = $this->previews[1]['rows'];
		$this->assertSame('uuid-1-1', $tasks[0]['project']);
		$this->assertSame('uuid-1-2', $tasks[1]['project']);
		$this->assertNull($tasks[2]['project']);
		$this->assertSame(['rows', 'rows'], array_column($done['report']['tables'], 'pass'));
		$this->assertFileDoesNotExist($this->previews[0]['params']['filePath']);
	}

	public function testTheReportRecordsWhatWasCreatedAndWhenTheImportFinished(): void {
		$done = $this->queueAndRun();

		$this->assertSame(['uuid-1-1', 'uuid-1-2'], $done['report']['tables'][0]['createdUuids']);
		$this->assertSame(['uuid-2-1', 'uuid-2-2', 'uuid-2-3'], $done['report']['tables'][1]['createdUuids']);
		$this->assertNotFalse(\DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, $done['report']['finishedAt']));
	}

	/**
	 * The report names the task and the project row the export does not hold.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#scenario-a-link-to-a-row-that-was-not-exported
	 *
	 * @return void
	 */
	public function testALinkToARowOutsideTheExportIsNamedInTheOutcome(): void {
		$done = $this->queueAndRun();

		$this->assertCount(1, $done['report']['links']);
		$this->assertSame(['Taken', '3', '99'], [$done['report']['links'][0]['table'], $done['report']['links'][0]['row'], $done['report']['links'][0]['missing']]);
	}

	public function testTheAdministratorsChangesToTheProposalAreWritten(): void {
		$this->queueAndRun(['register' => ['title' => 'Projecten 2026'], 'schemas' => ['Projecten' => ['slug' => 'project']]], 'create-only');

		$this->assertSame('Projecten 2026', $this->document['components']['registers']['projectbeheer']['title']);
		$this->assertArrayHasKey('project', $this->document['components']['schemas']);
		$this->assertSame('project', $this->document['components']['schemas']['taken']['properties']['project']['$ref']);
		$this->assertSame('create-only', $this->previews[0]['params']['policy']);
	}

	public function testAFailedImportFailsTheJobAndRemovesTheStagedFile(): void {
		$this->transferFails = true;
		$upload = (string) tempnam(sys_get_temp_dir(), 'upload');
		copy(self::FIXTURE, $upload);
		$run = $this->baseRun();
		$job = $run->queue(new BaseImportUpload(uid: 'beheer', format: 'baserow', filePath: $upload), new BaseImportOptions(overrides: [], policy: null, trial: false, views: false));
		unlink($upload);

		$done = $run->run($job, null);

		$this->assertSame(RunRecordsInterface::STATE_FAILED, $done['state']);
		$this->assertSame('slug taken', $done['report']['error']);
		$this->assertFileDoesNotExist($job['selection']['path']);
		$this->assertSame([], $this->previews);
		$this->assertNull($run->runnable($job['id']));
	}

	public function testARunWhoseStagedExportIsGoneFails(): void {
		$run = $this->baseRun();
		$job = $this->records->open(['action' => BaseImportRun::ACTION, 'state' => RunRecordsInterface::STATE_RUNNING, 'selection' => ['path' => '/tmp/not-a-staged-export.json']]);

		$done = $run->run($job, null);

		$this->assertSame(RunRecordsInterface::STATE_FAILED, $done['state']);
		$this->assertSame('The staged base export is gone.', $done['report']['error']);
		$this->assertNull($this->document);
	}

	public function testARegisterTheTransferDidNotCreateFailsTheImport(): void {
		$this->transferAnswer = ['registers' => [], 'schemas' => []];

		$done = $this->queueAndRun();

		$this->assertSame(RunRecordsInterface::STATE_FAILED, $done['state']);
		$this->assertSame('The register "projectbeheer" could not be created.', $done['report']['error']);
		$this->assertSame([], $this->previews);
	}

	public function testASchemaTheTransferDidNotCreateFailsTheImport(): void {
		$register = new Register();
		$register->setId(3);
		$this->transferAnswer = ['registers' => [$register], 'schemas' => []];

		$done = $this->queueAndRun();

		$this->assertSame(RunRecordsInterface::STATE_FAILED, $done['state']);
		$this->assertStringStartsWith('The schema "', $done['report']['error']);
		$this->assertStringEndsWith('could not be created.', $done['report']['error']);
	}

	public function testARenamedSchemaKeepsTheListReferencesToIt(): void {
		$base = json_decode((string) file_get_contents(self::FIXTURE), true);
		$base[0]['tables'][1]['fields'][1]['link_row_multiple_relationships'] = true;
		$upload = (string) tempnam(sys_get_temp_dir(), 'upload');
		file_put_contents($upload, json_encode($base));
		$run = $this->baseRun();
		$job = $run->queue(new BaseImportUpload(uid: 'beheer', format: 'baserow', filePath: $upload), new BaseImportOptions(overrides: ['schemas' => ['Projecten' => ['slug' => 'project']]], policy: null, trial: false, views: false));
		unlink($upload);

		$run->run($job, null);

		$this->assertSame('project', $this->document['components']['schemas']['taken']['properties']['project']['items']['$ref']);
	}

	public function testASelfLinkIsWrittenByASecondPass(): void {
		$base = json_decode((string) file_get_contents(self::FIXTURE), true);
		$base[0]['tables'][0]['fields'][] = ['id' => 103, 'type' => 'link_row', 'name' => 'Hoofdproject', 'primary' => false, 'link_row_table_id' => 10, 'link_row_multiple_relationships' => false];
		$base[0]['tables'][0]['rows'][1]['field_103'] = [1];
		$upload = (string) tempnam(sys_get_temp_dir(), 'upload');
		file_put_contents($upload, json_encode($base));
		$run = $this->baseRun();
		$job = $run->queue(new BaseImportUpload(uid: 'beheer', format: 'baserow', filePath: $upload), new BaseImportOptions(overrides: [], policy: null, trial: false, views: false));
		unlink($upload);

		$done = $run->run($job, null);

		$this->assertSame(['rows', 'rows', 'links'], array_column($done['report']['tables'], 'pass'));
		$this->assertArrayNotHasKey('hoofdproject', $this->previews[0]['rows'][1]);
		$this->assertSame('Projecten.json', $this->previews[2]['params']['sourceName']);
		$this->assertSame('uuid-1-1', $this->previews[2]['rows'][1]['hoofdproject']);
	}

	/**
	 * The attachments of the created rows go to the file writer, the object keeps the file names, and the report counts
	 * the files stored and the attachments skipped as too large.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#scenario-attachments-in-a-base-become-files-on-the-imported-objects
	 *
	 * @return void
	 */
	public function testTheAttachmentsOfTheCreatedRowsBecomeFilesAndTheReportCountsThem(): void {
		$document = json_decode((string) file_get_contents(self::FIXTURE), true);
		$document[0]['tables'][0]['fields'][] = ['id' => 109, 'type' => 'file', 'name' => 'Bijlagen', 'order' => 9, 'primary' => false];
		$document[0]['tables'][0]['rows'][0]['field_109'] = [
			['name' => 'a_1.pdf', 'visible_name' => 'begroting.pdf', 'size' => 10, 'url' => 'https://example.org/a.pdf'],
		];
		$upload = (string) tempnam(sys_get_temp_dir(), 'upload');
		file_put_contents($upload, json_encode($document));

		$calls = [];
		$files = $this->createMock(\OCA\OpenRegister\Service\Import\BaseImportFiles::class);
		$files->method('attach')->willReturnCallback(
			static function (\OCA\OpenRegister\Service\Import\BaseTable $table, array $uuids, string $exportPath) use (&$calls): array {
				$calls[] = [$table->name, $uuids, str_contains(basename($exportPath), 'openregister-base-import-')];
				return ['files' => 1, 'bytes' => 10, 'skipped' => [['row' => '2', 'file' => 'groot.mp4', 'reason' => 'too-large', 'message' => 'too large']]];
			}
		);

		$run = $this->baseRun(files: $files);
		$job = $run->queue(new BaseImportUpload(uid: 'beheer', format: 'baserow', filePath: $upload), new BaseImportOptions(overrides: [], policy: null, trial: false, views: false));
		unlink($upload);
		$done = $run->run($run->runnable($job['id']), null);

		$this->assertSame([['Projecten', ['1' => 'uuid-1-1', '2' => 'uuid-1-2'], true]], $calls);
		$this->assertSame(['begroting.pdf'], $this->previews[0]['rows'][0]['bijlagen']);
		$projecten = $done['report']['tables'][0];
		$this->assertSame([1, 10, 1, 1], [$projecten['files'], $projecten['fileBytes'], $projecten['filesSkipped'], $projecten['filesTooLarge']]);
		$this->assertArrayNotHasKey('files', $done['report']['tables'][1]);
	}

	public function testAHistoryTableIsNoTypeAndItsRowsBecomeAuditEntriesOnTheirParent(): void {
		$document = json_decode((string) file_get_contents(self::FIXTURE), true);
		$document[0]['tables'][1]['name'] = 'Statushistorie';
		$upload = (string) tempnam(sys_get_temp_dir(), 'upload');
		file_put_contents($upload, json_encode($document));

		$calls   = [];
		$history = $this->createMock(\OCA\OpenRegister\Service\Import\BaseImportHistory::class);
		$history->method('write')->willReturnCallback(
			static function (\OCA\OpenRegister\Service\Import\BaseHistoryWrite $write, \OCA\OpenRegister\Service\Import\BaseImportPass $pass) use (&$calls): array {
				$calls[] = [$write->table->name, $write->entry, $pass->uuidOf(table: 'Projecten', rowId: '1'), $write->source];
				return ['table' => $write->table->name, 'parent' => $write->entry['parent'], 'entries' => 2, 'skipped' => 0];
			}
		);

		$run = $this->baseRun(history: $history);
		$job = $run->queue(new BaseImportUpload(uid: 'beheer', format: 'baserow', filePath: $upload), new BaseImportOptions(overrides: [], policy: null, trial: false, views: false));
		unlink($upload);
		$done = $run->run($run->runnable($job['id']), null);

		$this->assertSame('completed', $done['state']);
		$this->assertSame(['projecten'], array_keys($this->document['components']['schemas']));
		$this->assertSame(['Projecten'], array_column($done['report']['tables'], 'table'));
		$this->assertSame([['Statushistorie', ['parent' => 'Projecten', 'column' => 'Project'], 'uuid-1-1', 'baserow']], $calls);
		$this->assertSame([['table' => 'Statushistorie', 'parent' => 'Projecten', 'entries' => 2, 'skipped' => 0]], $done['report']['history']);
	}
}
