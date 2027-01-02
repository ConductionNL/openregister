<?php

/**
 * RegisterDownloads: the register and schema downloads.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Controller\Support\LazyObjectTransfer;
use OCA\OpenRegister\Controller\Support\ObjectTransfer;
use OCA\OpenRegister\Controller\Support\RegisterExchange;
use OCA\OpenRegister\Controller\Support\RegisterIntegrations;
use OCA\OpenRegister\Controller\Support\RegisterMappers;
use OCA\OpenRegister\Controller\Support\RegisterServices;
use OCA\OpenRegister\Controller\Support\RegisterDownloads;
use OCA\OpenRegister\Controller\Support\RegistersControllerServices;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\ExportTooLargeException;
use OCA\OpenRegister\Exception\OfficeServerRequiredException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectExportRequest;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Kernel\Contracts\GitHubClientInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectExporterInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectImporterInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterBundlesInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\MigrationPackDefinitionsInterface;
use OCA\OpenRegister\Service\OasService;
use OCA\OpenRegister\Service\RegisterService;
use OCA\OpenRegister\Service\Registers\RegisterCacheHandler;
use OCA\OpenRegister\Service\Serializer\RegisterSerializer;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Each download asks the exporter for the register (and schema) as the signed-in user, and is named by slug and time.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\RegisterDownloads::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\LazyObjectTransfer::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectTransfer::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RegisterIntegrations::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RegisterExchange::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RegisterMappers::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RegisterServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RegistersControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ExportTooLargeException::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectExportRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Serializer\RegisterSerializer::class)]
#[UsesClass(\OCA\OpenRegister\Exception\OfficeServerRequiredException::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class RegisterDownloadsTest extends TestCase {
	/**
	 * The exporter double.
	 *
	 * @var ObjectExporterInterface&MockObject
	 */
	private ObjectExporterInterface&MockObject $exporter;

	/**
	 * The signed-in user.
	 *
	 * @var IUser
	 */
	private IUser $user;

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface
	 */
	private LoggerInterface $logger;

	/**
	 * The GitHub client double.
	 *
	 * @var GitHubClientInterface
	 */
	private GitHubClientInterface $github;

	/**
	 * The OAS service double.
	 *
	 * @var OasService
	 */
	private OasService $oas;

	protected function setUp(): void {
		$this->exporter = $this->createMock(ObjectExporterInterface::class);
		$this->user     = $this->createMock(IUser::class);
	}

	private function downloads(): RegisterDownloads {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($this->user);
		$schemas = $this->createMock(SchemaMapper::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->github = $this->createMock(GitHubClientInterface::class);
		$this->oas    = $this->createMock(OasService::class);
		return new RegisterDownloads(
			new RegistersControllerServices(
				session: new ControllerSession(
					userSession: $session,
					groupManager: $this->createMock(IGroupManager::class),
					logger: $this->logger,
				),
				mappers: new RegisterMappers(
					catalog: new SchemaCatalog(
						registers: $this->createMock(RegisterMapper::class),
						schemas: $schemas,
						tables: $this->createMock(MagicMapper::class),
					),
					auditTrailMapper: $this->createMock(AuditTrailMapper::class),
				),
				registers: new RegisterServices(
					registerService: $this->createMock(RegisterService::class),
					registerCacheHandler: $this->createMock(RegisterCacheHandler::class),
					registerSerializer: new RegisterSerializer($schemas, $this->createMock(LoggerInterface::class)),
					migrationPacks: $this->createMock(MigrationPackDefinitionsInterface::class),
				),
				exchange: new RegisterExchange(
					integrations: new RegisterIntegrations(
						bundles: $this->createMock(RegisterBundlesInterface::class),
						githubService: $this->github,
						oasService: $this->oas,
						container: $this->createMock(ContainerInterface::class),
					),
					transfer: LazyObjectTransfer::holding(transfer: new ObjectTransfer(
						exportService: $this->exporter,
						importService: $this->createMock(ObjectImporterInterface::class),
					)),
				),
			)
		);
	}

	private function register(?string $slug): Register {
		$register = new Register();
		$register->setSlug($slug);
		return $register;
	}

	private function schema(?string $slug): Schema {
		$schema = new Schema();
		$schema->setSlug($slug);
		return $schema;
	}

	private function asks(Register $register, ?Schema $schema): callable {
		return fn (ObjectExportRequest $request): bool => $request->register === $register && $request->schema === $schema
			&& $request->currentUser === $this->user;
	}

	private function filename(DataDownloadResponse $response): string {
		preg_match('/filename="?([^";]+)"?/', $response->getHeaders()['Content-Disposition'], $match);
		return $match[1];
	}

	public function testTheCsvIsNamedByRegisterAndSchemaSlug(): void {
		$register = $this->register('zaken');
		$schema   = $this->schema('zaak');
		$this->exporter->expects($this->once())->method('exportToCsv')->with($this->callback($this->asks($register, $schema)))->willReturn("a,b
");

		$response = $this->downloads()->csv($register, $schema);
		$this->assertSame("a,b
", $response->render());
		$this->assertSame('text/csv', $response->getHeaders()['Content-Type']);
		$this->assertMatchesRegularExpression('/^zaken_zaak_\d{4}-\d{2}-\d{2}_\d{6}\.csv$/', $this->filename($response));
	}

	public function testSlugsFallBackToRegisterAndSchema(): void {
		$this->exporter->method('exportToCsv')->willReturn('');
		$response = $this->downloads()->csv($this->register(null), $this->schema(null));
		$this->assertMatchesRegularExpression('/^register_schema_.*\.csv$/', $this->filename($response));
	}

	public function testTheExcelFileIsTheWholeRegister(): void {
		$register = $this->register('zaken');
		$this->exporter->expects($this->once())->method('exportToExcel')->with($this->callback($this->asks($register, null)))
			->willReturn(new Spreadsheet());

		$response = $this->downloads()->excel($register);
		$this->assertStringStartsWith('PK', $response->render());
		$this->assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $response->getHeaders()['Content-Type']);
		$this->assertMatchesRegularExpression('/^zaken_\d{4}-\d{2}-\d{2}_\d{6}\.xlsx$/', $this->filename($response));
	}

	public function testThePdfIsDownloadedOrRefused(): void {
		$register = $this->register('zaken');
		$schema   = $this->schema('zaak');
		$this->exporter->method('exportToPdf')->with($this->callback($this->asks($register, $schema)))->willReturn('%PDF-1.7');
		$response = $this->downloads()->pdf($register, $schema);
		$this->assertInstanceOf(DataDownloadResponse::class, $response);
		$this->assertSame('application/pdf', $response->getHeaders()['Content-Type']);
		$this->assertMatchesRegularExpression('/^zaken_zaak_.*\.pdf$/', $this->filename($response));
	}

	public function testATooLargePdfIsRefusedWithTheCounts(): void {
		$this->exporter->method('exportToPdf')->willThrowException(new ExportTooLargeException(1200, 1000));
		$response = $this->downloads()->pdf($this->register('r'), $this->schema('s'));
		$this->assertSame(400, $response->getStatus());
		$data = $response->getData();
		$this->assertSame('export_too_large', $data['error']);
		$this->assertSame(1200, $data['rowCount']);
		$this->assertSame(1000, $data['maxRows']);
		$this->assertStringContainsString('1200', $data['message']);
	}

	public function testAPdfWithoutAnOfficeServerIs501(): void {
		$this->exporter->method('exportToPdf')->willThrowException(new OfficeServerRequiredException());
		$response = $this->downloads()->pdf($this->register('r'), $this->schema('s'));
		$this->assertSame(501, $response->getStatus());
		$this->assertSame((new OfficeServerRequiredException())->toResponseData(), $response->getData());
	}

	public function testTheTemplatesAreNamedBySchema(): void {
		$register = $this->register('zaken');
		$schema   = $this->schema('zaak');
		$this->exporter->method('buildTemplateCsv')->with(
			$this->callback(
				fn (ObjectExportRequest $request): bool => $request->register === $register && $request->schema instanceof Schema
					&& $request->currentUser === $this->user
			)
		)->willReturn('titel');
		$this->exporter->method('buildTemplateSpreadsheet')->with($this->callback($this->asks($register, $schema)))->willReturn(new Spreadsheet());

		$csv = $this->downloads()->templateCsv($register, $schema);
		$this->assertSame('zaak_template.csv', $this->filename($csv));
		$this->assertSame('titel', $csv->render());

		$xlsx = $this->downloads()->templateXlsx($register, $schema);
		$this->assertSame('zaak_template.xlsx', $this->filename($xlsx));
		$this->assertStringStartsWith('PK', $xlsx->render());

		$this->assertSame('schema_template.csv', $this->filename($this->downloads()->templateCsv($register, $this->schema(null))));
	}
}
