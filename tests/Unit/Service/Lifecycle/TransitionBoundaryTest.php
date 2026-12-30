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
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * @covers \OCA\OpenRegister\Service\Lifecycle\TransitionBoundary
 * @uses   \OCA\OpenRegister\Db\ObjectEntity
 * @uses   \OCA\OpenRegister\Db\Schema
 * @uses   \OCA\OpenRegister\Db\SchemaCatalog
 * @uses   \OCA\OpenRegister\Event\ObjectTransitionedEvent
 * @uses   \OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef
 * @uses   \OCA\OpenRegister\Service\CauseFrame
 * @uses   \OCA\OpenRegister\Service\Lifecycle\GraphMoveCatalogue
 * @uses   \OCA\OpenRegister\Service\Lifecycle\GraphSiblingRead
 * @uses   \OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext
 * @uses   \OCA\OpenRegister\Service\Lifecycle\LifecycleActionWords
 * @uses   \OCA\OpenRegister\Service\Lifecycle\LifecycleCallerPermission
 * @uses   \OCA\OpenRegister\Service\Lifecycle\LifecycleGraphCandidates
 * @uses   \OCA\OpenRegister\Service\Lifecycle\LifecycleGraphMode
 * @uses   \OCA\OpenRegister\Service\Lifecycle\LifecycleProviderMode
 * @uses   \OCA\OpenRegister\Service\Lifecycle\LifecycleProviderMove
 * @uses   \OCA\OpenRegister\Service\Lifecycle\LifecycleStaticMode
 * @uses   \OCA\OpenRegister\Service\Lifecycle\LifecycleWriteBoundary
 * @uses   \OCA\OpenRegister\Service\Lifecycle\SystemApproval
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionActor
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionAnnouncer
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionApplier
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionCommand
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionDispatch
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionEngineParts
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionEngineServices
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionEventScope
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionInputPaths
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionInputs
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionMove
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionPlatform
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionRequest
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionRun
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionSave
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionSubjectLookup
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionSubjects
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionSubmission
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionSystemRun
 * @uses   \OCA\OpenRegister\Service\Object\PermissionAsk
 * @uses   \OCA\OpenRegister\Service\WriteCause
 */
final class TransitionBoundaryTest extends TestCase {
	private ObjectService&MockObject $objects;

	private PermissionHandler&MockObject $permissions;

	private ObjectEntity $saved;

	protected function setUp(): void {
		$this->objects     = $this->createMock(ObjectService::class);
		$this->permissions = $this->createMock(PermissionHandler::class);
		$this->saved       = new ObjectEntity();

		$subject = new ObjectEntity();
		$subject->setUuid('o-1');
		$subject->setObject(['status' => 'open']);
		$this->objects->method('find')->willReturn($subject);
	}

	private function boundary(): TransitionBoundary {
		$services = new TransitionEngineServices(
			new TransitionSubjects($this->objects, new SchemaCatalog($this->createMock(RegisterMapper::class), $this->createMock(SchemaMapper::class), $this->createMock(MagicMapperInterface::class))),
			new TransitionDispatch($this->createMock(IEventDispatcher::class), new LifecycleWriteBoundary(new LifecycleActionContext()), $this->createMock(LifecycleActionProviderRegistry::class)),
			new TransitionPlatform($this->createMock(IUserSession::class), $this->createMock(IAppConfig::class), new NullLogger()),
			$this->permissions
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

		self::assertSame($this->saved, $this->boundary()->asActor(objectId: 'o-1', action: 'close', data: [], actor: null));
	}

	public function testWithAnActorTheWholeMoveRunsAsThatUser(): void {
		$actor = $this->createMock(IUser::class);
		$this->permissions->method('hasPermission')->willReturn(true);
		$this->objects->method('saveObject')->willReturn($this->saved);
		$this->objects->expects($this->once())->method('runAs')
			->with($actor, self::isInstanceOf(\Closure::class))
			->willReturnCallback(static fn (IUser $user, \Closure $move): mixed => $move());

		self::assertSame($this->saved, $this->boundary()->asActor(objectId: 'o-1', action: 'close', data: [], actor: $actor));
	}

	public function testTheSystemPathNeedsTheApprovingApp(): void {
		$this->objects->expects($this->never())->method('saveObject');
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('A transition run as the system must name the app that approved the caller.');

		$this->boundary()->asSystem(objectId: 'o-1', action: 'close', data: [], app: '  ');
	}

	public function testTheSystemPathSavesWithoutTheUpdateCheck(): void {
		$this->permissions->expects($this->never())->method('hasPermission');
		$this->objects->expects($this->once())->method('saveObject')->willReturn($this->saved);

		self::assertSame($this->saved, $this->boundary()->asSystem(objectId: 'o-1', action: 'close', data: [], app: 'learniq'));
	}
}
