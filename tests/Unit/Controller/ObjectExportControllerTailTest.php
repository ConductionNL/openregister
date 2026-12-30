<?php

/**
 * Tail test for ObjectExportController: a JSON export that passes the purpose check and is not a list.
 *
 * With a purpose guard in the container that lets the read through, the export
 * proceeds; a JSON body that does not decode to a list is recorded as zero rows.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/data-import-export/spec.md
 * @spec openspec/specs/verwerkingsregister-api/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\ObjectExportController;
use OCA\OpenRegister\Controller\Support\ObjectExportCaller;
use OCA\OpenRegister\Controller\Support\ObjectExportLookups;
use OCA\OpenRegister\Controller\Support\ObjectExportServices;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ReadPurposeCheckInterface;
use OCA\OpenRegister\Service\Export\ExportAuditRecorderInterface;
use OCA\OpenRegister\Service\Export\ExportRightService;
use OCA\OpenRegister\Service\ExportService;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

use PHPUnit\Framework\Attributes\UsesClass;
use OCA\OpenRegister\Service\Export\ExportCompletion;
#[CoversClass(ObjectExportController::class)]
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
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectExportRequest::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Export\ExportCompletion::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Export\ExportScope::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\ObjectExportCaller::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\ObjectExportLookups::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\ObjectExportServices::class)]
final class ObjectExportControllerTailTest extends TestCase {

	public function testAPurposeCheckedJsonExportThatIsNotAListIsRecordedAsZeroRows(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn(['format' => 'json']);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => ($key === 'format' ? 'json' : $default));
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('behandelaar');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$register = new Register();
		$register->setId(1);
		$register->setSlug('zaken');
		$schema = new Schema();
		$schema->setId(2);
		$schema->setSlug('zaak');
		$objects = $this->createMock(ObjectService::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->willReturnSelf();
		$objects->method('getCurrentRegisterEntity')->willReturn($register);
		$objects->method('getCurrentSchemaEntity')->willReturn($schema);

		$guard = $this->createMock(ReadPurposeCheckInterface::class);
		$guard->expects($this->once())->method('enforce')->with($register, $schema);
		$right = $this->createMock(ExportRightService::class);
		$right->method('refusalForFilteredList')->willReturn(null);
		$recorder = $this->createMock(ExportAuditRecorderInterface::class);
		$recorder->expects($this->once())->method('recordCompletion')->with(
			$this->callback(static fn (ExportCompletion $completion): bool => $completion->rowCount === 0 && $completion->format === 'json'),
			$this->anything()
		);
		$services = [ReadPurposeCheckInterface::class => $guard, ExportRightService::class => $right, ExportAuditRecorderInterface::class => $recorder];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->willReturnCallback(static fn (string $id): bool => $id === ReadPurposeCheckInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($services): object {
				if (isset($services[$id]) === true) {
					return $services[$id];
				}

				throw new RuntimeException('cannot resolve '.$id);
			}
		);

		$export = $this->createMock(ExportService::class);
		$export->expects($this->once())->method('exportToJson')->willReturn('"not a list"');

		$controller = new ObjectExportController(
			request: $request,
			services: new ObjectExportServices(
				export: new ObjectExportCaller(
					userSession: $session,
					exportService: $export
				),
				lookup: new ObjectExportLookups(
					container: $container,
					logger: $this->createMock(LoggerInterface::class)
				)
			)
		);

		$response = $controller->export('1', '2', $objects);

		$this->assertInstanceOf(DataDownloadResponse::class, $response);
		$this->assertSame('"not a list"', $response->render());
	}
}
