<?php

/**
 * Characterisation tests of the delivered filename, the delivery folder path
 * and the oversize Files fallback of ScheduledReportService.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\ExportProfile;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\ScheduledReportInterface;
use OCA\OpenRegister\Notifications\Db\ScheduledReport;
use OCA\OpenRegister\Notifications\Db\ScheduledReportMapperInterface;
use OCA\OpenRegister\Service\Export\ExportProfileService;
use OCA\OpenRegister\Service\ExportService;
use OCA\OpenRegister\Service\ScheduledReportDelivery;
use OCA\OpenRegister\Service\ScheduledReportMail;
use OCA\OpenRegister\Service\ScheduledReportExporters;
use OCA\OpenRegister\Service\ScheduledReportOwnerServices;
use OCA\OpenRegister\Service\ScheduledReportRun;
use OCA\OpenRegister\Service\ScheduledReportService;
use OCA\OpenRegister\Service\ScheduledReportStores;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IConfig;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Mail\IMailer;
use OCP\Notification\IManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\ScheduledReportService::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Db\ScheduledReport::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Service\ScheduledReportDelivery::class)]
#[UsesClass(\OCA\OpenRegister\Service\ScheduledReportExporters::class)]
#[UsesClass(\OCA\OpenRegister\Service\ScheduledReportOwnerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\ScheduledReportRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ScheduledReportStores::class)]
#[UsesClass(\OCA\OpenRegister\Db\ExportProfile::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
class ScheduledReportServiceFilenameTest extends TestCase {

	private IRootFolder&MockObject $rootFolder;

	private LoggerInterface&MockObject $logger;

	private IMailer&MockObject $mailer;

	protected function setUp(): void {
		parent::setUp();
		$this->rootFolder = $this->createMock(IRootFolder::class);
		$this->logger     = $this->createMock(LoggerInterface::class);
		$this->mailer     = $this->createMock(IMailer::class);
	}//end setUp()

	/**
	 * The service, with or without a profile service.
	 *
	 * @param ExportProfileService|null $profiles The profile service.
	 *
	 * @return ScheduledReportService
	 */
	private function service(?ExportProfileService $profiles = null): ScheduledReportService {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->willReturnCallback(static fn ($key, $default = null) => $default);

		return new ScheduledReportService(
			new ScheduledReportStores(
				$this->createMock(ScheduledReportMapperInterface::class),
				new SchemaCatalog(registers: $this->createMock(RegisterMapper::class), schemas: $this->createMock(SchemaMapper::class), tables: $this->createMock(MagicMapperInterface::class))
			),
			new ScheduledReportExporters($this->createMock(ExportService::class), $profiles, null),
			new ScheduledReportDelivery(
				new ScheduledReportOwnerServices(
					$this->createMock(IUserManager::class),
					$this->createMock(IUserSession::class),
					$this->rootFolder,
					$this->createMock(IManager::class)
				),
				new ScheduledReportMail($this->mailer, $config)
			),
			$this->logger
		);
	}//end service()

	/**
	 * Invoke a private method of the service.
	 *
	 * @param ScheduledReportService $service The service.
	 * @param string                 $method  The method name.
	 * @param array<string, mixed>   $args    Named arguments.
	 *
	 * @return mixed
	 */
	private function call(ScheduledReportService $service, string $method, array $args): mixed {
		return (new ReflectionMethod(ScheduledReportService::class, $method))->invokeArgs($service, $args);
	}//end call()

	/**
	 * A report with a format.
	 *
	 * @param string|null $format The format.
	 *
	 * @return ScheduledReport
	 */
	private function report(?string $format): ScheduledReport {
		$report = new ScheduledReport();
		$report->setId(5);
		$report->setName('Monthly Cases');
		$report->setFormat($format);
		$report->setOwner('alice');
		return $report;
	}//end report()

	/**
	 * An owner double.
	 *
	 * @return IUser
	 */
	private function owner(): IUser {
		$owner = $this->createMock(IUser::class);
		$owner->method('getUID')->willReturn('alice');
		$owner->method('getEMailAddress')->willReturn('alice@example.com');
		return $owner;
	}//end owner()

	/**
	 * Formats and the extension each delivers.
	 *
	 * @return array<string, array{string|null, string}>
	 */
	public static function formats(): array {
		return [
			'csv' => ['csv', 'csv'],
			'pdf' => ['pdf', 'pdf'],
			'excel' => ['excel', 'xlsx'],
			'none' => [null, 'xlsx'],
		];
	}//end formats()

	#[DataProvider('formats')]
	public function testTheFormatNamesTheExtension(?string $format, string $extension): void {
		$date = (new \DateTime())->format('Y-m-d');
		$this->assertSame(
			'monthly-cases_' . $date . '.' . $extension,
			$this->call($this->service(), 'buildFilename', ['report' => $this->report($format)])
		);
	}//end testTheFormatNamesTheExtension()

	public function testAConnectionHealthReportIsADatedCsv(): void {
		$report = $this->report('pdf');
		$report->setKind(ScheduledReportInterface::KIND_CONNECTION_HEALTH);

		$this->assertSame(
			'connection-report-' . (new \DateTime())->format('Y-m-d') . '.csv',
			$this->call($this->service(), 'buildFilename', ['report' => $report])
		);
	}//end testAConnectionHealthReportIsADatedCsv()

	public function testAProfileNamesItsOwnFormat(): void {
		$json = new ExportProfile();
		$json->setFormat('json');
		$profiles = $this->createMock(ExportProfileService::class);
		$profiles->method('find')->with(42)->willReturn($json);

		$report = $this->report('excel');
		$report->setProfileId(42);

		$this->assertStringEndsWith('.json', $this->call($this->service($profiles), 'buildFilename', ['report' => $report]));
	}//end testAProfileNamesItsOwnFormat()

	public function testAProfileWithoutAProfileServiceKeepsTheReportFormat(): void {
		$report = $this->report('csv');
		$report->setProfileId(42);

		$this->assertStringEndsWith('.csv', $this->call($this->service(), 'buildFilename', ['report' => $report]));
	}//end testAProfileWithoutAProfileServiceKeepsTheReportFormat()

	public function testAProfileThatCannotBeReadKeepsTheReportFormatAndIsLogged(): void {
		$profiles = $this->createMock(ExportProfileService::class);
		$profiles->method('find')->willThrowException(new RuntimeException('gone'));
		$this->logger->expects(self::once())->method('warning')->with(
			'[ScheduledReportService] Could not read the profile format for the filename',
			self::callback(static fn (array $context): bool => $context['error'] === 'gone' && $context['reportId'] === 5)
		);

		$report = $this->report('pdf');
		$report->setProfileId(42);

		$this->assertStringEndsWith('.pdf', $this->call($this->service($profiles), 'buildFilename', ['report' => $report]));
	}//end testAProfileThatCannotBeReadKeepsTheReportFormatAndIsLogged()

	/**
	 * Delivery folders and the path they resolve to.
	 *
	 * @return array<string, array{string|null, string}>
	 */
	public static function folders(): array {
		return [
			'default' => [null, 'Reports'],
			'root only' => ['/', 'Reports'],
			'nested' => ['/Exports/Monthly/', 'Exports/Monthly'],
		];
	}//end folders()

	#[DataProvider('folders')]
	public function testTheDeliveryFolderIsTrimmedAndCreatedWhenMissing(?string $configured, string $path): void {
		$folder     = $this->createMock(Folder::class);
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('nodeExists')->with($path)->willReturn(false);
		$userFolder->expects(self::once())->method('newFolder')->with($path);
		$userFolder->method('get')->with($path)->willReturn($folder);
		$this->rootFolder->method('getUserFolder')->with('alice')->willReturn($userFolder);

		$report = $this->report('csv');
		$report->setDeliveryFolder($configured);

		$this->assertSame($folder, $this->call($this->service(), 'deliveryFolder', ['run' => new ScheduledReportRun($report, $this->owner())]));
	}//end testTheDeliveryFolderIsTrimmedAndCreatedWhenMissing()

	/**
	 * @spec openspec/specs/scheduled-report-jobs/spec.md#scenario-delivery-folder-path-traversal-is-rejected
	 */
	public function testAPathTraversalInTheDeliveryFolderIsRejected(): void {
		$userFolder = $this->createMock(Folder::class);
		$userFolder->expects(self::never())->method('newFolder');
		$this->rootFolder->method('getUserFolder')->willReturn($userFolder);

		$report = $this->report('csv');
		$report->setDeliveryFolder('Reports/../../etc');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Delivery folder contains a path-traversal segment and was rejected.');
		$this->call($this->service(), 'deliveryFolder', ['run' => new ScheduledReportRun($report, $this->owner())]);
	}//end testAPathTraversalInTheDeliveryFolderIsRejected()

	public function testAnOversizeExportWhoseFilesFallbackFailsIsNotMailed(): void {
		$this->rootFolder->method('getUserFolder')->willThrowException(new \OCP\Files\NotFoundException('no files'));
		$this->mailer->expects(self::never())->method('send');

		$report = $this->report('csv');
		$report->setRecipients(json_encode(['bob@example.com']));
		$run = new ScheduledReportRun($report, $this->owner());
		$run->filename = 'r.csv';
		$run->export   = ['bytes' => str_repeat('x', (ScheduledReportService::MAX_EMAIL_ATTACHMENT_BYTES + 1)), 'rowCount' => 1];

		$this->assertSame(
			'Export exceeds the email attachment size limit and the Files fallback failed: Owner Nextcloud Files folder unavailable: no files',
			$this->call($this->service(), 'deliverToEmail', ['run' => $run])
		);
	}//end testAnOversizeExportWhoseFilesFallbackFailsIsNotMailed()
}//end class
