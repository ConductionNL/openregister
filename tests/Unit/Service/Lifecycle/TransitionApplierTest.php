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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\TransitionApplier::class)]
final class TransitionApplierTest extends TestCase {
	private const LIFECYCLE = ['field' => 'status', 'transitions' => ['close' => ['from' => ['open'], 'to' => 'closed']]];

	private ObjectService&MockObject $objects;

	private PermissionHandler&MockObject $permissions;

	private ?Schema $schema;

	private ?array $annotation;

	protected function setUp(): void {
		$this->objects     = $this->createMock(originalClassName: ObjectService::class);
		$this->permissions = $this->createMock(originalClassName: PermissionHandler::class);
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
			subjects: new TransitionSubjects(objectService: $this->objects, catalog: new SchemaCatalog(registers: $this->createMock(originalClassName: RegisterMapper::class), schemas: $this->createMock(originalClassName: SchemaMapper::class), tables: $this->createMock(originalClassName: MagicMapperInterface::class))),
			dispatch: new TransitionDispatch(eventDispatcher: $this->createMock(originalClassName: IEventDispatcher::class), writeBoundary: new LifecycleWriteBoundary(actions: new LifecycleActionContext()), providerRegistry: $this->createMock(originalClassName: LifecycleActionProviderRegistry::class)),
			platform: new TransitionPlatform(userSession: $this->createMock(originalClassName: IUserSession::class), appConfig: $this->createMock(originalClassName: IAppConfig::class), logger: new NullLogger()),
			permissionHandler: $this->permissions,
			stringTypes: $restorer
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
		$this->expectException(exception: NotAuthorizedException::class);
		$this->expectExceptionMessage(message: 'You do not have permission to transition object "o-1".');

		$this->applier()->apply(command: self::close());
	}

	public function testAnObjectWithoutASchemaIsRefused(): void {
		$this->schema = null;
		$this->objects->expects($this->never())->method('saveObject');
		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'Object schema could not be resolved.');

		$this->applier()->apply(command: self::close());
	}

	public function testASchemaWithoutALifecycleIsRefused(): void {
		$this->permissions->method('hasPermission')->willReturn(true);
		$this->annotation = null;
		$this->schema->setSlug('cases');
		$this->objects->expects($this->never())->method('saveObject');
		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'Schema "cases" does not declare x-openregister-lifecycle.');

		$this->applier()->apply(command: self::close());
	}

	public function testAPermittedStaticMoveIsSavedWithTheUntouchedStringValuesRestored(): void {
		$this->permissions->method('hasPermission')->willReturn(true);
		$restorer = $this->createMock(originalClassName: StringTypedValuesRestorerInterface::class);
		$restorer->expects($this->once())->method('restoreStringTypedValues')
			->with(self::anything(), ['meta' => ['type' => 'string']])
			->willReturnCallback(static fn (array $data, array $properties): array => ['meta' => '{"a":1}'] + $data);
		$saved = new ObjectEntity();
		$this->objects->expects($this->once())->method('saveObject')
			->with(self::callback(callback: static fn (array $data): bool => $data['status'] === 'closed' && $data['meta'] === '{"a":1}'))
			->willReturn($saved);

		self::assertSame(expected: $saved, actual: $this->applier(restorer: $restorer)->apply(command: self::close()));
	}

	public function testTheSystemPathSkipsTheUpdateCheck(): void {
		$this->permissions->expects($this->never())->method('hasPermission');
		$saved = new ObjectEntity();
		$this->objects->expects($this->once())->method('saveObject')->willReturn($saved);

		self::assertSame(expected: $saved, actual: $this->applier()->apply(command: self::close(), asSystemFor: 'learniq'));
	}
}
