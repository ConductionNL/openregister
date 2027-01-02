<?php

/**
 * The managed-folders port: the file service and its handlers reach Core's folder tree through it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Kernel;

use OCA\OpenRegister\Kernel\Contracts\Core\ManagedFoldersInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\File\CreateFileHandler;
use OCA\OpenRegister\Service\File\FolderManagementHandler;
use OCA\OpenRegister\Service\File\UpdateFileLocator;
use OCA\OpenRegister\Service\FileService;
use OCP\Files\Node;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionProperty;

/**
 * File storage asks the port; Core's folder handler answers.
 */
final class ManagedFoldersPortTest extends TestCase {

	public function testThePortResolvesToTheFolderHandler(): void {
		$this->assertSame(FolderManagementHandler::class, CoreServiceBindings::bindings()[ManagedFoldersInterface::class]);
		$this->assertTrue(is_subclass_of(FolderManagementHandler::class, ManagedFoldersInterface::class));
	}

	public function testThePortHoldsOnlyWhatTheFileCallersAsk(): void {
		$names = array_map(
			static fn (ReflectionMethod $method): string => $method->getName(),
			(new ReflectionClass(ManagedFoldersInterface::class))->getMethods()
		);
		sort($names);

		$this->assertSame(
			[
				'assertManagedFolderIsAccessible',
				'createFolder',
				'createObjectFolderById',
				'createObjectFolderWithoutUpdate',
				'createRegisterFolderById',
				'deleteRegisterFolder',
				'getManagedNodeById',
				'getNodeById',
				'getObjectFolder',
				'getObjectForFile',
				'getOpenRegisterUserFolder',
				'getRegisterFolderById',
				'isManagedNode',
				'setFileService',
			],
			$names
		);
	}

	public function testTheFileCallersTypeAgainstThePort(): void {
		$this->assertSame(ManagedFoldersInterface::class, $this->propertyType(FileService::class, 'folderManagementHandler'));
		$this->assertSame(ManagedFoldersInterface::class, $this->propertyType(CreateFileHandler::class, 'folderMgmtHandler'));
		$this->assertSame(ManagedFoldersInterface::class, $this->propertyType(UpdateFileLocator::class, 'folderMgmtHandler'));
	}

	public function testTheFileServiceAsksThePortForANode(): void {
		$node    = $this->createMock(Node::class);
		$folders = $this->createMock(ManagedFoldersInterface::class);
		$folders->expects($this->once())->method('getNodeById')->with(42)->willReturn($node);

		$service = (new ReflectionClass(FileService::class))->newInstanceWithoutConstructor();
		(new ReflectionProperty(FileService::class, 'folderManagementHandler'))->setValue($service, $folders);

		$this->assertSame($node, $service->getNodeById(nodeId: 42));
	}

	/**
	 * @param class-string $class The caller.
	 * @param string       $name  The property.
	 *
	 * @return string
	 */
	private function propertyType(string $class, string $name): string {
		$type = (new ReflectionProperty($class, $name))->getType();
		$this->assertInstanceOf(ReflectionNamedType::class, $type);

		return $type->getName();
	}
}
