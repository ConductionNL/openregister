<?php

/**
 * The export fails closed, and its bookkeeping never fails the export.
 *
 * The export verb and the public grant are judged by services resolved from
 * the container; a container that cannot produce them refuses the export
 * with 503 instead of exporting without a check. The audit recorder and the
 * run recorder are the opposite: when they cannot be reached the export is
 * still served and a warning is logged. TSV is served and recorded like CSV.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ObjectExportController;
use OCA\OpenRegister\Controller\Support\ObjectExportCaller;
use OCA\OpenRegister\Controller\Support\ObjectExportLookups;
use OCA\OpenRegister\Controller\Support\ObjectExportServices;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Export\ExportAuditRecorderInterface;
use OCA\OpenRegister\Service\Export\ExportRefusedException;
use OCA\OpenRegister\Service\Export\ExportRightServiceInterface;
use OCA\OpenRegister\Service\Export\ExportRunRecorder;
use OCA\OpenRegister\Service\ExportService;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\OpenRegister\Service\Export\ExportCompletion;
use OCA\OpenRegister\Exception\RefusalAnswer;

/**
 * Fail-closed rights and fail-open bookkeeping of ObjectExportController::export().
 */
#[CoversClass(\OCA\OpenRegister\Controller\ObjectExportController::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ExportServiceLookup::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ExportCall::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ExportRowCount::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ExportRunLog::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ObjectExportBookkeeping::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\SpreadsheetExportFormats::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ObjectExportFormats::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\PublicObjectExport::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ObjectExportGate::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ObjectExportDesk::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectExport::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ServedExport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Export\ExportRefusedException::class)]
#[UsesClass(\OCA\OpenRegister\Exception\RuleRefusedException::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectExportRequest::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Export\ExportRunContent::class)]
#[UsesClass(\OCA\OpenRegister\Service\Export\ExportRunFile::class)]
#[UsesClass(\OCA\OpenRegister\Service\Export\ExportRunOrigin::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\PurposeRefusedException::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectExportCaller::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectExportLookups::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectExportServices::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Export\ExportCompletion::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Export\ExportScope::class)]
class ObjectExportControllerFailClosedTest extends TestCase {

	/**
	 * The request, mocked.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * The container, mocked.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * The session, mocked.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $userSession;

	/**
	 * The export writer, mocked.
	 *
	 * @var ExportService&MockObject
	 */
	private ExportService&MockObject $exportService;

	/**
	 * The object service, mocked.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objectService;

	/**
	 * The logger, mocked.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The controller under test.
	 *
	 * @var ObjectExportController
	 */
	private ObjectExportController $controller;

	/**
	 * Build the controller; the register and schema resolve.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->request       = $this->createMock(IRequest::class);
		$this->container     = $this->createMock(ContainerInterface::class);
		$this->userSession   = $this->createMock(IUserSession::class);
		$this->exportService = $this->createMock(ExportService::class);
		$this->objectService = $this->createMock(ObjectService::class);
		$this->logger        = $this->createMock(LoggerInterface::class);

		$this->objectService->method('setRegister')->willReturnSelf();
		$this->objectService->method('setSchema')->willReturnSelf();

		$this->controller = new ObjectExportController(
			request: $this->request,
			services: new ObjectExportServices(
				export: new ObjectExportCaller(
					userSession: $this->userSession,
					exportService: $this->exportService
				),
				lookup: new ObjectExportLookups(
					container: $this->container,
					logger: $this->logger
				)
			)
		);
	}//end setUp()

	/**
	 * Resolve the register and schema as the given entities.
	 *
	 * @return void
	 */
	private function resolvable(): void {
		$register = new Register();
		$register->setId(1);
		$register->setSlug('zaken');
		$schema = new Schema();
		$schema->setId(2);
		$schema->setSlug('zaak');
		$this->objectService->method('getCurrentRegisterEntity')->willReturn($register);
		$this->objectService->method('getCurrentSchemaEntity')->willReturn($schema);
	}//end resolvable()

	/**
	 * Ask for this format.
	 *
	 * @param string $format The format.
	 *
	 * @return void
	 */
	private function asking(string $format): void {
		$this->request->method('getParams')->willReturn(['format' => $format]);
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($key === 'format' ? $format : $default)
		);
	}//end asking()

	/**
	 * Sign a user in.
	 *
	 * @return void
	 */
	private function signedIn(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('behandelaar');
		$this->userSession->method('getUser')->willReturn($user);
	}//end signedIn()

	/**
	 * The container answers from this map and throws for anything else.
	 *
	 * @param array<string, object> $services The services by id.
	 *
	 * @return void
	 */
	private function containerWith(array $services): void {
		$this->container->method('get')->willReturnCallback(
			static function (string $id) use ($services): object {
				if (isset($services[$id]) === true) {
					return $services[$id];
				}

				throw new RuntimeException('cannot resolve '.$id);
			}
		);
	}//end containerWith()

	/**
	 * A right service that lets the export through.
	 *
	 * @return ExportRightServiceInterface
	 */
	private function granting(): ExportRightServiceInterface {
		$right = $this->createMock(ExportRightServiceInterface::class);
		$right->method('refusalForFilteredList')->willReturn(null);

		return $right;
	}//end granting()

	/**
	 * A container that throws for the right service refuses the export with 503, and nothing is written.
	 *
	 * @return void
	 */
	public function testAnUnresolvableRightServiceRefusesTheExport(): void {
		$this->signedIn();
		$this->resolvable();
		$this->asking('csv');
		$this->containerWith([]);
		$this->exportService->expects($this->never())->method('exportToCsv');
		$this->logger->expects($this->once())->method('error')
			->with($this->stringContains('Export right service unresolvable'));

		$response = $this->controller->export('1', '2', $this->objectService);

		$this->assertSame(503, $response->getStatus());
		$this->assertSame('right-service-unavailable', $response->getData()['rule']);
		$this->assertSame('EXPORT_REFUSED', $response->getData()['error']);
	}//end testAnUnresolvableRightServiceRefusesTheExport()

	/**
	 * Without a session, a container that throws for the public export service refuses with 503.
	 *
	 * @return void
	 */
	public function testAnUnresolvablePublicExportServiceRefusesTheVisitor(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->resolvable();
		$this->asking('csv');
		$this->containerWith([]);
		$this->exportService->expects($this->never())->method('exportToCsv');
		$this->logger->expects($this->once())->method('error')
			->with($this->stringContains('Public export service unresolvable'));

		$response = $this->controller->export('1', '2', $this->objectService);

		$this->assertSame(503, $response->getStatus());
		$this->assertSame('right-service-unavailable', $response->getData()['rule']);
	}//end testAnUnresolvablePublicExportServiceRefusesTheVisitor()

	/**
	 * A register or schema that did not resolve is a 404, never a second lookup.
	 *
	 * @return void
	 */
	public function testAnUnresolvedSchemaIsA404(): void {
		$this->signedIn();
		$this->asking('csv');
		$this->objectService->method('getCurrentRegisterEntity')->willReturn(new Register());
		$this->objectService->method('getCurrentSchemaEntity')->willReturn(null);
		$this->container->expects($this->never())->method('get');

		$response = $this->controller->export('1', '2', $this->objectService);

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'Register or schema not found'], $response->getData());
	}//end testAnUnresolvedSchemaIsA404()

	/**
	 * TSV is served as a tab-separated download and recorded with its data rows.
	 *
	 * @return void
	 */
	public function testATsvExportIsServedAndRecorded(): void {
		$this->signedIn();
		$this->resolvable();
		$this->asking('tsv');
		$recorder = $this->createMock(ExportAuditRecorderInterface::class);
		$recorder->expects($this->once())->method('recordCompletion')
			->with(
				$this->callback(static fn (ExportCompletion $completion): bool => $completion->rowCount === 2 && $completion->format === 'tsv'),
				$this->anything()
			);
		$this->containerWith([ExportRightServiceInterface::class => $this->granting(), ExportAuditRecorderInterface::class => $recorder]);
		$this->exportService->expects($this->once())->method('exportToTsv')->willReturn("naam\tstatus\nA\topen\nB\tdicht\n");
		$this->exportService->expects($this->never())->method('exportToCsv');

		$response = $this->controller->export('1', '2', $this->objectService);

		$this->assertInstanceOf(DataDownloadResponse::class, $response);
		$this->assertSame('text/tab-separated-values; charset=utf-8', $response->getHeaders()['Content-Type']);
		$this->assertMatchesRegularExpression('/filename=zaken_zaak_[0-9_-]+\.tsv$/', $response->getHeaders()['Content-Disposition']);
	}//end testATsvExportIsServedAndRecorded()

	/**
	 * An audit recorder that cannot be resolved does not stop the export; it is logged.
	 *
	 * @return void
	 */
	public function testAnUnresolvableAuditRecorderStillServesTheExport(): void {
		$this->signedIn();
		$this->resolvable();
		$this->asking('csv');
		$this->containerWith([ExportRightServiceInterface::class => $this->granting()]);
		$this->exportService->method('exportToCsv')->willReturn("naam\nA\n");
		$this->logger->expects($this->once())->method('warning')
			->with($this->stringContains('Export audit recorder unresolvable'));

		$this->assertInstanceOf(DataDownloadResponse::class, $this->controller->export('1', '2', $this->objectService));
	}//end testAnUnresolvableAuditRecorderStillServesTheExport()

	/**
	 * A run recorder that fails does not stop the export; it is logged.
	 *
	 * @return void
	 */
	public function testAFailingRunRecorderStillServesTheExport(): void {
		$this->signedIn();
		$this->resolvable();
		$this->asking('csv');
		$runs = $this->createMock(ExportRunRecorder::class);
		$runs->method('record')->willThrowException(new RuntimeException('disk full'));
		$this->containerWith(
			[
				ExportRightServiceInterface::class           => $this->granting(),
				ExportAuditRecorderInterface::class => $this->createMock(ExportAuditRecorderInterface::class),
				ExportRunRecorder::class            => $runs,
			]
		);
		$this->exportService->method('exportToCsv')->willReturn("naam\nA\n");
		$this->logger->expects($this->once())->method('warning')
			->with($this->stringContains('Could not record the export run'));

		$this->assertInstanceOf(DataDownloadResponse::class, $this->controller->export('1', '2', $this->objectService));
	}//end testAFailingRunRecorderStillServesTheExport()

	/**
	 * A refused export is still answered with its refusal when the audit recorder cannot be reached.
	 *
	 * @return void
	 */
	public function testARefusalWithoutARecorderIsStillAnswered(): void {
		$this->signedIn();
		$this->resolvable();
		$this->asking('csv');
		$right = $this->createMock(ExportRightServiceInterface::class);
		$right->method('refusalForFilteredList')->willReturn(new ExportRefusedException('export-right-missing', 'no export for you', new RefusalAnswer(statusCode: 403)));
		$this->containerWith([ExportRightServiceInterface::class => $right]);
		$this->exportService->expects($this->never())->method('exportToCsv');

		$response = $this->controller->export('1', '2', $this->objectService);

		$this->assertSame(403, $response->getStatus());
		$this->assertSame('export-right-missing', $response->getData()['rule']);
	}//end testARefusalWithoutARecorderIsStillAnswered()

	/**
	 * #3976: an export of a purpose-bound schema without a usable purpose is refused before any row is read.
	 *
	 * @return void
	 */
	public function testAPurposeBoundSchemaRefusesTheExportWithoutAPurpose(): void {
		$this->signedIn();
		$this->resolvable();
		$this->asking('csv');
		$guard = $this->createMock(\OCA\OpenRegister\Kernel\Contracts\ReadPurposeCheckInterface::class);
		$guard->method('enforce')->willThrowException(
			new \OCA\OpenRegister\Service\Audit\PurposeRefusedException(rule: 'doelbinding', reason: 'No processing purpose was declared for this read.', purpose: null)
		);
		$this->container->method('has')->willReturnCallback(
			static fn (string $id): bool => $id === \OCA\OpenRegister\Kernel\Contracts\ReadPurposeCheckInterface::class
		);
		$this->containerWith([\OCA\OpenRegister\Kernel\Contracts\ReadPurposeCheckInterface::class => $guard, ExportRightServiceInterface::class => $this->granting()]);
		$this->exportService->expects($this->never())->method('exportToCsv');

		$response = $this->controller->export('1', '2', $this->objectService);

		$this->assertSame(403, $response->getStatus());
	}//end testAPurposeBoundSchemaRefusesTheExportWithoutAPurpose()
}//end class
