<?php

/**
 * An upload whose temporary file cannot be read is rejected by name.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Controller;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Files\Controller\FilesController;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use OCA\OpenRegister\Tests\Unit\Controller\Support\FilesControllerFactory;
use OCA\OpenRegister\Tests\Unit\Service\File\PassingUploadMalwareCheck;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\IRequest;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * A temporary upload file that exists and is readable but whose read fails is
 * refused with its own name, and the rest of the batch is still stored.
 */
#[CoversClass(\OCA\OpenRegister\Files\Controller\FilesController::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractObjectFileEvent::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileAccessCheck::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileEditing::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileGuards::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileAccessGuards::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileTransferGuards::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileObjectRoute::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FilePlatform::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileStore::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FilesControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\CauseFrame::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FileTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FileUpload::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\ObjectFindOptions::class)]
#[CoversClass(\OCA\OpenRegister\Files\Controller\FilesController::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractObjectFileEvent::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileAccessCheck::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileEditing::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileGuards::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileAccessGuards::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileTransferGuards::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileObjectRoute::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FilePlatform::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileStore::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FilesControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\CauseFrame::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FileTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FileUpload::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
final class FilesControllerUnreadableUploadTest extends TestCase {

	/**
	 * The request the controller reads.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * The file service the controller stores through.
	 *
	 * @var FileService&MockObject
	 */
	private FileService&MockObject $fileService;

	/**
	 * Temporary files to remove after the test.
	 *
	 * @var list<string>
	 */
	private array $temporary = [];

	/**
	 * The mocks every test reads.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->request     = $this->createMock(originalClassName: IRequest::class);
		$this->fileService = $this->createMock(originalClassName: FileService::class);
	}//end setUp()

	/**
	 * Drop the shadow overrides and the temporary files.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		foreach ($this->temporary as $path) {
			if (file_exists(filename: $path) === true) {
				unlink(filename: $path);
			}
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * The unreadable file is named with its reason; the readable one is scanned and stored (207).
	 *
	 * @return void
	 */
	public function testAnUploadWhoseReadFailsIsRejectedAndTheRestIsStored(): void {
		$readable   = $this->upload(content: 'readable');
		$unreadable = $this->upload(content: 'unreadable');
		FunctionShadow::override(
			name: 'file_get_contents',
			override: static function (array $args, callable $real) use ($unreadable): string|false {
				if ($args[0] === $unreadable) {
					return false;
				}

				return $real(...$args);
			}
		);
		$this->uploads(names: ['a.pdf', 'b.pdf'], paths: [$readable, $unreadable]);
		$stored = $this->createMock(originalClassName: File::class);
		$stored->method('getId')->willReturn(40);
		$this->fileService->expects($this->once())->method('addFile')->willReturn($stored);
		$this->fileService->method('formatFiles')->willReturn(['results' => [['id' => 40]]]);
		$check = new PassingUploadMalwareCheck();

		$response = $this->controller(check: $check)->createMultipart(register: 'reg', schema: 'sch', id: 'obj');

		$this->assertSame(expected: 207, actual: $response->getStatus());
		$this->assertSame(
			expected: [['name' => 'b.pdf', 'error' => 'Failed to read uploaded file content for: b.pdf']],
			actual: $response->getData()['rejected']
		);
		$this->assertSame(expected: ['a.pdf'], actual: $check->scanned);
	}//end testAnUploadWhoseReadFailsIsRejectedAndTheRestIsStored()

	/**
	 * A batch of only an unreadable file answers 400 with its reason, and nothing is scanned or stored.
	 *
	 * @return void
	 */
	public function testABatchWhoseOnlyReadFailsAnswers400WithoutScanningOrStoring(): void {
		$unreadable = $this->upload(content: 'unreadable');
		FunctionShadow::override(name: 'file_get_contents', override: static fn (array $args, callable $real): bool => false);
		$this->uploads(names: ['b.pdf'], paths: [$unreadable]);
		$this->fileService->expects($this->never())->method('addFile');
		$check = new PassingUploadMalwareCheck();

		$response = $this->controller(check: $check)->createMultipart(register: 'reg', schema: 'sch', id: 'obj');

		$this->assertSame(expected: 400, actual: $response->getStatus());
		$this->assertSame(expected: 'Failed to read uploaded file content for: b.pdf', actual: $response->getData()['error']);
		$this->assertSame(expected: [], actual: $check->scanned);
	}//end testABatchWhoseOnlyReadFailsAnswers400WithoutScanningOrStoring()

	/**
	 * A temporary file with this content, removed after the test.
	 *
	 * @param string $content The content.
	 *
	 * @return string The path.
	 */
	private function upload(string $content): string {
		$path = (string) tempnam(directory: sys_get_temp_dir(), prefix: 'upl');
		file_put_contents(filename: $path, data: $content);
		$this->temporary[] = $path;

		return $path;
	}//end upload()

	/**
	 * Hand the request these files under `files`.
	 *
	 * @param list<string> $names The file names.
	 * @param list<string> $paths The temporary paths.
	 *
	 * @return void
	 */
	private function uploads(array $names, array $paths): void {
		$count = count(value: $names);
		$files = [
			'name'     => $names,
			'type'     => array_fill(start_index: 0, count: $count, value: 'application/pdf'),
			'tmp_name' => $paths,
			'error'    => array_fill(start_index: 0, count: $count, value: UPLOAD_ERR_OK),
			'size'     => array_fill(start_index: 0, count: $count, value: 8),
		];
		$this->request->method('getParams')->willReturn([]);
		$this->request->method('getUploadedFile')->willReturnCallback(
			static function (string $key) use ($files): ?array {
				if ($key === 'files') {
					return $files;
				}

				return null;
			}
		);
	}//end uploads()

	/**
	 * A controller over the mocked services and this malware check.
	 *
	 * @param PassingUploadMalwareCheck $check The check.
	 *
	 * @return FilesController
	 */
	private function controller(PassingUploadMalwareCheck $check): FilesController {
		$objectService = $this->createMock(originalClassName: ObjectService::class);
		$objectService->method('setSchema')->willReturnSelf();
		$objectService->method('setRegister')->willReturnSelf();
		$objectService->method('setObject')->willReturnSelf();
		$objectService->method('getObject')->willReturn(new ObjectEntity());

		return FilesControllerFactory::create(
			request: $this->request,
			fileService: $this->fileService,
			objectService: $objectService,
			rootFolder: $this->createMock(originalClassName: IRootFolder::class),
			userManager: $this->createMock(originalClassName: IUserManager::class),
			eventDispatcher: $this->createMock(originalClassName: IEventDispatcher::class),
			malwareCheck: $check
		);
	}//end controller()
}//end class
