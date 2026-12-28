<?php

/**
 * The Core folder ports: the save path's folder-binding check (C1) and the share reader's node lookup (C2).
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

use OCA\OpenRegister\Kernel\Contracts\Core\FolderBindingCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFolderLookupInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\File\FolderManagementHandler;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\FilesServiceBindings;
use OCA\OpenRegister\Service\Object\SaveObject;
use OCA\OpenRegister\Service\Rbac\ObjectShareReader;
use OCA\OpenRegister\Service\Rbac\ObjectShareSurface;
use OCP\Files\Node;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * Core asks the two ports; the registered folder handler and the file service answer.
 */
final class FolderBindingAndLookupPortsTest extends TestCase {

	public function testTheFolderBindingCheckResolvesToTheRegisteredFolderHandler(): void {
		$this->assertSame(FolderManagementHandler::class, CoreServiceBindings::bindings()[FolderBindingCheckInterface::class]);
		$this->assertTrue(is_subclass_of(FolderManagementHandler::class, FolderBindingCheckInterface::class));
	}

	public function testTheFolderLookupStillResolvesToTheFileService(): void {
		$this->assertSame(FileService::class, FilesServiceBindings::BINDINGS[ObjectFolderLookupInterface::class]);
		$this->assertTrue(is_subclass_of(FileService::class, ObjectFolderLookupInterface::class));
	}

	public function testThePortsHoldOnlyWhatCoreAsks(): void {
		$this->assertSame(['assertFolderIsAccessible'], $this->methodNames(FolderBindingCheckInterface::class));
		$this->assertSame(['getNodeById', 'getObjectFolder'], $this->methodNames(ObjectFolderLookupInterface::class));
	}

	public function testTheFileServiceHandsTheNodeLookupToTheFolderHandler(): void {
		$node    = $this->createMock(Node::class);
		$handler = $this->createMock(FolderManagementHandler::class);
		$handler->expects($this->exactly(2))->method('getNodeById')->willReturnCallback(
			static fn (int $nodeId): ?Node => $nodeId === 42 ? $node : null
		);

		$service = (new ReflectionClass(FileService::class))->newInstanceWithoutConstructor();
		(new \ReflectionProperty(FileService::class, 'folderManagementHandler'))->setValue($service, $handler);

		$this->assertSame($node, $service->getNodeById(nodeId: 42));
		$this->assertNull($service->getNodeById(nodeId: 7));
	}

	public function testTheCoreCallersAskThePorts(): void {
		$this->assertSame(FolderBindingCheckInterface::class, $this->parameterType(SaveObject::class, 'folderManagementHandler'));
		$this->assertSame(ObjectFolderLookupInterface::class, $this->parameterType(ObjectShareReader::class, 'folders'));
		$this->assertSame(ObjectFolderLookupInterface::class, $this->parameterType(ObjectShareSurface::class, 'folders'));
	}

	/**
	 * @param class-string $interface The port.
	 *
	 * @return list<string>
	 */
	private function methodNames(string $interface): array {
		$names = array_map(static fn (ReflectionMethod $method): string => $method->getName(), (new ReflectionClass($interface))->getMethods());
		sort($names);

		return $names;
	}

	/**
	 * @param class-string $class The caller.
	 * @param string       $name  The constructor parameter.
	 *
	 * @return string
	 */
	private function parameterType(string $class, string $name): string {
		foreach ((new ReflectionMethod($class, '__construct'))->getParameters() as $parameter) {
			if ($parameter->getName() === $name) {
				$type = $parameter->getType();
				$this->assertInstanceOf(ReflectionNamedType::class, $type);

				return $type->getName();
			}
		}

		$this->fail($class . ' takes no ' . $name);
	}
}
