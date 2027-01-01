<?php

/**
 * ScheduledReportServiceRunOneTest
 *
 * Unit tests for `ScheduledReportService::runOne()` — success path (Files
 * delivery + success notification + lastStatus=success), `ExportTooLargeException`
 * handling (lastStatus=failed + failure notification, no retry, no throw),
 * and owner-account-missing handling. Mocks service boundaries
 * (`ExportService`, Files, notifications, session) — not business logic.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Service
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Notifications\Db\ScheduledReport;
use OCA\OpenRegister\Notifications\Db\ScheduledReportMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\ExportTooLargeException;
use OCA\OpenRegister\Kernel\Contracts\ScheduledReportInterface;
use OCA\OpenRegister\Service\ExportService;
use OCA\OpenRegister\Service\ScheduledReportService;
use OCA\OpenRegister\Service\ScheduledReportDelivery;
use OCA\OpenRegister\Service\ScheduledReportExporters;
use OCA\OpenRegister\Service\ScheduledReportOwnerServices;
use OCA\OpenRegister\Service\ScheduledReportStores;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IConfig;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Mail\IMailer;
use OCP\Notification\IManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ScheduledReportServiceRunOneTest extends TestCase {

	private ScheduledReportMapper&MockObject $mapper;

	private RegisterMapper&MockObject $registerMapper;

	private SchemaMapper&MockObject $schemaMapper;

	private ExportService&MockObject $exportService;

	private IRootFolder&MockObject $rootFolder;

	private IUserManager&MockObject $userManager;

	private IUserSession&MockObject $userSession;

	private IManager&MockObject $notificationManager;

	private IMailer&MockObject $mailer;

	private IConfig&MockObject $config;

	private ScheduledReportService $service;

	protected function setUp(): void {
		parent::setUp();

		$this->mapper = $this->createMock(ScheduledReportMapper::class);
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->exportService = $this->createMock(ExportService::class);
		$this->rootFolder = $this->createMock(IRootFolder::class);
		$this->userManager = $this->createMock(IUserManager::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->notificationManager = $this->createMock(IManager::class);
		$this->mailer = $this->createMock(IMailer::class);
		$this->config = $this->createMock(IConfig::class);

		$this->mapper->method('update')->willReturnArgument(0);
		$this->config->method('getSystemValue')->willReturnCallback(
			static fn ($key, $default = null) => $default
		);

		$this->service = new ScheduledReportService(
			new ScheduledReportStores($this->mapper, new \OCA\OpenRegister\Db\SchemaCatalog(registers: $this->registerMapper, schemas: $this->schemaMapper, tables: $this->createMock(\OCA\OpenRegister\Db\MagicMapperInterface::class))),
			new ScheduledReportExporters($this->exportService, null, null),
			new ScheduledReportDelivery(
				new ScheduledReportOwnerServices($this->userManager, $this->userSession, $this->rootFolder, $this->notificationManager),
				$this->mailer,
				$this->config
			),
			$this->createMock(LoggerInterface::class)
		);
	}//end setUp()

	private function makeReport(string $format = 'csv'): ScheduledReport {
		$report = new ScheduledReport();
		$ref = new \ReflectionClass($report);
		$prop = $ref->getProperty('id');
		$prop->setAccessible(true);
		$prop->setValue($report, 7);

		$report->setOwner('alice');
		$report->setName('Weekly cases');
		$report->setRegisterId(1);
		$report->setSchemaId(2);
		$report->setFilters('[]');
		$report->setFormat($format);
		$report->setScheduleType('weekly');
		$report->setScheduleHour(8);
		$report->setScheduleDayOfWeek(0);
		$report->setDeliveryFolder('Reports/');
		$report->setEnabled(true);

		return $report;
	}//end makeReport()

	private function mockOwnerFolder(bool $folderExists, bool $fileExists): Folder&MockObject {
		$owner = $this->createMock(IUser::class);
		$owner->method('getUID')->willReturn('alice');
		$this->userManager->method('get')->with('alice')->willReturn($owner);

		// The delivery filename is dated (weekly-cases_<today>.csv), so
		// these mocks deliberately don't constrain on the exact filename
		// argument — only on which folder ('Reports') the calls land on.
		$folder = $this->createMock(Folder::class);
		$folder->method('nodeExists')->willReturn($fileExists);
		if ($fileExists === false) {
			$folder->expects(self::once())->method('newFile')->willReturn($this->createMock(\OCP\Files\File::class));
		} else {
			$existingFile = $this->createMock(\OCP\Files\File::class);
			$existingFile->expects(self::once())->method('putContent');
			$folder->method('get')->willReturn($existingFile);
		}

		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('nodeExists')->with('Reports')->willReturn($folderExists);
		if ($folderExists === false) {
			$userFolder->expects(self::once())->method('newFolder')->with('Reports');
		}

		$userFolder->method('get')->with('Reports')->willReturn($folder);

		$this->rootFolder->method('getUserFolder')->with('alice')->willReturn($userFolder);

		return $folder;
	}//end mockOwnerFolder()

	/**
	 * A successful run writes the file into the owner's Reports folder, marks the report a success and notifies the owner.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md#scenario-successful-run-delivers-file-and-notifies
	 *
	 * @return void
	 */
	public function testSuccessfulRunSetsSuccessStatusAndNotifies(): void {
		$report = $this->makeReport('csv');
		$this->mockOwnerFolder(folderExists: false, fileExists: false);

		$this->exportService->expects(self::once())
			->method('exportToCsv')
			->willReturn('id,name');

		$this->notificationManager->expects(self::once())->method('createNotification')
			->willReturn($this->createMock(INotification::class));
		$this->notificationManager->expects(self::once())->method('notify');

		// Called twice: swap to the owner for RBAC-correct export, then
		// restore the previous session user in the finally block (exercised
		// in detail by testSessionIsSwappedToOwnerAndRestoredAfterRun below).
		$this->userSession->expects(self::exactly(2))->method('setUser');

		$this->service->runOne(report: $report);

		self::assertSame('success', $report->getLastStatus());
		self::assertNull($report->getLastError());
		self::assertNotNull($report->getLastRunAt());
	}//end testSuccessfulRunSetsSuccessStatusAndNotifies()

	/**
	 * A PDF export over the row limit fails the report, names count and limit, notifies the owner and is tried once.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md#scenario-export-too-large-marks-the-report-failed-not-retried
	 *
	 * @return void
	 */
	public function testExportTooLargeMarksFailedAndNotifiesWithoutThrowing(): void {
		$report = $this->makeReport('pdf');
		$owner = $this->createMock(IUser::class);
		$owner->method('getUID')->willReturn('alice');
		$this->userManager->method('get')->with('alice')->willReturn($owner);

		$this->exportService->expects(self::once())
			->method('exportToPdf')
			->willThrowException(new ExportTooLargeException(rowCount: 9000, maxRows: 5000));

		$this->notificationManager->expects(self::once())->method('createNotification')
			->willReturn($this->createMock(INotification::class));
		$this->notificationManager->expects(self::once())->method('notify');

		// Files delivery should never be attempted once export fails.
		$this->rootFolder->expects(self::never())->method('getUserFolder');

		// runOne() must not throw.
		$this->service->runOne(report: $report);

		self::assertSame('failed', $report->getLastStatus());
		self::assertStringContainsString('9000', (string)$report->getLastError());
		self::assertStringContainsString('5000', (string)$report->getLastError());
	}//end testExportTooLargeMarksFailedAndNotifiesWithoutThrowing()

	/**
	 * Characterisation: a too-large export is logged as a warning, any other failure
	 * as an error; both mark the report failed with the exception message and notify.
	 *
	 * @return void
	 */
	public function testFailureLogLevelFollowsTheFailureKind(): void {
		$owner = $this->createMock(IUser::class);
		$owner->method('getUID')->willReturn('alice');
		$this->userManager->method('get')->with('alice')->willReturn($owner);
		$this->notificationManager->method('createNotification')->willReturn($this->createMock(INotification::class));
		$this->notificationManager->expects(self::exactly(2))->method('notify');

		$logged = [];
		$logger = $this->createMock(LoggerInterface::class);
		foreach (['warning', 'error'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string $message, array $context) use (&$logged, $level): void {
					$logged[] = [$level, $message, array_keys($context), $context['reportId'] ?? null];
				}
			);
		}

		$service = $this->serviceWith(logger: $logger);
		$this->exportService->method('exportToPdf')->willThrowException(new ExportTooLargeException(rowCount: 9000, maxRows: 5000));
		$this->exportService->method('exportToCsv')->willThrowException(new \RuntimeException('disk gone'));

		$service->runOne(report: $this->makeReport('pdf'));
		$csv = $this->makeReport('csv');
		$service->runOne(report: $csv);

		self::assertSame(
			[
				['warning', '[ScheduledReportService] Export too large', ['file', 'line', 'reportId', 'error'], 7],
				['error', '[ScheduledReportService] Scheduled report run failed', ['file', 'line', 'reportId', 'error'], 7],
			],
			$logged
		);
		self::assertSame('failed', $csv->getLastStatus());
		self::assertSame('disk gone', $csv->getLastError());
	}//end testFailureLogLevelFollowsTheFailureKind()

	/**
	 * The service under test with the given logger.
	 *
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return ScheduledReportService
	 */
	private function serviceWith(LoggerInterface $logger): ScheduledReportService {
		return new ScheduledReportService(
			new ScheduledReportStores($this->mapper, new \OCA\OpenRegister\Db\SchemaCatalog(registers: $this->registerMapper, schemas: $this->schemaMapper, tables: $this->createMock(\OCA\OpenRegister\Db\MagicMapperInterface::class))),
			new ScheduledReportExporters($this->exportService, null, null),
			new ScheduledReportDelivery(
				new ScheduledReportOwnerServices($this->userManager, $this->userSession, $this->rootFolder, $this->notificationManager),
				$this->mailer,
				$this->config
			),
			$logger
		);
	}//end serviceWith()

	public function testMissingOwnerAccountMarksFailedWithoutNotifying(): void {
		$report = $this->makeReport('csv');
		$this->userManager->method('get')->with('alice')->willReturn(null);

		$this->exportService->expects(self::never())->method('exportToCsv');
		// No notification target exists for a deleted owner account.
		$this->notificationManager->expects(self::never())->method('createNotification');

		$this->service->runOne(report: $report);

		self::assertSame('failed', $report->getLastStatus());
	}//end testMissingOwnerAccountMarksFailedWithoutNotifying()

	public function testSessionIsSwappedToOwnerAndRestoredAfterRun(): void {
		$report = $this->makeReport('csv');
		$this->mockOwnerFolder(folderExists: true, fileExists: true);

		$previousUser = $this->createMock(IUser::class);
		$this->userSession->method('getUser')->willReturn($previousUser);

		$setUserCalls = [];
		$this->userSession->expects(self::exactly(2))
			->method('setUser')
			->willReturnCallback(
				function ($user) use (&$setUserCalls, $previousUser): void {
					$setUserCalls[] = ($user === $previousUser) ? 'previous' : 'owner';
				}
			);

		$this->exportService->method('exportToCsv')->willReturnCallback(
			function () use (&$setUserCalls): string {
				$setUserCalls[] = 'export';
				return 'id,name';
			}
		);
		$this->notificationManager->method('createNotification')->willReturn($this->createMock(INotification::class));

		$this->service->runOne(report: $report);

		// First swap to the owner (for RBAC-correct export), export while that
		// session is active, then restore the previously-active session user
		// in the finally block.
		self::assertSame(['owner', 'export', 'previous'], $setUserCalls);
	}//end testSessionIsSwappedToOwnerAndRestoredAfterRun()

	/**
	 * The contract takes any ScheduledReportInterface, but only a stored
	 * ScheduledReport row can run: anything else is refused before the
	 * owner is looked up or an outcome is written.
	 *
	 * @return void
	 */
	public function testRunOneRefusesAReportThatIsNotAStoredRow(): void {
		$this->userManager->expects($this->never())->method('get');
		$this->mapper->expects($this->never())->method('update');
		$this->mapper->expects($this->never())->method('updateReport');
		$this->exportService->expects($this->never())->method($this->anything());

		$this->expectException(InvalidArgumentException::class);

		$this->service->runOne($this->createMock(ScheduledReportInterface::class));
	}//end testRunOneRefusesAReportThatIsNotAStoredRow()
}//end class
