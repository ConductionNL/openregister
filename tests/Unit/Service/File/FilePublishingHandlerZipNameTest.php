<?php

/**
 * Unit test for FilePublishingHandler's ZIP name: a requested name is a file
 * name in the temporary directory, never a path into another directory.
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
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use OCP\Files\File;
use OCP\IServerContainer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Service\File\FilePublishingHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\FileDigest::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\FilePublishingParts::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\ObjectFilesZip::class)]
class FilePublishingHandlerZipNameTest extends TestCase {
	use PassThroughDigestsTrait;

	/**
	 * The ZIP paths a test made, removed afterwards.
	 *
	 * @var array<int, string>
	 */
	private array $made = [];

	/**
	 * Remove the ZIPs the test made.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		foreach ($this->made as $path) {
			if (is_file($path) === true) {
				unlink($path);
			}
		}
	}//end tearDown()

	/**
	 * The ZIP an object with one file is packed into, under the requested name.
	 *
	 * @param string $zipName The requested name.
	 *
	 * @return array{path: string, filename: string, size: int, mimeType: string}
	 */
	private function zip(string $zipName): array {
		$file = $this->createMock(File::class);
		$file->method('getName')->willReturn('a.txt');
		$file->method('getContent')->willReturn('alpha');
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
		$object = new ObjectEntity();
		$object->setUuid('obj-uuid');

		$result       = $handler->createObjectFilesZip(object: $object, zipName: $zipName);
		$this->made[] = $result['path'];
		return $result;
	}//end zip()

	/**
	 * A plain name is used as it is, in the temporary directory.
	 *
	 * @return void
	 */
	public function testAPlainNameIsUsedInTheTempDirectory(): void {
		$name   = 'n17-plain-'.bin2hex(random_bytes(4)).'.zip';
		$result = $this->zip(zipName: $name);

		$this->assertSame($name, $result['filename']);
		$this->assertSame(sys_get_temp_dir().DIRECTORY_SEPARATOR.$name, $result['path']);
	}//end testAPlainNameIsUsedInTheTempDirectory()

	/**
	 * A name with directory parts keeps only its last part, so the ZIP stays in the temporary directory.
	 *
	 * @return void
	 */
	public function testANameWithDirectoryPartsStaysInTheTempDirectory(): void {
		$base   = 'n17-nested-'.bin2hex(random_bytes(4)).'.zip';
		$result = $this->zip(zipName: 'n17-no-such-dir/../'.$base);

		$this->assertSame($base, $result['filename']);
		$this->assertSame(sys_get_temp_dir().DIRECTORY_SEPARATOR.$base, $result['path']);
		$this->assertFileExists($result['path']);
	}//end testANameWithDirectoryPartsStaysInTheTempDirectory()

	/**
	 * Without the zip extension no archive is made.
	 *
	 * @return void
	 */
	public function testWithoutTheZipExtensionNoArchiveIsMade(): void {
		FunctionShadow::override(
			'class_exists',
			static fn (array $args, callable $real): bool => $args[0] === 'ZipArchive' ? false : $real(...$args)
		);
		$name = 'n17-nozip-'.bin2hex(random_bytes(4)).'.zip';

		try {
			$this->zip(zipName: $name);
			$this->fail('Without ZipArchive no archive may be made.');
		} catch (Exception $e) {
			$this->assertSame('PHP ZipArchive extension is not available', $e->getMessage());
			$this->assertFileDoesNotExist(sys_get_temp_dir().DIRECTORY_SEPARATOR.$name);
		}
	}//end testWithoutTheZipExtensionNoArchiveIsMade()

	/**
	 * An archive whose size cannot be read is not described.
	 *
	 * @return void
	 */
	public function testAnArchiveWhoseSizeCannotBeReadFails(): void {
		FunctionShadow::override('filesize', static fn (array $args, callable $real): bool => false);
		$name         = 'n17-nosize-'.bin2hex(random_bytes(4)).'.zip';
		$this->made[] = sys_get_temp_dir().DIRECTORY_SEPARATOR.$name;

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Cannot determine ZIP file size');
		$this->zip(zipName: $name);
	}//end testAnArchiveWhoseSizeCannotBeReadFails()
}//end class
