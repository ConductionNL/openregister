<?php

/**
 * Files binds the contracts FileService answers in its own map; Configuration's map names none of them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Files\FilesRegistrar;
use OCA\OpenRegister\Kernel\Contracts\Core\EntityFolderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FileNodeLookupInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFolderAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFolderLookupInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\StoredFileWriterInterface;
use OCA\OpenRegister\Service\ContractBindings;
use OCA\OpenRegister\Service\FileFolderServiceInterface;
use OCA\OpenRegister\Service\FileHandlerSupportInterface;
use OCA\OpenRegister\Service\FileReaderInterface;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\FilesServiceBindings;
use OCA\OpenRegister\Service\FileServiceInterface;
use OCA\OpenRegister\Service\FileWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFilesInterface;
use OCA\OpenRegister\Service\ServiceRegistrar;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * The FileService bindings live in the Files area's own map.
 */
final class FilesBindsFileServiceContractsTest extends TestCase {

	/**
	 * Every contract that resolves to FileService.
	 *
	 * @var list<class-string>
	 */
	private const CONTRACTS = [
		EntityFolderInterface::class,
		FileFolderServiceInterface::class,
		FileHandlerSupportInterface::class,
		FileNodeLookupInterface::class,
		FileReaderInterface::class,
		FileServiceInterface::class,
		FileWriterInterface::class,
		ObjectFolderAccessInterface::class,
		ObjectFolderLookupInterface::class,
	];

	/**
	 * Files aliases each contract to FileService, which implements it.
	 *
	 * @return void
	 */
	public function testFilesBindsEachContractToTheFileService(): void {
		foreach (self::CONTRACTS as $contract) {
			$this->assertSame(FileService::class, FilesServiceBindings::BINDINGS[$contract] ?? null, $contract);
			$this->assertTrue(is_a(FileService::class, $contract, true), 'FileService implements ' . $contract);
		}
	}//end testFilesBindsEachContractToTheFileService()

	/**
	 * Core resolves its object-files role through the Kernel port Files aliases to FileService.
	 *
	 * @return void
	 */
	public function testCoreResolvesObjectFilesThroughTheKernelPort(): void {
		$fileService = $this->createMock(ObjectFilesInterface::class);
		$container   = $this->createMock(ContainerInterface::class);
		$container->expects($this->once())->method('get')->with(StoredFileWriterInterface::class)->willReturn($fileService);
		$context = $this->createMock(IRegistrationContext::class);
		$factory = null;
		$context->method('registerService')->willReturnCallback(
			function (string $name, callable $build) use (&$factory): void {
				if ($name === ObjectFilesInterface::class) {
					$factory = $build;
				}
			}
		);

		ServiceRegistrar::register(context: $context);

		$this->assertIsCallable($factory);
		$this->assertSame($fileService, $factory($container));
		$this->assertSame(FileServiceInterface::class, FilesRegistrar::BINDINGS[StoredFileWriterInterface::class] ?? null);
		$this->assertSame(FileService::class, FilesServiceBindings::BINDINGS[FileServiceInterface::class] ?? null);
		$this->assertTrue(is_a(FileService::class, ObjectFilesInterface::class, true));
	}//end testCoreResolvesObjectFilesThroughTheKernelPort()

	/**
	 * FilesWiring, behind FilesRegistrar, registers the map with the container.
	 *
	 * @return void
	 */
	public function testFilesRegistrarRegistersTheMap(): void {
		$source = (string) file_get_contents(__DIR__ . '/../../../lib/Files/FilesWiring.php');
		$this->assertStringContainsString('(new FilesServiceBindings())->register(context: $context);', $source);
	}//end testFilesRegistrarRegistersTheMap()

	/**
	 * Configuration's map binds nothing to FileService any more.
	 *
	 * @return void
	 */
	public function testConfigurationBindsNothingToTheFileService(): void {
		foreach ([...self::CONTRACTS, ObjectFilesInterface::class] as $contract) {
			$this->assertArrayNotHasKey($contract, ContractBindings::BINDINGS);
		}

		$this->assertNotContains(FileService::class, ContractBindings::BINDINGS);
	}//end testConfigurationBindsNothingToTheFileService()
}//end class
