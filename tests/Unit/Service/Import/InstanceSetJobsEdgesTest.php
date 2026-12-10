<?php

/**
 * InstanceSetJobs edges: staging failures, encrypted sets without a usable key, a gone staged set and progress.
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
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\RunRecordsInterface;
use OCA\OpenRegister\Service\Exchange\EncryptedSetException;
use OCA\OpenRegister\Service\Exchange\EncryptedSetHeader;
use OCA\OpenRegister\Service\Exchange\InstanceSetEncryption;
use OCA\OpenRegister\Service\Import\InstanceSetJobs;
use OCA\OpenRegister\Service\Import\InstanceSetLoader;
use OCA\OpenRegister\Service\Import\InstanceSetSerialiser;
use OCP\BackgroundJob\IJobList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The branches InstanceSetJobsTest leaves unrun (REQ-IPC-005).
 */
#[CoversClass(InstanceSetJobs::class)]
final class InstanceSetJobsEdgesTest extends TestCase {

	private InMemoryRunRecords $records;

	/** @var list<string> */
	private array $cleanup = [];

	protected function setUp(): void {
		$this->records = new InMemoryRunRecords();
	}

	protected function tearDown(): void {
		foreach ($this->cleanup as $path) {
			@unlink($path);
		}
	}

	private function service(?InstanceSetLoader $loader=null, ?InstanceSetEncryption $encryption=null, ?IJobList $jobList=null): InstanceSetJobs {
		return new InstanceSetJobs(
			$this->records,
			$jobList ?? $this->createMock(IJobList::class),
			$this->createMock(InstanceSetSerialiser::class),
			$loader ?? $this->createMock(InstanceSetLoader::class),
			$encryption
		);
	}

	private function upload(string $content): string {
		$upload = tempnam(sys_get_temp_dir(), 'upload');
		file_put_contents($upload, $content);
		$this->cleanup[] = $upload;
		return $upload;
	}

	/**
	 * Every instance-set file in the temp directory, to prove a refused upload leaves none behind.
	 *
	 * @return list<string>
	 */
	private static function stagedFiles(): array {
		return glob(rtrim(sys_get_temp_dir(), '/').'/openregister-instance-set-load-*') ?: [];
	}

	public function testAnUploadThatCannotBeCopiedIsRefusedAndNoJobIsQueued(): void {
		$jobList = $this->createMock(IJobList::class);
		$jobList->expects($this->never())->method('add');

		try {
			$this->service(jobList: $jobList)->queueLoad('admin', '/nonexistent/upload-'.bin2hex(random_bytes(4)));
			$this->fail('A missing upload was staged.');
		} catch (InvalidArgumentException $error) {
			$this->assertSame('The instance set could not be staged for loading.', $error->getMessage());
		}

		$this->assertNull($this->records->find(1));
	}

	public function testAnEncryptedSetWhoseKeyIsRefusedIsNotQueuedAndItsStagedCopyIsRemoved(): void {
		$before     = self::stagedFiles();
		$encryption = $this->createMock(InstanceSetEncryption::class);
		$encryption->method('isEncrypted')->willReturn(true);
		$encryption->method('headerOf')->willReturn((new ReflectionClass(EncryptedSetHeader::class))->newInstanceWithoutConstructor());
		$encryption->method('forJob')->willThrowException(new EncryptedSetException());
		$jobList = $this->createMock(IJobList::class);
		$jobList->expects($this->never())->method('add');

		try {
			$this->service(encryption: $encryption, jobList: $jobList)->queueLoad('admin', $this->upload('encrypted'), ['passphrase' => 'wrong']);
			$this->fail('An encrypted set with a refused key was queued.');
		} catch (InvalidArgumentException $error) {
			$this->assertSame('This instance set is encrypted: give its passphrase or export key.', $error->getMessage());
		}

		$this->assertSame($before, self::stagedFiles());
	}

	public function testAnEncryptedSetWithoutAKeyIsNotQueued(): void {
		$before     = self::stagedFiles();
		$encryption = $this->createMock(InstanceSetEncryption::class);
		$encryption->method('isEncrypted')->willReturn(true);
		$encryption->method('headerOf')->willReturn((new ReflectionClass(EncryptedSetHeader::class))->newInstanceWithoutConstructor());
		$encryption->expects($this->never())->method('forJob');

		$this->expectExceptionMessage('This instance set is encrypted: give its passphrase or export key.');
		try {
			$this->service(encryption: $encryption)->queueLoad('admin', $this->upload('encrypted'));
		} finally {
			$this->assertSame($before, self::stagedFiles());
		}
	}

	public function testAPlainUploadIsQueuedWithoutEncryptionEvenWhenEncryptionIsAvailable(): void {
		$encryption = $this->createMock(InstanceSetEncryption::class);
		$encryption->method('isEncrypted')->willReturn(false);
		$encryption->expects($this->never())->method('forJob');

		$job = $this->service(encryption: $encryption)->queueLoad('admin', $this->upload('{}'));
		$this->cleanup[] = $job['selection']['path'];

		$this->assertArrayNotHasKey('encryption', $job['selection']);
	}

	public function testAnEncryptionBlockWhereEncryptionIsNotAvailableIsRefused(): void {
		$jobList = $this->createMock(IJobList::class);
		$jobList->expects($this->never())->method('add');

		$this->expectExceptionMessage('Encrypted instance sets are not available here.');
		$this->service(jobList: $jobList)->queueSerialise('admin', ['passphrase' => 'geheim']);
	}

	public function testAnEmptyEncryptionBlockAsksForAPlainSerialisation(): void {
		$encryption = $this->createMock(InstanceSetEncryption::class);
		$encryption->expects($this->never())->method('forJob');

		foreach (['', []] as $block) {
			$job = $this->service(encryption: $encryption)->queueSerialise('admin', $block);
			$this->assertSame(['instance' => true], $job['selection']);
		}
	}

	public function testALoadWhoseStagedSetIsGoneFailsTheJob(): void {
		$loader = $this->createMock(InstanceSetLoader::class);
		$loader->expects($this->never())->method('load');
		$job = $this->records->open([
			'action'    => InstanceSetJobs::ACTION_LOAD,
			'state'     => RunRecordsInterface::STATE_RUNNING,
			'selection' => ['path' => rtrim(sys_get_temp_dir(), '/').'/openregister-instance-set-load-gone.json'],
		]);

		$done = $this->service(loader: $loader)->run($job);

		$this->assertSame(RunRecordsInterface::STATE_FAILED, $done['state']);
		$this->assertSame('The staged instance set is gone.', $done['report']['error']);
	}

	public function testALoadOfAFileOutsideTheStagedSetsIsRefused(): void {
		$loader = $this->createMock(InstanceSetLoader::class);
		$loader->expects($this->never())->method('load');
		$path = $this->upload('{}');
		$job  = $this->records->open(['action' => InstanceSetJobs::ACTION_LOAD, 'state' => RunRecordsInterface::STATE_RUNNING, 'selection' => ['path' => $path]]);

		$done = $this->service(loader: $loader)->run($job);

		$this->assertSame('The staged instance set is gone.', $done['report']['error']);
		$this->assertFileExists($path);
	}

	public function testALoadSavesItsCountsAfterEachRegister(): void {
		$loader = $this->createMock(InstanceSetLoader::class);
		$loader->method('load')->willReturnCallback(
			function (array $set, ?callable $progress): array {
				$rows = [['kind' => 'register', 'item' => 'school', 'status' => 'loaded']];
				$progress($rows);
				$this->assertSame(1, $this->records->find(1)['total']);
				$this->assertSame(RunRecordsInterface::STATE_RUNNING, $this->records->find(1)['state']);
				$rows[] = ['kind' => 'register', 'item' => 'zorg', 'status' => 'failed', 'error' => 'x'];
				$progress($rows);
				$this->assertSame([2, 1, 1], [$this->records->find(1)['total'], $this->records->find(1)['applied'], $this->records->find(1)['failed']]);
				return $rows;
			}
		);
		$service = $this->service(loader: $loader);

		$done = $service->run($service->queueLoad('admin', $this->upload('{"format":"x"}')));

		$this->assertSame(RunRecordsInterface::STATE_COMPLETED, $done['state']);
	}

	public function testFailMarksTheJobFailedWithTheReason(): void {
		$job = $this->records->open(['action' => InstanceSetJobs::ACTION_LOAD, 'state' => RunRecordsInterface::STATE_RUNNING]);

		$this->service()->fail($job['id'], 'The runner was stopped.');

		$this->assertSame(RunRecordsInterface::STATE_FAILED, $this->records->find($job['id'])['state']);
		$this->assertSame(['error' => 'The runner was stopped.'], $this->records->find($job['id'])['report']);
		$this->assertNull($this->service()->runnable($job['id']));
	}
}
