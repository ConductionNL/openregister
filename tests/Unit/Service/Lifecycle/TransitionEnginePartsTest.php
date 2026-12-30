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
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionProperty;

/**
 * @covers \OCA\OpenRegister\Service\Lifecycle\TransitionEngineParts
 * @uses   \OCA\OpenRegister\Db\ObjectEntity
 * @uses   \OCA\OpenRegister\Db\SchemaCatalog
 * @uses   \OCA\OpenRegister\Service\CauseFrame
 * @uses   \OCA\OpenRegister\Service\Lifecycle\GraphMoveCatalogue
 * @uses   \OCA\OpenRegister\Service\Lifecycle\GraphSiblingRead
 * @uses   \OCA\OpenRegister\Service\Lifecycle\LifecycleActionWords
 * @uses   \OCA\OpenRegister\Service\Lifecycle\LifecycleCallerPermission
 * @uses   \OCA\OpenRegister\Service\Lifecycle\LifecycleGraphCandidates
 * @uses   \OCA\OpenRegister\Service\Lifecycle\LifecycleGraphMode
 * @uses   \OCA\OpenRegister\Service\Lifecycle\LifecycleProviderMode
 * @uses   \OCA\OpenRegister\Service\Lifecycle\LifecycleProviderMove
 * @uses   \OCA\OpenRegister\Service\Lifecycle\LifecycleWriteBoundary
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionAnnouncer
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionDispatch
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionEngineServices
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionEventScope
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionInputs
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionPlatform
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionSave
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionSubjectLookup
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionSubjects
 * @uses   \OCA\OpenRegister\Service\WriteCause
 */
final class TransitionEnginePartsTest extends TestCase {
	private function services(ObjectService $objects): TransitionEngineServices {
		return new TransitionEngineServices(
			new TransitionSubjects($objects, new SchemaCatalog($this->createMock(RegisterMapper::class), $this->createMock(SchemaMapper::class), $this->createMock(MagicMapperInterface::class))),
			new TransitionDispatch($this->createMock(IEventDispatcher::class), new LifecycleWriteBoundary(new LifecycleActionContext()), $this->createMock(LifecycleActionProviderRegistry::class)),
			new TransitionPlatform($this->createMock(IUserSession::class), $this->createMock(IAppConfig::class), new NullLogger()),
			$this->createMock(PermissionHandler::class)
		);
	}

	public function testTheModesShareOneInputsAndOneSave(): void {
		$parts = new TransitionEngineParts(services: $this->services($this->createMock(ObjectService::class)), loadSchema: static fn (ObjectEntity $object): mixed => null);

		self::assertSame($parts->inputs, (new ReflectionProperty($parts->providerMode, 'inputs'))->getValue($parts->providerMode));
		self::assertSame($parts->inputs, (new ReflectionProperty($parts->graphMode, 'inputs'))->getValue($parts->graphMode));
		self::assertSame($parts->save, (new ReflectionProperty($parts->graphMode, 'save'))->getValue($parts->graphMode));
	}

	public function testTheSubjectLookupReadsThroughTheEnginesObjectService(): void {
		$found = new ObjectEntity();
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->once())->method('find')->willReturn($found);

		$parts = new TransitionEngineParts(services: $this->services($objects), loadSchema: static fn (ObjectEntity $object): mixed => null);

		self::assertSame($found, $parts->subjects->find(objectId: 'o-1'));
	}
}
