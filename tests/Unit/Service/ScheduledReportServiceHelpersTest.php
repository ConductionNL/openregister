<?php

/**
 * Unit tests for ScheduledReportService's lookup, export and delivery helpers.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Notifications\Db\ScheduledReport;
use OCA\OpenRegister\Notifications\Db\ScheduledReportMapperInterface;
use OCA\OpenRegister\Service\ExportService;
use OCA\OpenRegister\Service\ScheduledReportDelivery;
use OCA\OpenRegister\Service\ScheduledReportMail;
use OCA\OpenRegister\Service\ScheduledReportExporters;
use OCA\OpenRegister\Service\ScheduledReportMailText;
use OCA\OpenRegister\Service\ScheduledReportNotice;
use OCA\OpenRegister\Service\ScheduledReportOwnerServices;
use OCA\OpenRegister\Service\ScheduledReportRun;
use OCA\OpenRegister\Service\ScheduledReportService;
use OCA\OpenRegister\Service\ScheduledReportStores;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\IConfig;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\L10N\IFactory;
use OCP\Mail\IMailer;
use OCP\Notification\IManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\ScheduledReportService::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Db\ScheduledReport::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectExportRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\ScheduledReportDelivery::class)]
#[UsesClass(\OCA\OpenRegister\Service\ScheduledReportExportQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\ScheduledReportExporters::class)]
#[UsesClass(\OCA\OpenRegister\Service\ScheduledReportNotice::class)]
#[UsesClass(\OCA\OpenRegister\Service\ScheduledReportOwnerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\ScheduledReportRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ScheduledReportStores::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\ScheduledReportMailText::class)]
class ScheduledReportServiceHelpersTest extends TestCase {

	/** @var ScheduledReportMapperInterface&MockObject */
	private ScheduledReportMapperInterface $mapper;

	/** @var RegisterMapper&MockObject */
	private RegisterMapper $registers;

	/** @var SchemaMapper&MockObject */
	private SchemaMapper $schemas;

	/** @var ExportService&MockObject */
	private ExportService $export;

	/** @var IRootFolder&MockObject */
	private IRootFolder $rootFolder;

	/** @var IManager&MockObject */
	private IManager $notifications;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	/** @var IFactory&MockObject */
	private IFactory $l10nFactory;

	private ScheduledReportService $service;

	/**
	 * Build the service with mocked stores, exporters and delivery services.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->mapper = $this->createMock(ScheduledReportMapperInterface::class);
		$this->registers = $this->createMock(RegisterMapper::class);
		$this->schemas = $this->createMock(SchemaMapper::class);
		$this->export = $this->createMock(ExportService::class);
		$this->rootFolder = $this->createMock(IRootFolder::class);
		$this->notifications = $this->createMock(IManager::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->l10nFactory = $this->createMock(IFactory::class);

		$this->service = new ScheduledReportService(
			new ScheduledReportStores(
				$this->mapper,
				new SchemaCatalog(registers: $this->registers, schemas: $this->schemas, tables: $this->createMock(MagicMapperInterface::class))
			),
			new ScheduledReportExporters($this->export),
			new ScheduledReportDelivery(
				new ScheduledReportOwnerServices(
					$this->createMock(IUserManager::class),
					$this->createMock(IUserSession::class),
					$this->rootFolder,
					$this->notifications
				),
				new ScheduledReportMail($this->createMock(IMailer::class), $this->createMock(IConfig::class)),
				null,
				$this->l10nFactory
			),
			$this->logger
		);
	}//end setUp()

	/**
	 * Invoke a private method of the service.
	 *
	 * @param string $method The method name
	 * @param array  $args   Named arguments
	 *
	 * @return mixed The return value.
	 */
	private function call(string $method, array $args) {
		return (new ReflectionMethod(ScheduledReportService::class, $method))->invokeArgs($this->service, $args);
	}//end call()

	/**
	 * A report with the given format and name.
	 *
	 * @param string|null $format The export format
	 * @param string      $name   The report name
	 *
	 * @return ScheduledReport The report.
	 */
	private function report(?string $format, string $name = 'Monthly cases'): ScheduledReport {
		$report = new ScheduledReport();
		$report->setId(5);
		$report->setName($name);
		$report->setFormat($format);
		$report->setRegisterId(3);
		$report->setOwner('alice');
		return $report;
	}//end report()

	/**
	 * An owner double with a uid.
	 *
	 * @return IUser The owner.
	 */
	private function owner(): IUser {
		$owner = $this->createMock(IUser::class);
		$owner->method('getUID')->willReturn('alice');
		return $owner;
	}//end owner()

	/**
	 * The lookups pass straight through to the mapper.
	 *
	 * @return void
	 */
	public function testLookupsDelegateToTheMapper(): void {
		$report = $this->report('csv');
		$this->mapper->expects($this->once())->method('find')->with(5)->willReturn($report);
		$this->mapper->expects($this->once())->method('findByOwner')->with('alice')->willReturn([$report]);
		$this->mapper->expects($this->once())->method('findAll')->willReturn([$report, $report]);

		$this->assertSame($report, $this->service->find(5));
		$this->assertSame([$report], $this->service->findForOwner('alice'));
		$this->assertSame([$report, $report], $this->service->findAllForAdmin());
	}//end testLookupsDelegateToTheMapper()

	/**
	 * A connection-health or template payload without a name is refused.
	 *
	 * @return void
	 */
	public function testConnectionHealthWithoutANameIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('A name is required.');
		$this->call('validateConnectionHealth', ['data' => ['name' => '']]);
	}//end testConnectionHealthWithoutANameIsRefused()

	/**
	 * A template payload without a name is refused.
	 *
	 * @return void
	 */
	public function testTemplateReportWithoutANameIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('A name is required.');
		$this->call('validateTemplateReport', ['data' => []]);
	}//end testTemplateReportWithoutANameIsRefused()

	/**
	 * Template options are refused when this instance has no template reports.
	 *
	 * @return void
	 */
	public function testTemplateOptionsAreRefusedWithoutTemplateReports(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Report templates are not available on this instance.');
		$this->call('templateOptions', ['options' => ['templateId' => 't']]);
	}//end testTemplateOptionsAreRefusedWithoutTemplateReports()

	/**
	 * Recipients normalise to trimmed unique strings; non-arrays and non-strings drop out.
	 *
	 * @return void
	 */
	public function testRecipientsNormaliseAndDropNonStrings(): void {
		$this->assertSame([], $this->call('normalizeRecipients', ['recipients' => 'a@x.nl']));
		$this->assertSame(
			['a@x.nl', 'b@x.nl'],
			$this->call('normalizeRecipients', ['recipients' => [' a@x.nl ', 7, 'a@x.nl', '', 'b@x.nl']])
		);
	}//end testRecipientsNormaliseAndDropNonStrings()

	/**
	 * A non-numeric value coerces to null, a numeric one to its int.
	 *
	 * @return void
	 */
	public function testCoerceNullableIntRefusesNonNumericValues(): void {
		$this->assertNull($this->call('coerceNullableInt', ['value' => 'abc']));
		$this->assertNull($this->call('coerceNullableInt', ['value' => '']));
		$this->assertSame(12, $this->call('coerceNullableInt', ['value' => '12']));
	}//end testCoerceNullableIntRefusesNonNumericValues()

	/**
	 * An excel export writes xlsx bytes and counts the data rows of every sheet.
	 *
	 * @return void
	 */
	public function testExcelExportWritesXlsxAndCountsRowsOfEverySheet(): void {
		$spreadsheet = new Spreadsheet();
		$spreadsheet->getActiveSheet()->fromArray([['id'], [1], [2]]);
		$second = $spreadsheet->createSheet();
		$second->fromArray([['id'], [3]]);
		$this->registers->method('find')->willReturn(new \OCA\OpenRegister\Db\Register());
		$this->export->expects($this->once())->method('exportToExcel')->willReturn($spreadsheet);

		$result = $this->call('runExport', ['report' => $this->report('excel'), 'owner' => $this->owner()]);

		$this->assertSame(3, $result['rowCount']);
		$this->assertStringStartsWith('PK', $result['bytes']);
	}//end testExcelExportWritesXlsxAndCountsRowsOfEverySheet()

	/**
	 * A pdf export carries the row count of a secondary excel export.
	 *
	 * @return void
	 */
	public function testPdfExportCountsRowsThroughASecondaryExcelExport(): void {
		$spreadsheet = new Spreadsheet();
		$spreadsheet->getActiveSheet()->fromArray([['id'], [1], [2]]);
		$this->registers->method('find')->willReturn(new \OCA\OpenRegister\Db\Register());
		$this->export->expects($this->once())->method('exportToPdf')->willReturn('%PDF');
		$this->export->expects($this->once())->method('exportToExcel')->willReturn($spreadsheet);

		$this->assertSame(
			['bytes' => '%PDF', 'rowCount' => 2],
			$this->call('runExport', ['report' => $this->report('pdf'), 'owner' => $this->owner()])
		);
	}//end testPdfExportCountsRowsThroughASecondaryExcelExport()

	/**
	 * When the secondary row count fails, the pdf still delivers with zero rows and a debug line.
	 *
	 * @return void
	 */
	public function testPdfRowCountFailureFallsBackToZero(): void {
		$this->registers->method('find')->willReturn(new \OCA\OpenRegister\Db\Register());
		$this->export->method('exportToPdf')->willReturn('%PDF');
		$this->export->method('exportToExcel')->willThrowException(new RuntimeException('too big'));
		$this->logger->expects($this->once())->method('debug')
			->with(
				'[ScheduledReportService] Could not derive pdf export row count for email body',
				$this->callback(static fn (array $context): bool => $context['error'] === 'too big')
			);

		$this->assertSame(
			['bytes' => '%PDF', 'rowCount' => 0],
			$this->call('runExport', ['report' => $this->report('pdf'), 'owner' => $this->owner()])
		);
	}//end testPdfRowCountFailureFallsBackToZero()

	/**
	 * A connection-health report cannot run when the connection report kind is not wired in.
	 *
	 * @return void
	 */
	public function testConnectionReportIsRefusedWhenUnavailable(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The connection report is not available on this instance.');
		$this->call('runConnectionReport', ['report' => $this->report('csv')]);
	}//end testConnectionReportIsRefusedWhenUnavailable()

	/**
	 * The filename takes the pdf extension and falls back to "report" for a name without letters.
	 *
	 * @return void
	 */
	public function testFilenameUsesPdfExtensionAndFallsBackToReport(): void {
		$date = (new \DateTime())->format('Y-m-d');
		$this->assertSame('report_' . $date . '.pdf', $this->call('buildFilename', ['report' => $this->report('pdf', '!!!')]));
	}//end testFilenameUsesPdfExtensionAndFallsBackToReport()

	/**
	 * Files delivery fails when the owner has no Files folder.
	 *
	 * @return void
	 */
	public function testFilesDeliveryFailsWithoutAnOwnerFolder(): void {
		$this->rootFolder->method('getUserFolder')->with('alice')->willThrowException(new NotFoundException('gone'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Owner Nextcloud Files folder unavailable: gone');
		$this->call('deliverToFiles', ['run' => new ScheduledReportRun($this->report('csv'), $this->owner())]);
	}//end testFilesDeliveryFailsWithoutAnOwnerFolder()

	/**
	 * Files delivery refuses a delivery folder that is a file.
	 *
	 * @return void
	 */
	public function testFilesDeliveryRefusesAFolderThatIsAFile(): void {
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('nodeExists')->with('Reports')->willReturn(true);
		$userFolder->method('get')->with('Reports')->willReturn($this->createMock(File::class));
		$this->rootFolder->method('getUserFolder')->willReturn($userFolder);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Delivery folder Reports is a file, not a folder.');
		$this->call('deliverToFiles', ['run' => new ScheduledReportRun($this->report('csv'), $this->owner())]);
	}//end testFilesDeliveryRefusesAFolderThatIsAFile()

	/**
	 * Files delivery refuses to overwrite a report filename that is a folder.
	 *
	 * @return void
	 */
	public function testFilesDeliveryRefusesAReportNameThatIsAFolder(): void {
		$run = new ScheduledReportRun($this->report('csv'), $this->owner());
		$run->filename = 'r.csv';
		$folder = $this->createMock(Folder::class);
		$folder->method('nodeExists')->with('r.csv')->willReturn(true);
		$folder->method('get')->with('r.csv')->willReturn($this->createMock(Folder::class));
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('nodeExists')->willReturn(true);
		$userFolder->method('get')->willReturn($folder);
		$this->rootFolder->method('getUserFolder')->willReturn($userFolder);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Report file r.csv is a folder, not a file.');
		$this->call('deliverToFiles', ['run' => $run]);
	}//end testFilesDeliveryRefusesAReportNameThatIsAFolder()

	/**
	 * The email body names the register and schema by id when their lookups fail.
	 *
	 * @return void
	 */
	public function testEmailBodyFallsBackToIdsWhenLookupsFail(): void {
		$report = $this->report('csv');
		$report->setSchemaId(9);
		$this->registers->method('find')->willThrowException(new RuntimeException('no register'));
		$this->schemas->method('find')->willThrowException(new RuntimeException('no schema'));

		$run = new ScheduledReportRun(report: $report, owner: $this->createMock(IUser::class));
		$run->export['rowCount'] = 2;

		$lines = $this->call('buildEmailBodyLines', ['run' => $run, 'l10n' => null]);

		$this->assertSame('Source: register 3 / schema 9.', $lines[1]);
	}//end testEmailBodyFallsBackToIdsWhenLookupsFail()

	/**
	 * Without a translator the delivered line takes the English singular for one row and the plural otherwise.
	 *
	 * @return void
	 */
	public function testTheDeliveredLineCountsRowsInEnglishWithoutATranslator(): void {
		$this->assertSame(
			'Your scheduled report "100% cases" ran and delivered 1 row.',
			(new ScheduledReportMailText(l10n: null))->delivered(rowCount: 1, reportName: '100% cases')
		);
		$this->assertSame(
			'Your scheduled report "100% cases" ran and delivered 0 rows.',
			(new ScheduledReportMailText(l10n: null))->delivered(rowCount: 0, reportName: '100% cases')
		);
	}//end testTheDeliveredLineCountsRowsInEnglishWithoutATranslator()

	/**
	 * A failing language lookup leaves the mail untranslated.
	 *
	 * @return void
	 */
	public function testMailL10nIsNullWhenTheLanguageLookupFails(): void {
		$this->l10nFactory->expects($this->once())->method('getUserLanguage')->willThrowException(new RuntimeException('x'));
		$this->assertNull($this->call('mailL10n', ['owner' => $this->owner()]));
	}//end testMailL10nIsNullWhenTheLanguageLookupFails()

	/**
	 * Pdf maps to its mime type; sizes below a megabyte render as KB or B.
	 *
	 * @return void
	 */
	public function testMimeTypeAndHumanFileSize(): void {
		$this->assertSame('application/pdf', $this->call('mimeTypeFor', ['format' => 'pdf']));
		$this->assertSame('2.0KB', $this->call('humanFileSize', ['bytes' => 2048]));
		$this->assertSame('512B', $this->call('humanFileSize', ['bytes' => 512]));
	}//end testMimeTypeAndHumanFileSize()

	/**
	 * A failed outcome write is logged, not thrown.
	 *
	 * @return void
	 */
	public function testAFailedOutcomeWriteIsLogged(): void {
		$report = $this->report('csv');
		$this->mapper->method('update')->willThrowException(new RuntimeException('db down'));
		$this->logger->expects($this->once())->method('error')
			->with(
				'[ScheduledReportService] Failed to persist run outcome',
				$this->callback(static fn (array $context): bool => $context['reportId'] === 5 && $context['error'] === 'db down')
			);

		$this->call('markFailed', ['report' => $report, 'error' => 'boom']);

		$this->assertSame('failed', $report->getLastStatus());
	}//end testAFailedOutcomeWriteIsLogged()

	/**
	 * A report without an owner sends no notification.
	 *
	 * @return void
	 */
	public function testNoNotificationWithoutAnOwner(): void {
		$report = $this->report('csv');
		$report->setOwner(null);
		$this->notifications->expects($this->never())->method('createNotification');

		$this->call('notifyOwner', ['report' => $report, 'notice' => new ScheduledReportNotice('s', [])]);
	}//end testNoNotificationWithoutAnOwner()

	/**
	 * A failing notification is logged as a warning.
	 *
	 * @return void
	 */
	public function testAFailingNotificationIsLogged(): void {
		$this->notifications->method('createNotification')->willThrowException(new RuntimeException('no notifier'));
		$this->logger->expects($this->once())->method('warning')
			->with(
				'[ScheduledReportService] Failed to send outcome notification',
				$this->callback(static fn (array $context): bool => $context['error'] === 'no notifier')
			);

		$this->call('notifyOwner', ['report' => $this->report('csv'), 'notice' => new ScheduledReportNotice('s', [])]);
	}//end testAFailingNotificationIsLogged()
}//end class
