<?php

/**
 * InstanceSetJobs runs the serialisation and the load as bulk jobs.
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
use OCA\OpenRegister\Kernel\Contracts\RunRecordsInterface;
use OCA\OpenRegister\Service\Exchange\EncryptedSetException;
use OCA\OpenRegister\Service\Exchange\EncryptedSetHeader;
use OCA\OpenRegister\Service\Exchange\EncryptedSetWriter;
use OCA\OpenRegister\Service\Exchange\ExportKeyService;
use OCA\OpenRegister\Service\Exchange\JobKeyCredential;
use OCA\OpenRegister\Service\Exchange\JobKeyRequest;
use OCA\OpenRegister\Service\Exchange\OneUseJobKey;
use OCA\OpenRegister\Kernel\Contracts\ActiveOrganisationReaderInterface;
use OCA\OpenRegister\Service\Exchange\InstanceSetEncryption;
use OCA\OpenRegister\Service\Import\InstanceSetJobs;
use OCA\OpenRegister\Service\Import\InstanceSetJobsServices;
use OCA\OpenRegister\Service\Import\InstanceSetLoader;
use OCA\OpenRegister\Service\Import\InstanceSetSerialiser;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use OCP\BackgroundJob\IJobList;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Both run as background jobs with progress and a per-row outcome (REQ-IPC-005).
 */
final class InstanceSetJobsTest extends TestCase {

	private InMemoryRunRecords $records;

	/** @var IJobList&MockObject */
	private IJobList $jobList;

	/** @var InstanceSetSerialiser&MockObject */
	private InstanceSetSerialiser $serialiser;

	/** @var InstanceSetLoader&MockObject */
	private InstanceSetLoader $loader;

	/** @var list<string> */
	private array $cleanup = [];

	protected function setUp(): void {
		$this->records = new InMemoryRunRecords();
		$this->jobList = $this->createMock(IJobList::class);
		$this->serialiser = $this->createMock(InstanceSetSerialiser::class);
		$this->loader = $this->createMock(InstanceSetLoader::class);
	}

	protected function tearDown(): void {
		FunctionShadow::reset();
		foreach ($this->cleanup as $path) {
			@unlink($path);
		}
	}

	private function service(): InstanceSetJobs {
		return new InstanceSetJobs($this->records, new InstanceSetJobsServices($this->jobList, $this->serialiser, $this->loader));
	}

	public function testASerialisationIsQueuedAsARunningBulkJob(): void {
		$this->jobList->expects($this->once())->method('add')
			->with(ConfigurationJobHandlesInterface::INSTANCE_SET_RUNNER, ['job_id' => 1]);

		$job = $this->service()->queueSerialise('admin');

		$this->assertSame(InstanceSetJobs::ACTION_SERIALISE, $job['action']);
		$this->assertSame(RunRecordsInterface::STATE_RUNNING, $job['state']);
		$this->assertSame(RunRecordsInterface::SELECTION_INSTANCE_SET, $job['selectionType']);
		$this->assertSame('admin', $job['startedBy']);
		$this->assertSame($job, $this->service()->runnable($job['id']));
	}

	public function testTheSerialisationWritesTheSetAndReportsEachRow(): void {
		$set = [
			'format'      => InstanceSetSerialiser::FORMAT,
			'outcome'     => [['register' => 'school', 'status' => 'exported', 'objects' => 2], ['register' => 'kapot', 'status' => 'failed', 'error' => 'x']],
			'fileOutcome' => [['register' => 'school', 'object' => 'u', 'file' => 'a.pdf', 'status' => 'skipped']],
			'secrets'     => ['excluded' => true, 'paths' => [], 'note' => ''],
		];
		$this->serialiser->method('serialise')->willReturn($set);
		$service = $this->service();
		$job = $service->queueSerialise('admin');

		$done = $service->run($job);
		$path = $service->setFileOf($done['id']);
		$this->cleanup[] = $path;

		$this->assertSame(RunRecordsInterface::STATE_COMPLETED, $done['state']);
		$this->assertSame([3, 1, 1, 1], [$done['total'], $done['applied'], $done['failed'], $done['skipped']]);
		$this->assertNull($service->runnable($done['id']));
		$this->assertSame($set, json_decode((string)file_get_contents($path), true));
	}

	public function testASetThatCannotBeWrittenFailsTheJobAndNamesWhy(): void {
		$this->serialiser->method('serialise')->willReturn(
			['format' => InstanceSetSerialiser::FORMAT, 'outcome' => [], 'fileOutcome' => [], 'secrets' => ['excluded' => true, 'paths' => [], 'note' => '']]
		);
		FunctionShadow::override('file_put_contents', static fn (array $args, callable $real): false => false);
		$service = $this->service();

		$done = $service->run($service->queueSerialise('admin'));

		$this->assertSame(RunRecordsInterface::STATE_FAILED, $done['state']);
		$this->assertSame('The instance set could not be written.', $done['report']['error']);
	}

	public function testAPlainSerialisationBuildsThePlainSetOnce(): void {
		$this->serialiser->expects($this->once())->method('serialise')
			->willReturn(['outcome' => [], 'fileOutcome' => [], 'secrets' => []]);
		$this->serialiser->expects($this->never())->method('serialiseEncrypted');
		$service = $this->service();

		$done = $service->run($service->queueSerialise('admin'));
		$this->cleanup[] = $service->setFileOf($done['id']);

		$this->assertSame(RunRecordsInterface::STATE_COMPLETED, $done['state']);
	}

	public function testAnEncryptedSerialisationBuildsOnlyTheOpenedSet(): void {
		// Building the instance set exports every register with its objects and files; the plain set is never needed here.
		$this->serialiser->expects($this->never())->method('serialise');
		$this->serialiser->expects($this->once())->method('serialiseEncrypted')
			->willReturn(['outcome' => [], 'fileOutcome' => [], 'secrets' => []]);
		$service = $this->service();
		$job = $service->queueSerialise('admin');
		$job['selection']['encryption'] = ['mode' => 'key', 'keyId' => 'cred-1'];

		$service->run($job);
	}

	public function testALoadReadsTheStagedSetReportsItsRowsAndRemovesTheFile(): void {
		$upload = tempnam(sys_get_temp_dir(), 'upload');
		file_put_contents($upload, json_encode(['format' => InstanceSetSerialiser::FORMAT, 'version' => 1]));
		$this->cleanup[] = $upload;
		$rows = [
			['kind' => 'register', 'item' => 'school', 'status' => 'loaded'],
			['kind' => 'object', 'item' => 'u-1', 'status' => 'loaded'],
			['kind' => 'secret', 'item' => 'configuration.apiToken', 'status' => 'needs-secret'],
		];
		$this->loader->expects($this->once())->method('load')
			->with(['format' => InstanceSetSerialiser::FORMAT, 'version' => 1])->willReturn($rows);
		$service = $this->service();
		$job = $service->queueLoad('admin', $upload);
		$staged = $job['selection']['path'];

		$done = $service->run($job);

		$this->assertSame(RunRecordsInterface::STATE_COMPLETED, $done['state']);
		$this->assertSame($rows, $done['report']['rows']);
		$this->assertSame([3, 2, 1], [$done['total'], $done['applied'], $done['refused']]);
		$this->assertFileDoesNotExist($staged);
	}

	public function testAFailedLoadFailsTheJobAndNamesWhy(): void {
		$upload = tempnam(sys_get_temp_dir(), 'upload');
		file_put_contents($upload, '{}');
		$this->cleanup[] = $upload;
		$this->loader->method('load')->willThrowException(new InvalidArgumentException('This is not an OpenRegister instance set.'));
		$service = $this->service();

		$done = $service->run($service->queueLoad('admin', $upload));

		$this->assertSame(RunRecordsInterface::STATE_FAILED, $done['state']);
		$this->assertSame('This is not an OpenRegister instance set.', $done['report']['error']);
	}

	public function testOnlyACompletedSerialisationHasASetToDownload(): void {
		$job = $this->records->open(['action' => InstanceSetJobs::ACTION_LOAD, 'state' => RunRecordsInterface::STATE_COMPLETED]);

		$this->expectException(InvalidArgumentException::class);
		$this->service()->setFileOf($job['id']);
	}

	public function testAnUnknownJobHasNoSet(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->service()->setFileOf(99);
	}

	public function testAReportedPathOutsideTheSetFilesIsNeverServed(): void {
		$job = $this->records->open(
			['action' => InstanceSetJobs::ACTION_SERIALISE, 'state' => RunRecordsInterface::STATE_COMPLETED, 'report' => ['path' => '/etc/passwd']]
		);

		$this->expectException(InvalidArgumentException::class);
		$this->service()->setFileOf($job['id']);
	}

	public function testAnUploadThatCannotBeStagedIsRefused(): void {
		$this->jobList->expects($this->never())->method('add');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The instance set could not be staged for loading.');
		$this->service()->queueLoad('admin', '/nonexistent/upload.json');
	}

	public function testAnEncryptedUploadWithAKeyThatDoesNotOpenItIsRefused(): void {
		$upload = tempnam(sys_get_temp_dir(), 'upload');
		file_put_contents($upload, 'ciphertext');
		$this->cleanup[] = $upload;
		$encryption = $this->createMock(InstanceSetEncryption::class);
		$encryption->method('isEncrypted')->willReturn(true);
		$encryption->method('headerOf')->willReturn(EncryptedSetHeader::forKey(str_repeat('k', SODIUM_CRYPTO_SECRETBOX_KEYBYTES)));
		$encryption->expects($this->once())->method('forJob')->willThrowException(new EncryptedSetException());
		$this->jobList->expects($this->never())->method('add');

		try {
			(new InstanceSetJobs($this->records, new InstanceSetJobsServices($this->jobList, $this->serialiser, $this->loader, $encryption)))
				->queueLoad('admin', $upload, ['passphrase' => 'wrong']);
			$this->fail('The load was queued.');
		} catch (InvalidArgumentException $e) {
			$this->assertSame('This instance set is encrypted: give its passphrase or export key.', $e->getMessage());
		}
	}

	public function testAnEncryptionBlockWithoutEncryptionSupportIsRefused(): void {
		$this->jobList->expects($this->never())->method('add');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Encrypted instance sets are not available here.');
		$this->service()->queueSerialise('admin', ['mode' => 'key', 'keyId' => 'cred-1']);
	}

	public function testFailMarksTheJobFailedWithTheReason(): void {
		$service = $this->service();
		$job = $service->queueSerialise('admin');

		$service->fail($job['id'], 'the worker died');

		$this->assertNull($service->runnable($job['id']));
		$stored = $this->records->find($job['id']);
		$this->assertSame(RunRecordsInterface::STATE_FAILED, $stored['state']);
		$this->assertSame(['error' => 'the worker died'], $stored['report']);
	}

	public function testALoadWhoseStagedFileIsGoneFails(): void {
		$service = $this->service();
		$job = $service->queueSerialise('admin');
		$job['action'] = InstanceSetJobs::ACTION_LOAD;
		$job['selection'] = ['path' => '/tmp/not-a-staged-set.json'];
		$this->loader->expects($this->never())->method('load');

		$done = $service->run($job);

		$this->assertSame(RunRecordsInterface::STATE_FAILED, $done['state']);
		$this->assertSame('The staged instance set is gone.', $done['report']['error']);
	}

	public function testTheLoadersProgressIsSavedOnTheJob(): void {
		$upload = tempnam(sys_get_temp_dir(), 'upload');
		file_put_contents($upload, '{"format":"x"}');
		$this->cleanup[] = $upload;
		$seen = [];
		$records = $this->records;
		$this->loader->method('load')->willReturnCallback(
			static function (array $set, callable $progress) use (&$seen, $records): array {
				$rows = [['kind' => 'register', 'item' => 'school', 'status' => 'loaded']];
				$progress($rows);
				$seen[] = $records->find(1);
				return $rows;
			}
		);
		$service = $this->service();

		$done = $service->run($service->queueLoad('admin', $upload));

		$this->assertSame(RunRecordsInterface::STATE_COMPLETED, $done['state']);
		$this->assertSame(RunRecordsInterface::STATE_RUNNING, $seen[0]['state']);
		$this->assertSame(1, $seen[0]['total']);
		$this->assertSame(1, $seen[0]['applied']);
	}

	/**
	 * A set loaded with the wrong passphrase is refused with the one message and loads nothing.
	 *
	 * The real encryption and reader run; only the key storage is a double. The wrong passphrase
	 * stretches to another key, the verify pass refuses the set before any of it is decrypted,
	 * and the loader is never reached, so the receiving instance gets no register, schema or object.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#scenario-a-wrong-passphrase-writes-nothing
	 *
	 * @return void
	 */
	public function testAWrongPassphraseIsRefusedAndLoadsNothing(): void {
		$header = EncryptedSetHeader::forPassphrase(random_bytes(SODIUM_CRYPTO_PWHASH_SALTBYTES), 2, 67108864);
		$plain = fopen('php://temp', 'w+b');
		fwrite($plain, json_encode(['format' => InstanceSetSerialiser::FORMAT, 'version' => 1, 'registers' => [['slug' => 'school']]]));
		rewind($plain);
		$upload = tempnam(sys_get_temp_dir(), 'upload');
		$this->cleanup[] = $upload;
		$out = fopen($upload, 'wb');
		(new EncryptedSetWriter())->write($plain, $out, random_bytes(32), $header);
		fclose($out);

		$keys = $this->createMock(ExportKeyService::class);
		// The wrong passphrase stretches to a key that is not the one the set was sealed with.
		$keys->method('passphraseKey')->with('verkeerd')->willReturn(random_bytes(32));
		$stored = [];
		$jobKeys = $this->createMock(OneUseJobKey::class);
		$jobKeys->method('store')->willReturnCallback(static function (JobKeyRequest $job, string $key) use (&$stored): string {
			$stored['cred-1'] = $key;
			return 'cred-1';
		});
		$jobKeys->method('withKey')->willReturnCallback(static function (JobKeyCredential $credential, callable $work) use (&$stored): mixed {
			return $work($stored[$credential->credentialId]);
		});
		$organisation = $this->createMock(ActiveOrganisationReaderInterface::class);
		$organisation->method('activeOrganisationUuid')->willReturn('org-1');
		$encryption = new InstanceSetEncryption($keys, $jobKeys, $organisation);

		$this->loader->expects($this->never())->method('load');
		$service = new InstanceSetJobs($this->records, new InstanceSetJobsServices($this->jobList, $this->serialiser, $this->loader, $encryption));
		$job = $service->queueLoad('admin', $upload, ['mode' => 'passphrase', 'passphrase' => 'verkeerd']);
		$staged = $job['selection']['path'];

		$done = $service->run($job);

		$this->assertSame(RunRecordsInterface::STATE_FAILED, $done['state']);
		$this->assertSame('This file was changed or the key is wrong.', $done['report']['error']);
		$this->assertFileDoesNotExist($staged);
	}
}
