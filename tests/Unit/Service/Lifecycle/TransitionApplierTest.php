<?php

/**
 * Tests for TransitionApplier: the apply side of a transition clears its subject, picks the declared mode and
 * hands the static mode the string-type restorer.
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
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\StringTypedValuesRestorerInterface;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionProviderRegistry;
use OCA\OpenRegister\Service\Lifecycle\LifecycleWriteBoundary;
use OCA\OpenRegister\Service\Lifecycle\TransitionApplier;
use OCA\OpenRegister\Service\Lifecycle\TransitionCommand;
use OCA\OpenRegister\Service\Lifecycle\TransitionDispatch;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngineServices;
use OCA\OpenRegister\Service\Lifecycle\TransitionPlatform;
use OCA\OpenRegister\Service\Lifecycle\TransitionSubjects;
use OCA\OpenRegister\Service\Lifecycle\TransitionSubmission;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Service\Lifecycle\TransitionApplier
 * @uses   \OCA\OpenRegister\AppInfo\ClassAliasMap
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
final class TransitionApplierTest extends TestCase {
	private const LIFECYCLE = ['field' => 'status', 'transitions' => ['close' => ['from' => ['open'], 'to' => 'closed']]];

	private ObjectService&MockObject $objects;

	private PermissionHandler&MockObject $permissions;

	private ?Schema $schema;

	private ?array $annotation;

	protected function setUp(): void {
		$this->objects     = $this->createMock(ObjectService::class);
		$this->permissions = $this->createMock(PermissionHandler::class);
		$this->schema      = new Schema();
		$this->schema->setProperties(['status' => ['type' => 'string'], 'meta' => ['type' => 'string']]);
		$this->annotation = self::LIFECYCLE;

		$subject = new ObjectEntity();
		$subject->setUuid('o-1');
		$subject->setObject(['status' => 'open', 'meta' => ['a' => 1]]);
		$this->objects->method('find')->willReturn($subject);
	}

	private function applier(?StringTypedValuesRestorerInterface $restorer = null): TransitionApplier {
		$services = new TransitionEngineServices(
			new TransitionSubjects($this->objects, new SchemaCatalog($this->createMock(RegisterMapper::class), $this->createMock(SchemaMapper::class), $this->createMock(MagicMapperInterface::class))),
			new TransitionDispatch($this->createMock(IEventDispatcher::class), new LifecycleWriteBoundary(new LifecycleActionContext()), $this->createMock(LifecycleActionProviderRegistry::class)),
			new TransitionPlatform($this->createMock(IUserSession::class), $this->createMock(IAppConfig::class), new NullLogger()),
			$this->permissions,
			$restorer
		);
		$loadSchema = fn (ObjectEntity $object): ?Schema => $this->schema;

		return new TransitionApplier(
			services: $services,
			loadSchema: $loadSchema,
			annotationFor: fn (Schema $schema, ObjectEntity $object): ?array => $this->annotation
		);
	}

	private static function close(): TransitionCommand {
		return new TransitionCommand(objectId: 'o-1', submission: new TransitionSubmission(action: 'close', data: []));
	}

	public function testACallerWithoutUpdatePermissionIsRefusedBeforeAnySave(): void {
		$this->permissions->method('hasPermission')->willReturn(false);
		$this->objects->expects($this->never())->method('saveObject');
		$this->expectException(NotAuthorizedException::class);
		$this->expectExceptionMessage('You do not have permission to transition object "o-1".');

		$this->applier()->apply(command: self::close());
	}

	public function testAnObjectWithoutASchemaIsRefused(): void {
		$this->schema = null;
		$this->objects->expects($this->never())->method('saveObject');
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Object schema could not be resolved.');

		$this->applier()->apply(command: self::close());
	}

	public function testASchemaWithoutALifecycleIsRefused(): void {
		$this->permissions->method('hasPermission')->willReturn(true);
		$this->annotation = null;
		$this->schema->setSlug('cases');
		$this->objects->expects($this->never())->method('saveObject');
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Schema "cases" does not declare x-openregister-lifecycle.');

		$this->applier()->apply(command: self::close());
	}

	public function testAPermittedStaticMoveIsSavedWithTheUntouchedStringValuesRestored(): void {
		$this->permissions->method('hasPermission')->willReturn(true);
		$restorer = $this->createMock(StringTypedValuesRestorerInterface::class);
		$restorer->expects($this->once())->method('restoreStringTypedValues')
			->with(self::anything(), ['meta' => ['type' => 'string']])
			->willReturnCallback(static fn (array $data, array $properties): array => ['meta' => '{"a":1}'] + $data);
		$saved = new ObjectEntity();
		$this->objects->expects($this->once())->method('saveObject')
			->with(self::callback(static fn (array $data): bool => $data['status'] === 'closed' && $data['meta'] === '{"a":1}'))
			->willReturn($saved);

		self::assertSame($saved, $this->applier(restorer: $restorer)->apply(command: self::close()));
	}

	public function testTheSystemPathSkipsTheUpdateCheck(): void {
		$this->permissions->expects($this->never())->method('hasPermission');
		$saved = new ObjectEntity();
		$this->objects->expects($this->once())->method('saveObject')->willReturn($saved);

		self::assertSame($saved, $this->applier()->apply(command: self::close(), asSystemFor: 'learniq'));
	}
}
