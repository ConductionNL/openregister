<?php

/**
 * The PublishedFileAccess' own contract: find the file a publish names, with the operation in the log prefix.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\File\ObjectFileFinder;
use OCA\OpenRegister\Service\File\ObjectFileLookup;
use OCA\OpenRegister\Service\File\PublishedFileAccess;
use OCA\OpenRegister\Service\FileHandlerSupportInterface;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\NotFoundException;
use OCP\IServerContainer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(PublishedFileAccess::class)]
#[UsesClass(ObjectFileFinder::class)]
#[UsesClass(ObjectFileLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ObjectFilesZip::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class PublishedFileAccessTest extends TestCase {
	private FileHandlerSupportInterface&MockObject $fileService;
	private LoggerInterface&MockObject $logger;
	private PublishedFileAccess $access;

	/**
	 * Error lines the finder logged.
	 *
	 * @var array<int, string>
	 */
	private array $errors = [];

	protected function setUp(): void {
		parent::setUp();
		$this->fileService = $this->createMock(FileHandlerSupportInterface::class);
		$this->logger      = $this->createMock(LoggerInterface::class);
		$this->logger->method('error')->willReturnCallback(function (string $message): void {
			$this->errors[] = $message;
		});
		$this->access = new PublishedFileAccess(logger: $this->logger, container: $this->createMock(IServerContainer::class));
	}//end setUp()

	public function testAFileIsFoundByIdThroughTheFileServiceItWasGiven(): void {
		$object = new ObjectEntity();
		$file   = $this->createMock(File::class);
		$this->fileService->expects($this->once())->method('getFile')->with($object, 9)->willReturn($file);
		$this->fileService->expects($this->once())->method('checkOwnership')->with($file);

		$found = $this->access->find(fileService: $this->fileService, request: ['operation' => 'publishFile', 'object' => $object, 'file' => 9]);

		$this->assertSame($file, $found);
	}//end testAFileIsFoundByIdThroughTheFileServiceItWasGiven()

	public function testAnUnknownIdIsRefused(): void {
		$this->fileService->method('getFile')->willReturn(null);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('File with ID 9 does not exist');
		$this->access->find(fileService: $this->fileService, request: ['operation' => 'publishFile', 'object' => new ObjectEntity(), 'file' => 9]);
	}//end testAnUnknownIdIsRefused()

	public function testTheOperationNamesTheLogPrefixOfWhatTheFinderReports(): void {
		$file = $this->createMock(File::class);
		$file->method('getName')->willReturn('a.pdf');
		$this->fileService->method('extractFileNameFromPath')->willReturn(['cleanPath' => 'docs/a.pdf', 'fileName' => 'a.pdf']);
		$folder = $this->createMock(Folder::class);
		$folder->method('getPath')->willReturn('/objects');
		$folder->method('get')->willReturn($file);
		$folder->method('getDirectoryListing')->willThrowException(new Exception('listing denied'));
		$this->fileService->method('getObjectFolder')->willReturn($folder);

		$this->access->find(fileService: $this->fileService, request: ['operation' => 'unpublishFile', 'object' => new ObjectEntity(), 'file' => 'docs/a.pdf']);

		$this->assertCount(1, $this->errors);
		$this->assertStringStartsWith('[FilePublishingHandler] unpublishFile:', $this->errors[0]);
		$this->assertStringContainsString('listing denied', $this->errors[0]);
	}//end testTheOperationNamesTheLogPrefixOfWhatTheFinderReports()

	public function testTheZipIsBuiltFromTheObjectFinderItWasGiven(): void {
		$mapper = $this->createMock(MagicObjectFinderInterface::class);
		$mapper->expects($this->once())->method('find')->with('obj-1')->willThrowException(new Exception('no such object'));

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('no such object');
		$this->access->zip(
			fileService: $this->fileService,
			request: ['mapper' => $mapper, 'object' => 'obj-1', 'zipName' => null, 'publishedOnly' => true]
		);
	}//end testTheZipIsBuiltFromTheObjectFinderItWasGiven()
}//end class
