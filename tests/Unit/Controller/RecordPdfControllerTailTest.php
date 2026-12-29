<?php

/**
 * Tail test for RecordPdfController: a record without a name downloads under its id.
 *
 * The PDF's file name is the record's name made file-safe; a record without a
 * name is saved under its id, with the same unsafe characters replaced.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\RecordPdfController;
use OCA\OpenRegister\Controller\Support\RecordPdfReader;
use OCA\OpenRegister\Controller\Support\RecordPdfReading;
use OCA\OpenRegister\Controller\Support\RecordPdfRendering;
use OCA\OpenRegister\Controller\Support\RecordPdfServices;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\RegisterNotFoundException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Export\ExportGateInterface;
use OCA\OpenRegister\Service\ExportService;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

use PHPUnit\Framework\Attributes\UsesClass;
#[CoversClass(RecordPdfController::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Exception\RegisterNotFoundException::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\ObjectFindOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\RecordPdfReader::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\RecordPdfReading::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\RecordPdfRendering::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\RecordPdfServices::class)]
final class RecordPdfControllerTailTest extends TestCase {

	public function testARecordWithoutANameDownloadsUnderItsId(): void {
		$register = new Register();
		$register->setId(1);
		$schema = new Schema();
		$schema->setId(2);

		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->willReturnSelf();
		$objects->method('getCurrentRegisterEntity')->willReturn($register);
		$objects->method('getCurrentSchemaEntity')->willReturn($schema);
		$objects->method('find')->willReturn(new ObjectEntity());

		$export = $this->createMock(ExportService::class);
		$export->method('recordToPdf')->willReturn('%PDF-1.7 record');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(IUser::class));

		$controller = new RecordPdfController(
			request: $this->createMock(IRequest::class),
			services: new RecordPdfServices(
				reading: new RecordPdfReading(
					reader: new RecordPdfReader(
						userSession: $session,
						objectService: $objects
					),
					exportGate: $this->createMock(ExportGateInterface::class)
				),
				rendering: new RecordPdfRendering(
					exportService: $export,
					logger: $this->createMock(LoggerInterface::class)
				)
			)
		);

		$response = $controller->show(register: 'zaken', schema: 'zaak', id: 'zaak 42/a');

		$this->assertInstanceOf(DataDownloadResponse::class, $response);
		$this->assertStringContainsString('filename=zaak-42-a.pdf', $response->getHeaders()['Content-Disposition']);
	}

	/**
	 * An unknown register answers 404 and is not logged as a failed export.
	 */
	public function testAnUnknownRegisterIs404WithoutAnErrorLog(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('setRegister')->willThrowException(new RegisterNotFoundException('elders'));
		$objects->expects($this->never())->method('find');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(IUser::class));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');

		$controller = new RecordPdfController(
			request: $this->createMock(IRequest::class),
			services: new RecordPdfServices(
				reading: new RecordPdfReading(
					reader: new RecordPdfReader(
						userSession: $session,
						objectService: $objects
					),
					exportGate: $this->createMock(ExportGateInterface::class)
				),
				rendering: new RecordPdfRendering(
					exportService: $this->createMock(ExportService::class),
					logger: $logger
				)
			)
		);

		$response = $controller->show(register: 'elders', schema: 'zaak', id: 'uuid-42');

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'Record not found'], $response->getData());
	}
}
