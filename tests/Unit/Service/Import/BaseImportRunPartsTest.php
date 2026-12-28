<?php

/**
 * Unit tests for the parts BaseImportRun hands its work to.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\RunRecordsInterface;
use OCA\OpenRegister\Service\ConfigurationTransferInterface;
use OCA\OpenRegister\Service\Import\BaseImportOptions;
use OCA\OpenRegister\Service\Import\BaseImportPass;
use OCA\OpenRegister\Service\Import\BaseImportPlanner;
use OCA\OpenRegister\Service\Import\BaseImportQueue;
use OCA\OpenRegister\Service\Import\BaseImportReports;
use OCA\OpenRegister\Service\Import\BaseImportRun;
use OCA\OpenRegister\Service\Import\BaseImportStart;
use OCA\OpenRegister\Service\Import\BaseImportUpload;
use OCA\OpenRegister\Service\Import\BaseImportViews;
use OCA\OpenRegister\Service\Import\BaserowBaseReader;
use OCA\OpenRegister\Service\Import\BaseSchemaProposer;
use OCA\OpenRegister\Service\Import\BaseSchemaWrite;
use OCA\OpenRegister\Service\Import\BaseSet;
use OCA\OpenRegister\Service\Import\BaseSetReader;
use OCA\OpenRegister\Service\Import\BaseStagedImport;
use OCP\BackgroundJob\IJobList;
use PHPUnit\Framework\TestCase;

/**
 * The queue, the start of a pass and the reports BaseImportRun hands its work to.
 * The pass itself (BaseImportWork) is covered through BaseImportRunTest, which runs it end to end.
 *
 * @covers \OCA\OpenRegister\Service\Import\BaseImportQueue
 * @covers \OCA\OpenRegister\Service\Import\BaseImportStart
 * @covers \OCA\OpenRegister\Service\Import\BaseImportReports
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
 */
class BaseImportRunPartsTest extends TestCase {

	/**
	 * A small Baserow export with a projects and a tasks table.
	 *
	 * @var string
	 */
	private const FIXTURE = __DIR__.'/../../../Fixtures/import/baserow-projecten-taken.json';

	/**
	 * The planner over the Baserow reader and the schema proposer.
	 *
	 * @return BaseImportPlanner
	 */
	private static function planner(): BaseImportPlanner {
		return new BaseImportPlanner(reader: new BaseSetReader(new BaserowBaseReader()), proposer: new BaseSchemaProposer());
	}//end planner()

	/**
	 * Queueing stages a copy, opens one running job and puts it on the runner; the staged copy passes the check.
	 *
	 * @return void
	 */
	public function testQueueingStagesTheExportAndQueuesOneJob(): void {
		$opened  = [];
		$records = $this->createMock(RunRecordsInterface::class);
		$records->expects($this->once())->method('open')->willReturnCallback(
			static function (array $fields) use (&$opened): array {
				$opened = $fields;
				return ['id' => 5] + $fields;
			}
		);
		$jobList = $this->createMock(IJobList::class);
		$jobList->expects($this->once())->method('add');
		$queue = new BaseImportQueue(records: $records, jobList: $jobList, planner: self::planner());

		$job = $queue->queue(new BaseImportUpload(uid: 'beheer', format: 'baserow', filePath: self::FIXTURE), new BaseImportOptions(overrides: [], policy: null, trial: true, views: false));

		$this->assertSame(5, $job['id']);
		$this->assertSame(BaseImportRun::ACTION, $opened['action']);
		$this->assertTrue($opened['parameters']['trial']);
		$this->assertSame('beheer', $opened['startedBy']);
		$this->assertStringStartsWith(BaseImportQueue::FILE_PREFIX, basename($opened['selection']['path']));
		$queue->assertStaged(path: $opened['selection']['path']);
		unlink($opened['selection']['path']);
	}//end testQueueingStagesTheExportAndQueuesOneJob()

	/**
	 * A path that is not a staged export, or a staged export that is gone, is refused.
	 *
	 * @return void
	 */
	public function testAPathThatIsNoStagedExportIsRefused(): void {
		$queue = new BaseImportQueue(records: $this->createMock(RunRecordsInterface::class), jobList: $this->createMock(IJobList::class), planner: self::planner());
		foreach ([self::FIXTURE, sys_get_temp_dir().'/'.BaseImportQueue::FILE_PREFIX.'gone'] as $path) {
			try {
				$queue->assertStaged(path: $path);
				$this->fail('accepted '.$path);
			} catch (InvalidArgumentException $error) {
				$this->assertSame('The staged base export is gone.', $error->getMessage());
			}
		}
	}//end testAPathThatIsNoStagedExportIsRefused()

	/**
	 * The pass starts from the written register and schemas, with the administrator's register title.
	 *
	 * @return void
	 */
	public function testThePassStartsFromTheWrittenRegisterWithTheChanges(): void {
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
		$start = new BaseImportStart(planner: self::planner(), schemaWrite: new BaseSchemaWrite(transfer: $transfer, configurations: $configurations));

		$set  = $start->read(parameters: ['format' => 'baserow', 'trial' => true], path: self::FIXTURE);
		$pass = $start->pass(set: $set, staged: new BaseStagedImport(job: ['id' => 5, 'parameters' => ['overrides' => ['register' => ['title' => ' Mijn projecten ']], 'policy' => 'skip']], path: '', user: null));

		$this->assertInstanceOf(BaseImportPass::class, $pass);
		$this->assertSame(3, $pass->registerId);
		$this->assertCount(count($pass->proposal['schemas']), $pass->schemaIds);
		$this->assertSame('Mijn projecten', $pass->proposal['register']['title']);
		$this->assertSame('skip', $pass->policy);
	}//end testThePassStartsFromTheWrittenRegisterWithTheChanges()

	/**
	 * Views are saved only when asked and when there is a writer; without history tables there is no history entry.
	 *
	 * @return void
	 */
	public function testTheReportsHoldViewsOnlyWhenAsked(): void {
		$set  = new BaseSet(name: 'Projects', source: 'baserow', tables: []);
		$pass = new BaseImportPass(set: $set, proposal: [], registerId: 3, schemaIds: [], policy: 'skip', user: null);
		$views = $this->createMock(BaseImportViews::class);
		$views->expects($this->once())->method('save')->with($set, 3, [], 'beheer')->willReturn(['saved' => 2]);
		$reports = new BaseImportReports(views: $views);

		$this->assertSame([], $reports->of(read: $set, staged: new BaseStagedImport(job: ['parameters' => ['views' => false]], path: '', user: null), pass: $pass));
		$this->assertSame(
			['views' => ['saved' => 2]],
			$reports->of(read: $set, staged: new BaseStagedImport(job: ['parameters' => ['views' => true], 'startedBy' => 'beheer'], path: '', user: null), pass: $pass)
		);
		$this->assertSame([], (new BaseImportReports())->of(read: $set, staged: new BaseStagedImport(job: ['parameters' => ['views' => true]], path: '', user: null), pass: $pass));
	}//end testTheReportsHoldViewsOnlyWhenAsked()
}//end class
