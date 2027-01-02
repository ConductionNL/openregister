<?php

/**
 * Tests a scheduled report of the report-template kind end to end through
 * ScheduledReportService: creating one, and a run that renders the template
 * and writes the file into the owner's Files.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-scheduled-report-generation
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Notifications\Db\ScheduledReport;
use OCA\OpenRegister\Notifications\Db\ScheduledReportMapper;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use OCA\OpenRegister\Search\Service\Reporting\ScheduledTemplateReport;
use OCA\OpenRegister\Service\ExportService;
use OCA\OpenRegister\Service\ScheduledReportDelivery;
use OCA\OpenRegister\Service\ScheduledReportMail;
use OCA\OpenRegister\Service\ScheduledReportExporters;
use OCA\OpenRegister\Service\ScheduledReportKinds;
use OCA\OpenRegister\Service\ScheduledReportOwnerServices;
use OCA\OpenRegister\Service\ScheduledReportService;
use OCA\OpenRegister\Service\ScheduledReportStores;
use OCP\Files\File;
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

final class ScheduledReportTemplateRunTest extends TestCase {

	private IRootFolder&MockObject $rootFolder;

	private ReportTemplateGenerator&MockObject $generator;

	private ExportService&MockObject $exportService;

	/**
	 * Builds the service with or without the template kind wired in.
	 *
	 * @param bool $withTemplates Whether the kind is available.
	 *
	 * @return ScheduledReportService
	 */
	private function service(bool $withTemplates = true): ScheduledReportService {
		$mapper = $this->createMock(ScheduledReportMapper::class);
		$mapper->method('update')->willReturnArgument(0);
		$mapper->method('insert')->willReturnArgument(0);
		$mapper->method('newReport')->willReturnCallback(static fn (): ScheduledReport => new ScheduledReport());
		$this->rootFolder = $this->createMock(IRootFolder::class);
		$this->generator = $this->createMock(ReportTemplateGenerator::class);
		$this->exportService = $this->createMock(ExportService::class);

		$template = new ObjectEntity();
		$template->setObject(['title' => 'Meldingen', 'sections' => [['type' => 'total']]]);
		$finder = $this->createMock(MagicObjectFinderInterface::class);
		$finder->method('find')->willReturn($template);

		$owner = $this->createMock(IUser::class);
		$owner->method('getUID')->willReturn('alice');
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->with('alice')->willReturn($owner);
		$notifications = $this->createMock(IManager::class);
		$notifications->method('createNotification')->willReturn($this->createMock(INotification::class));
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->willReturnCallback(static fn ($key, $default = null) => $default);

		$templateReports = null;
		if ($withTemplates === true) {
			$templateReports = new ScheduledTemplateReport(generator: $this->generator, objectMapper: $finder);
		}

		return new ScheduledReportService(
			new ScheduledReportStores(
				$mapper,
				new \OCA\OpenRegister\Db\SchemaCatalog(
					registers: $this->createMock(RegisterMapper::class),
					schemas: $this->createMock(SchemaMapper::class),
					tables: $this->createMock(\OCA\OpenRegister\Db\MagicMapperInterface::class)
				)
			),
			new ScheduledReportExporters($this->exportService, null, null, new ScheduledReportKinds(templateReports: $templateReports)),
			new ScheduledReportDelivery(
				new ScheduledReportOwnerServices($users, $this->createMock(IUserSession::class), $this->rootFolder, $notifications),
				new ScheduledReportMail($this->createMock(IMailer::class), $config)
			),
			$this->createMock(LoggerInterface::class)
		);
	}//end service()

	/**
	 * A stored report-template report.
	 *
	 * @param string $format The format in its options.
	 *
	 * @return ScheduledReport
	 */
	private function report(string $format = 'pdf'): ScheduledReport {
		$report = new ScheduledReport();
		$report->setOwner('alice');
		$report->setName('Wekelijks meldingen rapport');
		$report->setKind('report-template');
		$report->setOptions(json_encode(['templateId' => 'meldingen-week', 'period' => 'previous-week', 'format' => $format]));
		$report->setFormat($format);
		$report->setScheduleType('weekly');
		$report->setScheduleHour(8);
		$report->setScheduleDayOfWeek(1);
		$report->setDeliveryFolder('Reports/Meldingen/');
		$report->setDeliveryMode('files');
		$report->setEnabled(true);
		return $report;
	}//end report()

	public function testCreatingATemplateReportNeedsNoRegister(): void {
		$report = $this->service()->create(
			data: [
				'name'              => 'Wekelijks meldingen rapport',
				'kind'              => 'report-template',
				'scheduleType'      => 'weekly',
				'scheduleHour'      => 8,
				'scheduleDayOfWeek' => 1,
				'deliveryFolder'    => 'Reports/Meldingen/',
				'options'           => ['templateId' => 'meldingen-week', 'period' => 'previous-week'],
			],
			ownerUid: 'alice'
		);

		$this->assertSame('report-template', $report->getKind());
		$this->assertNull($report->getRegisterId());
		$this->assertSame('pdf', $report->getFormat());
		$this->assertSame('files', $report->getDeliveryMode());
		$this->assertSame(
			['templateId' => 'meldingen-week', 'period' => 'previous-week', 'format' => 'pdf'],
			$report->getOptionsArray()
		);
	}//end testCreatingATemplateReportNeedsNoRegister()

	public function testCreatingATemplateReportWithoutATemplateIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('templateId');

		$this->service()->create(
			data: ['name' => 'Geen sjabloon', 'kind' => 'report-template', 'scheduleType' => 'daily', 'scheduleHour' => 2],
			ownerUid: 'alice'
		);
	}//end testCreatingATemplateReportWithoutATemplateIsRefused()

	public function testARunWritesTheRenderedTemplateIntoTheDeliveryFolder(): void {
		$service = $this->service();
		$this->generator->expects($this->once())->method('generate')
			->with($this->anything(), $this->anything(), 'ods')
			->willReturn(['mime' => 'application/vnd.oasis.opendocument.spreadsheet', 'filename' => 'x.ods', 'bytes' => 'ODS-BYTES']);
		$this->exportService->expects($this->never())->method($this->anything());

		$written = [];
		$folder = $this->createMock(Folder::class);
		$folder->method('nodeExists')->willReturn(false);
		$folder->method('newFile')->willReturnCallback(
			function (string $path, $content) use (&$written): File {
				$written[] = [$path, $content];
				return $this->createMock(File::class);
			}
		);
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('nodeExists')->with('Reports/Meldingen')->willReturn(true);
		$userFolder->method('get')->with('Reports/Meldingen')->willReturn($folder);
		$this->rootFolder->method('getUserFolder')->with('alice')->willReturn($userFolder);

		$report = $this->report(format: 'ods');
		$service->runOne(report: $report);

		$this->assertSame('success', $report->getLastStatus());
		$this->assertCount(1, $written);
		$this->assertMatchesRegularExpression('/^wekelijks-meldingen-rapport_\d{4}-\d{2}-\d{2}\.ods$/', $written[0][0]);
		$this->assertSame('ODS-BYTES', $written[0][1]);
	}//end testARunWritesTheRenderedTemplateIntoTheDeliveryFolder()

	public function testWithoutTheKindWiredInTheRunFails(): void {
		$service = $this->service(withTemplates: false);
		$this->rootFolder->expects($this->never())->method('getUserFolder');
		$report = $this->report();

		$service->runOne(report: $report);

		$this->assertSame('failed', $report->getLastStatus());
		$this->assertSame('Report templates are not available on this instance.', $report->getLastError());
	}//end testWithoutTheKindWiredInTheRunFails()
}//end class
