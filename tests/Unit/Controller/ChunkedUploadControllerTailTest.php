<?php

/**
 * Tail tests for ChunkedUploadController::complete(): the created file, and a scan that could not be made.
 *
 * A completed upload answers 201 with the file as the file reader formats it.
 * When the upload's malware scan cannot be made the refusal's own status and
 * body are the answer (REQ-UMS-001: no file was created, the parts are kept).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-large-file-uploads-in-parts-with-stated-boundaries-req-lfh-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\ChunkedUploadController;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\UploadSession;
use OCA\OpenRegister\Files\Controller\Support\ChunkedUploadAccessServices;
use OCA\OpenRegister\Files\Controller\Support\ChunkedUploadControllerServices;
use OCA\OpenRegister\Files\Controller\Support\ChunkedUploadIoServices;
use OCA\OpenRegister\Files\Controller\Support\RawRequestBody;
use OCA\OpenRegister\Files\Service\File\ObjectFileAccess;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Kernel\Contracts\UploadScanUnavailable;
use OCA\OpenRegister\Service\File\ChunkedUploadService;
use OCA\OpenRegister\Service\FileReaderInterface;
use OCA\OpenRegister\Service\Object\FileWriteGuardInterface;
use OCP\Files\File;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(ChunkedUploadController::class)]
#[UsesClass(ChunkedUploadControllerServices::class)]
#[UsesClass(ChunkedUploadAccessServices::class)]
#[UsesClass(ChunkedUploadIoServices::class)]
#[UsesClass(ObjectRef::class)]
#[UsesClass(UploadScanUnavailable::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\UploadCaller::class)]
final class ChunkedUploadControllerTailTest extends TestCase {

	private ChunkedUploadService&MockObject $uploads;

	private FileReaderInterface&MockObject $reader;

	protected function setUp(): void {
		parent::setUp();
		$this->uploads = $this->createMock(ChunkedUploadService::class);
		$this->uploads->method('sessionFor')->willReturn($this->createMock(UploadSession::class));
		$this->reader = $this->createMock(FileReaderInterface::class);
	}

	private function controller(): ChunkedUploadController {
		$object = new ObjectEntity();
		$object->setUuid('5f0c0a1e-0000-4000-8000-000000000001');
		$access = $this->createMock(ObjectFileAccess::class);
		$access->method('changeable')->willReturn($object);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('user-a');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new ChunkedUploadController(
			request: $this->createMock(IRequest::class),
			services: new ChunkedUploadControllerServices(
				uploads: $this->uploads,
				guards: new ChunkedUploadAccessServices(
					access: $access,
					writeGuard: $this->createMock(FileWriteGuardInterface::class),
					userSession: $session
				),
				io: new ChunkedUploadIoServices(body: $this->createMock(RawRequestBody::class), fileReader: $this->reader),
				logger: new NullLogger()
			)
		);
	}

	public function testACompletedUploadAnswersCreatedWithTheFormattedFile(): void {
		$file = $this->createMock(File::class);
		$this->uploads->expects($this->once())->method('complete')->willReturn($file);
		$this->reader->expects($this->once())->method('formatFile')->with($file)->willReturn(['id' => 91, 'title' => 'scan.pdf']);

		$response = $this->controller()->complete(register: 'woo', schema: 'dossier', id: '5f0c0a1e-0000-4000-8000-000000000001', uploadId: 'u-1');

		$this->assertSame([201, ['id' => 91, 'title' => 'scan.pdf']], [$response->getStatus(), $response->getData()]);
	}

	public function testAnUploadWhoseScanCouldNotBeMadeAnswersTheRefusal(): void {
		$refusal = new UploadScanUnavailable();
		$this->uploads->method('complete')->willThrowException($refusal);
		$this->reader->expects($this->never())->method('formatFile');

		$response = $this->controller()->complete(register: 'woo', schema: 'dossier', id: '5f0c0a1e-0000-4000-8000-000000000001', uploadId: 'u-1');

		$this->assertSame([$refusal->status(), $refusal->body()], [$response->getStatus(), $response->getData()]);
		$this->assertSame(503, $response->getStatus());
	}
}
