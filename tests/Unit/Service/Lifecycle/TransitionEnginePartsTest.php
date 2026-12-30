<?php

/**
 * Tests for TransitionEngineParts: the engine's collaborators are built once
 * from its services, and the two delegating modes share one inputs and one save.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionProviderRegistry;
use OCA\OpenRegister\Service\Lifecycle\LifecycleWriteBoundary;
use OCA\OpenRegister\Service\Lifecycle\TransitionDispatch;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngineParts;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngineServices;
use OCA\OpenRegister\Service\Lifecycle\TransitionPlatform;
use OCA\OpenRegister\Service\Lifecycle\TransitionSubjects;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionProperty;

#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\TransitionEngineParts::class)]
final class TransitionEnginePartsTest extends TestCase {
	private function services(ObjectService $objects): TransitionEngineServices {
		return new TransitionEngineServices(
			subjects: new TransitionSubjects(objectService: $objects, catalog: new SchemaCatalog(registers: $this->createMock(originalClassName: RegisterMapper::class), schemas: $this->createMock(originalClassName: SchemaMapper::class), tables: $this->createMock(originalClassName: MagicMapperInterface::class))),
			dispatch: new TransitionDispatch(eventDispatcher: $this->createMock(originalClassName: IEventDispatcher::class), writeBoundary: new LifecycleWriteBoundary(actions: new LifecycleActionContext()), providerRegistry: $this->createMock(originalClassName: LifecycleActionProviderRegistry::class)),
			platform: new TransitionPlatform(userSession: $this->createMock(originalClassName: IUserSession::class), appConfig: $this->createMock(originalClassName: IAppConfig::class), logger: new NullLogger()),
			permissionHandler: $this->createMock(originalClassName: PermissionHandler::class)
		);
	}

	public function testTheModesShareOneInputsAndOneSave(): void {
		$parts = new TransitionEngineParts(services: $this->services(objects: $this->createMock(originalClassName: ObjectService::class)), loadSchema: static fn (ObjectEntity $object): mixed => null);

		self::assertSame(expected: $parts->inputs, actual: (new ReflectionProperty($parts->providerMode, 'inputs'))->getValue($parts->providerMode));
		self::assertSame(expected: $parts->inputs, actual: (new ReflectionProperty($parts->graphMode, 'inputs'))->getValue($parts->graphMode));
		self::assertSame(expected: $parts->save, actual: (new ReflectionProperty($parts->graphMode, 'save'))->getValue($parts->graphMode));
	}

	public function testTheSubjectLookupReadsThroughTheEnginesObjectService(): void {
		$found = new ObjectEntity();
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->expects($this->once())->method('find')->willReturn($found);

		$parts = new TransitionEngineParts(services: $this->services(objects: $objects), loadSchema: static fn (ObjectEntity $object): mixed => null);

		self::assertSame(expected: $found, actual: $parts->subjects->find(objectId: 'o-1'));
	}
}
