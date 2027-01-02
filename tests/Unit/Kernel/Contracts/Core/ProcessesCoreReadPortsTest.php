<?php

/**
 * The rematerialise storage, the entity relations domain and the read-state invalidation listener reach Core through its ports.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core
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

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core;

use OCA\OpenRegister\Command\Support\RematerialiseStorage;
use OCA\OpenRegister\Controller\Support\EntityRelationsDomain;
use OCA\OpenRegister\Db\DbRegistrar;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectUnreadMarkerInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Listener\ReadStateInvalidationListener;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Interaction\ReadStateService;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * Each Processes caller types against the Kernel port, and Core binds the class it reached before to that port.
 */
final class ProcessesCoreReadPortsTest extends TestCase {

	/**
	 * The type of a constructor parameter.
	 *
	 * @param class-string $class The class.
	 * @param string       $name  The parameter.
	 *
	 * @return string
	 */
	private static function parameterType(string $class, string $name): string {
		foreach ((new ReflectionMethod($class, '__construct'))->getParameters() as $parameter) {
			if ($parameter->getName() === $name) {
				$type = $parameter->getType();
				self::assertInstanceOf(ReflectionNamedType::class, $type);
				return $type->getName();
			}
		}

		self::fail("$class has no constructor parameter \$$name");
	}//end parameterType()

	public function testTheRematerialiseStorageReadsRowsThroughTheObjectReaderPort(): void {
		self::assertSame(ObjectReaderInterface::class, self::parameterType(RematerialiseStorage::class, 'magicMapper'));
		self::assertSame(MagicMapper::class, DbRegistrar::bindings()[ObjectReaderInterface::class]);
		self::assertTrue(is_a(MagicMapper::class, ObjectReaderInterface::class, true));
	}//end testTheRematerialiseStorageReadsRowsThroughTheObjectReaderPort()

	public function testTheRematerialiseStorageHandsOutTheStoresItIsGiven(): void {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$schemas   = $this->createMock(SchemaMapperInterface::class);
		$rows      = $this->createMock(ObjectReaderInterface::class);
		$objects   = $this->createMock(ObjectOperationsInterface::class);

		$storage = new RematerialiseStorage(registerMapper: $registers, schemaMapper: $schemas, magicMapper: $rows, objectService: $objects);

		self::assertSame($registers, $storage->registerMapper);
		self::assertSame($schemas, $storage->schemaMapper);
		self::assertSame($rows, $storage->magicMapper);
		self::assertSame($objects, $storage->objectService);
	}//end testTheRematerialiseStorageHandsOutTheStoresItIsGiven()

	public function testTheEntityRelationsDomainAsksTheObjectAccessPort(): void {
		self::assertSame(ObjectAccessInterface::class, self::parameterType(EntityRelationsDomain::class, 'permissionHandler'));
		self::assertSame(PermissionHandler::class, CoreServiceBindings::bindings()[ObjectAccessInterface::class]);
	}//end testTheEntityRelationsDomainAsksTheObjectAccessPort()

	public function testTheReadStateListenerInvalidatesThroughTheUnreadMarkerPort(): void {
		self::assertSame(ObjectUnreadMarkerInterface::class, self::parameterType(ReadStateInvalidationListener::class, 'readState'));
		self::assertSame(ReadStateService::class, CoreServiceBindings::bindings()[ObjectUnreadMarkerInterface::class]);
		self::assertTrue((new ReflectionMethod(ObjectUnreadMarkerInterface::class, 'invalidate'))->isPublic());
	}//end testTheReadStateListenerInvalidatesThroughTheUnreadMarkerPort()
}//end class
