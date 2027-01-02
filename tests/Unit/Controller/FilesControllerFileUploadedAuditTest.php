<?php

/**
 * Tests that a file uploaded to an object through the files API is recorded as `file.uploaded` on its audit trail.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md#requirement-audit-trail-integration-for-interactions
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Files\Service\File\FileAuditHandler;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\FilesControllerFactory;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\IRequest;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class FilesControllerFileUploadedAuditTest extends TestCase {

	private IRequest&MockObject $request;

	private FileAuditHandler&MockObject $audit;

	private FileService&MockObject $fileService;

	private ObjectEntity $object;

	private ObjectService&MockObject $objectService;

	protected function setUp(): void {
		parent::setUp();
		$this->request = $this->createMock(type: IRequest::class);
		$this->audit = $this->createMock(type: FileAuditHandler::class);
		$this->fileService = $this->createMock(type: FileService::class);
		$this->objectService = $this->createMock(type: ObjectService::class);

		$this->object = new ObjectEntity();
		$this->object->setUuid('obj-1');
		$this->object->setRegister('5');
		$this->object->setSchema('9');
		$this->objectService->method('setSchema')->willReturnSelf();
		$this->objectService->method('setRegister')->willReturnSelf();
		$this->objectService->method('setObject')->willReturnSelf();
		$this->objectService->method('getObject')->willReturn($this->object);

		$this->fileService->method('addFile')->willReturnCallback(
			function ($target, $upload): File {
				$file = $this->createMock(type: File::class);
				$file->method('getId')->willReturn(41);
				$file->method('getName')->willReturn($upload->fileName);
				$file->method('getSize')->willReturn(5);
				$file->method('getMimeType')->willReturn('application/pdf');

				return $file;
			}
		);
		$this->fileService->method('formatFile')->willReturn(['id' => 1]);
		$this->fileService->method('formatFiles')->willReturn(['results' => []]);
	}

	private function controller(): \OCA\OpenRegister\Files\Controller\FilesController {
		return FilesControllerFactory::create(
			$this->request,
			$this->fileService,
			$this->objectService,
			$this->createMock(type: IRootFolder::class),
			$this->createMock(type: IUserManager::class),
			$this->createMock(type: IEventDispatcher::class),
			null,
			$this->audit
		);
	}

	/**
	 * Posting a file's content writes one `file.uploaded` row naming the file, its size and type.
	 *
	 * @return void
	 */
	public function testAPostedFileIsAuditedAsUploaded(): void {
		$this->request->method('getParams')->willReturn(['name' => 'besluit.pdf', 'content' => 'bytes']);
		$this->audit->expects($this->once())->method('logFileAction')->with(
			$this->object,
			41,
			'file.uploaded',
			['fileName' => 'besluit.pdf', 'size' => 5, 'mimeType' => 'application/pdf']
		);

		$this->assertSame(expected: 200, actual: $this->controller()->create('reg', 'sch', 'obj-1')->getStatus());
	}

	/**
	 * A multipart upload writes one `file.uploaded` row per stored file.
	 *
	 * @return void
	 */
	public function testEveryMultipartFileIsAuditedAsUploaded(): void {
		$first = (string)tempnam(sys_get_temp_dir(), 'or-test-');
		$second = (string)tempnam(sys_get_temp_dir(), 'or-test-');
		file_put_contents($first, 'a');
		file_put_contents($second, 'b');
		$this->request->method('getParams')->willReturn([]);
		$this->request->method('getUploadedFile')->willReturnCallback(
			static fn (string $key): ?array => match ($key) {
				'files' => [
					'name' => ['a.pdf', 'b.pdf'],
					'type' => ['application/pdf', 'application/pdf'],
					'tmp_name' => [$first, $second],
					'error' => [UPLOAD_ERR_OK, UPLOAD_ERR_OK],
					'size' => [1, 1],
				],
				default => null,
			}
		);
		$this->audit->expects($this->exactly(count: 2))->method('logFileAction')
			->with($this->object, 41, 'file.uploaded', $this->anything());

		$this->controller()->createMultipart('reg', 'sch', 'obj-1');
		@unlink($first);
		@unlink($second);
	}
}
