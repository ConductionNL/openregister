<?php

/**
 * Integrations callers reach Core's object access and object operations through the ports, not the Core interfaces.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers take positional args by convention.

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectRowStoreInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Connection\ConnectionRegistryReader;
use OCA\OpenRegister\Service\Handoff\HandoffObjectAccess;
use OCA\OpenRegister\Service\LinkedEntityService;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;

final class IntegrationsAccessPortsTest extends TestCase {

	public function testTheCallersTypeAgainstThePorts(): void {
		$this->assertSame(ObjectAccessInterface::class, $this->parameterType(HandoffObjectAccess::class, 'permissionHandler'));
		$this->assertSame(ObjectOperationsInterface::class, $this->parameterType(ConnectionRegistryReader::class, 'objects'));

		$property = (new ReflectionClass(LinkedEntityService::class))->getProperty('permissionHandler')->getType();
		$this->assertInstanceOf(ReflectionNamedType::class, $property);
		$this->assertSame(ObjectAccessInterface::class, $property->getName());
	}

	public function testTheServiceTheyGetStillSatisfiesThePort(): void {
		// The container hands these callers the permission handler, which is also the access port.
		$this->assertTrue(is_subclass_of(PermissionHandlerInterface::class, ObjectAccessInterface::class));
		$this->assertTrue(is_subclass_of(PermissionHandler::class, ObjectAccessInterface::class));
	}

	public function testTheHandoffReachesRawRowsThroughTheRowStorePort(): void {
		$this->assertSame(ObjectRowStoreInterface::class, $this->parameterType(HandoffObjectAccess::class, 'objectMapper'));
		// MagicMapper is what the container binds to the port, so the handoff keeps the mapper's own find, update and delete.
		$this->assertTrue(is_subclass_of(MagicMapper::class, ObjectRowStoreInterface::class));
	}

	public function testTheHandoffPermissionCheckGoesThroughThePort(): void {
		$schema = new Schema();
		$access = $this->createMock(ObjectAccessInterface::class);
		$access->expects($this->once())->method('checkPermission')->with($schema, 'create');

		$bundle = new HandoffObjectAccess(
			objectService: $this->createMock(ObjectOperationsInterface::class),
			schemaMapper: $this->createMock(SchemaMapperInterface::class),
			objectMapper: $this->createMock(ObjectRowStoreInterface::class),
			permissionHandler: $access,
		);
		$bundle->permissionHandler->checkPermission(schema: $schema, action: 'create');
	}

	private function parameterType(string $class, string $name): string {
		foreach ((new ReflectionClass($class))->getConstructor()->getParameters() as $parameter) {
			if ($parameter->getName() === $name) {
				return (string)$parameter->getType();
			}
		}

		return '';
	}
}
