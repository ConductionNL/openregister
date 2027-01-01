<?php

/**
 * Tests for TransitionBoundary: a named transition runs inside the boundary, as its actor when one is given, and
 * the system path refuses an app-less call.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use InvalidArgumentException;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionProviderRegistry;
use OCA\OpenRegister\Service\Lifecycle\LifecycleWriteBoundary;
use OCA\OpenRegister\Service\Lifecycle\TransitionApplier;
use OCA\OpenRegister\Service\Lifecycle\TransitionBoundary;
use OCA\OpenRegister\Service\Lifecycle\TransitionDispatch;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngineServices;
use OCA\OpenRegister\Service\Lifecycle\TransitionPlatform;
use OCA\OpenRegister\Service\Lifecycle\TransitionSubjects;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[\PHPUnit\Framework\Attributes\CoversClass(\OCA\OpenRegister\Service\Lifecycle\TransitionBoundary::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Event\ObjectTransitionedEvent::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\CauseFrame::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\GraphMoveCatalogue::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\GraphSiblingRead::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleActionWords::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleCallerPermission::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleGraphCandidates::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleGraphMode::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleProviderMode::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleProviderMove::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleStaticMode::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleWriteBoundary::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\SystemApproval::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionActor::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionAnnouncer::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionApplier::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionCommand::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionDispatch::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionEngineParts::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionEngineServices::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionEventScope::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionInputPaths::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionInputs::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionMove::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionPlatform::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionRequest::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionRun::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionSave::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionSubjectLookup::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionSubjects::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionSubmission::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionSystemRun::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\PermissionAsk::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
final class TransitionBoundaryTest extends TestCase {
	private ObjectService&MockObject $objects;

	private PermissionHandler&MockObject $permissions;

	private ObjectEntity $saved;

	protected function setUp(): void {
		$this->objects     = $this->createMock(type: ObjectService::class);
		$this->permissions = $this->createMock(type: PermissionHandler::class);
		$this->saved       = new ObjectEntity();

		$subject = new ObjectEntity();
		$subject->setUuid('o-1');
		$subject->setObject(['status' => 'open']);
		$this->objects->method('find')->willReturn($subject);
	}

	private function boundary(): TransitionBoundary {
		$services = new TransitionEngineServices(
			subjects: new TransitionSubjects(objectService: $this->objects, catalog: new SchemaCatalog(registers: $this->createMock(type: RegisterMapper::class), schemas: $this->createMock(type: SchemaMapper::class), tables: $this->createMock(type: MagicMapperInterface::class))),
			dispatch: new TransitionDispatch(eventDispatcher: $this->createMock(type: IEventDispatcher::class), writeBoundary: new LifecycleWriteBoundary(actions: new LifecycleActionContext()), providerRegistry: $this->createMock(type: LifecycleActionProviderRegistry::class)),
			platform: new TransitionPlatform(userSession: $this->createMock(type: IUserSession::class), appConfig: $this->createMock(type: IAppConfig::class), logger: new NullLogger()),
			permissionHandler: $this->permissions
		);

		return new TransitionBoundary(
			services: $services,
			applier: new TransitionApplier(
				services: $services,
				loadSchema: static fn (ObjectEntity $object): Schema => new Schema(),
				annotationFor: static fn (Schema $schema, ObjectEntity $object): array => ['field' => 'status', 'transitions' => ['close' => ['from' => ['open'], 'to' => 'closed']]]
			)
		);
	}

	public function testWithoutAnActorTheMoveRunsAsTheSessionUser(): void {
		$this->permissions->method('hasPermission')->willReturn(true);
		$this->objects->expects($this->never())->method('runAs');
		$this->objects->expects($this->once())->method('saveObject')->willReturn($this->saved);

		self::assertSame(expected: $this->saved, actual: $this->boundary()->asActor(objectId: 'o-1', action: 'close', data: [], actor: null));
	}

	public function testWithAnActorTheWholeMoveRunsAsThatUser(): void {
		$actor = $this->createMock(type: IUser::class);
		$this->permissions->method('hasPermission')->willReturn(true);
		$this->objects->method('saveObject')->willReturn($this->saved);
		$this->objects->expects($this->once())->method('runAs')
			->with($actor, self::isInstanceOf(className: \Closure::class))
			->willReturnCallback(static fn (IUser $user, \Closure $move): mixed => $move());

		self::assertSame(expected: $this->saved, actual: $this->boundary()->asActor(objectId: 'o-1', action: 'close', data: [], actor: $actor));
	}

	public function testTheSystemPathNeedsTheApprovingApp(): void {
		$this->objects->expects($this->never())->method('saveObject');
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'A transition run as the system must name the app that approved the caller.');

		$this->boundary()->asSystem(objectId: 'o-1', action: 'close', data: [], app: '  ');
	}

	public function testTheSystemPathSavesWithoutTheUpdateCheck(): void {
		$this->permissions->expects($this->never())->method('hasPermission');
		$this->objects->expects($this->once())->method('saveObject')->willReturn($this->saved);

		self::assertSame(expected: $this->saved, actual: $this->boundary()->asSystem(objectId: 'o-1', action: 'close', data: [], app: 'learniq'));
	}
}
