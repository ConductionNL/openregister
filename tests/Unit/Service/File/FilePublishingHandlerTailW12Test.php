<?php

/**
 * Unit test for FilePublishingHandler's ZIP failure paths: an archive that
 * cannot be opened is refused with the ZipArchive code spelled out, and an
 * unknown code is named as such.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use Exception;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Files\Db\FileMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FileReadRestrictionInterface;
use OCA\OpenRegister\Service\File\FilePublishingBasics;
use OCA\OpenRegister\Service\File\FilePublishingHandler;
use OCA\OpenRegister\Service\FileHandlerSupportInterface;
use OCP\Files\File;
use OCP\IServerContainer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Service\File\FilePublishingHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\FileDigest::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ObjectFilesZip::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\FilePublishingParts::class)]
class FilePublishingHandlerTailW12Test extends TestCase {
	use PassThroughDigestsTrait;

	/**
	 * A directory the test made, removed afterwards.
	 *
	 * @var string|null
	 */
	private ?string $directory = null;

	/**
	 * Remove the directory the test made.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if ($this->directory !== null && is_dir($this->directory) === true) {
			rmdir($this->directory);
		}
	}//end tearDown()

	/**
	 * A handler over an object with one readable file.
	 *
	 * @param File $file The file the object has.
	 *
	 * @return FilePublishingHandler The handler.
	 */
	private function handler(File $file): FilePublishingHandler {
		$files = $this->createMock(FileHandlerSupportInterface::class);
		$files->method('getFiles')->willReturn([$file]);
		$restrictions = $this->createMock(FileReadRestrictionInterface::class);
		$restrictions->method('readableNodes')->willReturnArgument(0);
		$container = $this->createMock(IServerContainer::class);
		$container->method('get')->willReturn($restrictions);
		$handler = new FilePublishingHandler(
			basics: new FilePublishingBasics(
				objectEntityMapper: $this->createMock(MagicObjectFinderInterface::class),
				fileMapper: $this->createMock(FileMapperInterface::class),
				logger: new NullLogger(),
				container: $container
			),
			publishedDigests: $this->passThroughDigests()
		);
		$handler->setFileService($files);

		return $handler;
	}//end handler()

	/**
	 * A ZIP name taken by a directory cannot be opened, and nothing is read from the files.
	 *
	 * @return void
	 */
	public function testAnArchiveThatCannotBeOpenedIsRefused(): void {
		$name            = 'w12d-taken-'.bin2hex(random_bytes(4)).'.zip';
		$this->directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.$name;
		mkdir($this->directory);

		$file = $this->createMock(File::class);
		$file->expects($this->never())->method('getContent');
		$object = new ObjectEntity();
		$object->setUuid('obj-uuid');

		try {
			$this->handler(file: $file)->createObjectFilesZip(object: $object, zipName: $name);
			$this->fail('An archive that cannot be opened must be refused.');
		} catch (Exception $e) {
			$this->assertMatchesRegularExpression('/^Cannot create ZIP file: \S/', $e->getMessage());
		}

		$this->assertDirectoryExists($this->directory);
	}//end testAnArchiveThatCannotBeOpenedIsRefused()

	/**
	 * A ZipArchive code the table does not know is named as unknown; a known one is spelled out.
	 *
	 * @return void
	 */
	public function testAnUnknownZipErrorCodeIsNamed(): void {
		$handler = new \OCA\OpenRegister\Service\File\ObjectFilesZip(
			objectEntityMapper: $this->createMock(\OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface::class),
			container: $this->createMock(\OCP\IServerContainer::class),
			logger: $this->createMock(\Psr\Log\LoggerInterface::class),
			fileService: $this->createMock(\OCA\OpenRegister\Service\FileHandlerSupportInterface::class)
		);
		$method  = new ReflectionMethod($handler, 'getZipErrorMessage');

		$this->assertSame('Unknown error code: 9999', $method->invoke($handler, 9999));
		$this->assertSame('Can\'t open file', $method->invoke($handler, \ZipArchive::ER_OPEN));
	}//end testAnUnknownZipErrorCodeIsNamed()
}//end class
