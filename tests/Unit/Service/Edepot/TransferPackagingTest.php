<?php

/**
 * TransferPackaging: a transfer is packaged as SIPs, sent, cleaned up and recorded.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Edepot
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the e-Depot transfer packaging.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Edepot;

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Service\Edepot\AuditRecording;
use OCA\OpenRegister\Service\Edepot\PackagedFileChecksum;
use OCA\OpenRegister\Service\Edepot\SipPackageBuilder;
use OCA\OpenRegister\Service\Edepot\TransferAttempt;
use OCA\OpenRegister\Service\Edepot\TransferAuditLog;
use OCA\OpenRegister\Service\Edepot\TransferListService;
use OCA\OpenRegister\Service\Edepot\TransferObjectGatherer;
use OCA\OpenRegister\Service\Edepot\TransferOutcomeRecorder;
use OCA\OpenRegister\Service\Edepot\TransferPackageRequest;
use OCA\OpenRegister\Service\Edepot\TransferPackaging;
use OCA\OpenRegister\Service\Edepot\TransferPipeline;
use OCA\OpenRegister\Service\Edepot\TransferRecordService;
use OCA\OpenRegister\Service\Edepot\TransferResultProcessor;
use OCA\OpenRegister\Service\Edepot\TransferSettings;
use OCA\OpenRegister\Service\Edepot\TransferStores;
use OCA\OpenRegister\Service\Edepot\Transport\TransportInterface;
use OCA\OpenRegister\Service\Edepot\Transport\TransportResult;
use OCP\IAppConfig;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Runs packaging over the real result pipeline, with the SIP builder, the transport
 * and the platform services mocked.
 */
class TransferPackagingTest extends TestCase {

	private SipPackageBuilder&MockObject $sipBuilder;

	private TransportInterface&MockObject $transport;

	private INotificationManager&MockObject $notifications;

	private TransferPackaging $packaging;

	/**
	 * Temporary SIP files a test created.
	 *
	 * @var array<int, string>
	 */
	private array $files = [];

	protected function setUp(): void {
		$logger              = $this->createMock(LoggerInterface::class);
		$this->notifications = $this->createMock(INotificationManager::class);
		$this->notifications->method('createNotification')->willReturn($this->createMock(INotification::class));
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default=''): string => ($key === 'edepot_endpoint_url' ? 'https://edepot.test/in' : $default)
		);

		$settings = new TransferSettings($appConfig, $logger);
		$auditLog = new TransferAuditLog(new AuditRecording($this->createMock(AuditTrailMapperInterface::class), $logger), $settings, $this->notifications);
		$stores   = new TransferStores(
			objects: $this->createMock(MagicMapperInterface::class),
			records: $this->createMock(TransferRecordService::class),
			settings: $this->createMock(IAppConfig::class),
			logger: $logger
		);

		$this->sipBuilder = $this->createMock(SipPackageBuilder::class);
		$this->transport  = $this->createMock(TransportInterface::class);
		$this->transport->method('getName')->willReturn('sftp');
		$this->packaging = new TransferPackaging(
			sipBuilder: $this->sipBuilder,
			pipeline: new TransferPipeline(
				new TransferObjectGatherer($stores, new PackagedFileChecksum()),
				new TransferResultProcessor(new TransferOutcomeRecorder($stores, $auditLog), $auditLog),
				$auditLog,
				$settings
			)
		);
	}

	protected function tearDown(): void {
		foreach ($this->files as $file) {
			if (file_exists($file) === true) {
				unlink($file);
			}
		}
	}

	private function transferAttempt(array $transferList): TransferAttempt {
		$run = new TransferAttempt(number: 2, transport: $this->transport);
		$run->transferList = $transferList;
		return $run;
	}

	private function sipFile(): string {
		$file          = (string)tempnam(sys_get_temp_dir(), 'sip');
		$this->files[] = $file;
		return $file;
	}

	public function testBuildPackagesTheTransferInItsFormat(): void {
		$run = $this->transferAttempt(['uuid' => 'tl-1', 'packageFormat' => 'tar']);
		$run->objectsWithFiles = [['object' => 'o1', 'files' => []]];

		$this->sipBuilder->expects($this->once())->method('package')
			->with(
				$this->callback(
					static fn (TransferPackageRequest $request): bool => $request->transferId === 'tl-1'
						&& $request->format === 'tar'
						&& $request->maxPackageSize === 0
						&& $request->objectsWithFiles === [['object' => 'o1', 'files' => []]]
				)
			)
			->willReturn(['/tmp/a.sip']);

		$this->assertSame(['/tmp/a.sip'], $this->packaging->build($run));
	}

	public function testBuildDefaultsToZip(): void {
		$this->sipBuilder->expects($this->once())->method('package')
			->with($this->callback(static fn (TransferPackageRequest $request): bool => $request->format === 'zip'))
			->willReturn([]);

		$this->packaging->build($this->transferAttempt(['uuid' => 'tl-2']));
	}

	public function testDeliverSendsEverySipWithTheTransportConfigAndRemovesIt(): void {
		$first  = $this->sipFile();
		$second = $this->sipFile();
		$sent   = [];
		$this->transport->expects($this->exactly(2))->method('send')->willReturnCallback(
			function (string $path, array $config) use (&$sent): TransportResult {
				$sent[] = [$path, $config['endpointUrl'], file_exists($path)];
				return new TransportResult(transferReference: 'ref-1');
			}
		);

		$this->packaging->deliver($this->transferAttempt(['uuid' => 'tl-3']), [$first, $second]);

		$this->assertSame([[$first, 'https://edepot.test/in', true], [$second, 'https://edepot.test/in', true]], $sent);
		$this->assertFileDoesNotExist($first);
		$this->assertFileDoesNotExist($second);
	}

	public function testDeliverRecordsTheAttemptAndNotifies(): void {
		$this->transport->method('send')->willReturn(new TransportResult(transferReference: 'ref-1'));
		$this->notifications->expects($this->once())->method('notify');

		$transferList = $this->packaging->deliver($this->transferAttempt(['uuid' => 'tl-4']), [$this->sipFile()]);

		$this->assertSame(TransferListService::STATUS_COMPLETED, $transferList['status']);
		$this->assertCount(1, $transferList['attempts']);
		$this->assertSame(2, $transferList['attempts'][0]['attempt']);
		$this->assertSame('sftp', $transferList['attempts'][0]['transport']);
		$this->assertSame(TransferListService::STATUS_COMPLETED, $transferList['attempts'][0]['outcome']);
		$this->assertArrayNotHasKey('error', $transferList['attempts'][0]);
		$this->assertArrayHasKey('transferResult', $transferList);
	}

	public function testAFailedSendRecordsTheFirstErrorOnTheAttempt(): void {
		$this->transport->method('send')->willReturnOnConsecutiveCalls(
			(new TransportResult())->failed('endpoint refused the package'),
			(new TransportResult())->failed('second failure')
		);

		$transferList = $this->packaging->deliver($this->transferAttempt(['uuid' => 'tl-5']), [$this->sipFile(), $this->sipFile()]);

		$this->assertSame('endpoint refused the package', $transferList['attempts'][0]['error']);
	}

	public function testAMissingSipFileIsStillSent(): void {
		$this->transport->expects($this->once())->method('send')->with('/nonexistent/x.sip')->willReturn(new TransportResult());

		$transferList = $this->packaging->deliver($this->transferAttempt(['uuid' => 'tl-6']), ['/nonexistent/x.sip']);

		$this->assertSame(TransferListService::STATUS_COMPLETED, $transferList['status']);
	}
}
