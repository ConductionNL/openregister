<?php

/**
 * Tests for LifecycleActionListing: the read side of a lifecycle lists the actions a reader may see, and reads the
 * schema and lifecycle annotation the apply side shares.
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
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionListing;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionProviderRegistry;
use OCA\OpenRegister\Service\Lifecycle\LifecycleStaticMode;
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
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleActionListing::class)]
final class LifecycleActionListingTest extends TestCase {
	private const LIFECYCLE = [
		'field'       => 'status',
		'transitions' => [
			'close'  => ['from' => ['open'], 'to' => 'closed'],
			'reopen' => ['from' => ['closed'], 'to' => 'open'],
		],
	];

	private ObjectService&MockObject $objects;

	private SchemaMapper&MockObject $schemas;

	private PermissionHandler&MockObject $permissions;

	protected function setUp(): void {
		$this->objects     = $this->createMock(originalClassName: ObjectService::class);
		$this->schemas     = $this->createMock(originalClassName: SchemaMapper::class);
		$this->permissions = $this->createMock(originalClassName: PermissionHandler::class);
	}

	private function listing(): LifecycleActionListing {
		$services = new TransitionEngineServices(
			subjects: new TransitionSubjects(objectService: $this->objects, catalog: new SchemaCatalog(registers: $this->createMock(originalClassName: RegisterMapper::class), schemas: $this->schemas, tables: $this->createMock(originalClassName: MagicMapperInterface::class))),
			dispatch: new TransitionDispatch(eventDispatcher: $this->createMock(originalClassName: IEventDispatcher::class), writeBoundary: new LifecycleWriteBoundary(actions: new LifecycleActionContext()), providerRegistry: $this->createMock(originalClassName: LifecycleActionProviderRegistry::class)),
			platform: new TransitionPlatform(userSession: $this->createMock(originalClassName: IUserSession::class), appConfig: $this->createMock(originalClassName: IAppConfig::class), logger: new NullLogger()),
			permissionHandler: $this->permissions
		);

		$parts = new TransitionEngineParts(services: $services, loadSchema: static fn (ObjectEntity $object): mixed => null);

		return new LifecycleActionListing(
			services: $services,
			parts: $parts,
			staticMode: new LifecycleStaticMode(
				words: $parts->words,
				inputs: $parts->inputs,
				save: $parts->save,
				announce: $parts->announcer->announce(...),
				loadSchema: static fn (ObjectEntity $object): mixed => null
			)
		);
	}

	private function subject(string $schemaRef = '7'): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('o-1');
		$object->setSchema($schemaRef);
		$object->setObject(['status' => 'open']);
		$this->objects->method('find')->willReturn($object);

		return $object;
	}

	private static function schema(?array $lifecycle): Schema {
		$schema = new Schema();
		$schema->setConfiguration($lifecycle === null ? [] : ['x-openregister-lifecycle' => $lifecycle]);

		return $schema;
	}

	public function testAReaderSeesTheStaticActionsThatLeaveTheCurrentState(): void {
		$this->subject();
		$this->schemas->method('find')->willReturn(self::schema(lifecycle: self::LIFECYCLE));
		$this->permissions->method('hasPermission')->willReturn(true);

		self::assertSame(expected: ['close'], actual: array_column($this->listing()->actions(objectId: 'o-1'), 'action'));
	}

	public function testACallerWhoMayNotReadTheObjectIsRefused(): void {
		$this->subject();
		$this->schemas->method('find')->willReturn(self::schema(lifecycle: self::LIFECYCLE));
		$this->permissions->method('hasPermission')->willReturn(false);
		$this->expectException(exception: NotAuthorizedException::class);
		$this->expectExceptionMessage(message: 'You do not have permission to read object "o-1".');

		$this->listing()->actions(objectId: 'o-1');
	}

	public function testNoSchemaOrNoLifecycleListsNothing(): void {
		$this->subject();
		$this->permissions->method('hasPermission')->willReturn(true);
		$this->schemas->method('find')->willReturnOnConsecutiveCalls(self::schema(lifecycle: null), self::throwException(exception: new RuntimeException('gone')));

		self::assertSame(expected: [], actual: $this->listing()->actions(objectId: 'o-1'));
		self::assertSame(expected: [], actual: $this->listing()->actions(objectId: 'o-1'));
	}

	public function testTheSchemaIsReadWithoutTheOrganisationFilterAndNotForAnEmptyReference(): void {
		$schema = self::schema(lifecycle: self::LIFECYCLE);
		$this->schemas->expects($this->once())->method('find')->with('7', [], true, false)->willReturn($schema);
		$listing = $this->listing();

		self::assertSame(expected: $schema, actual: $listing->schemaOf(object: $this->subject()));
		$empty = new ObjectEntity();
		$empty->setSchema('');
		self::assertNull(actual: $listing->schemaOf(object: $empty));
	}

	public function testTheDeclaredLifecycleIsTheSchemasAnnotationOrNull(): void {
		$listing = $this->listing();

		self::assertSame(expected: self::LIFECYCLE, actual: $listing->declared(schema: self::schema(lifecycle: self::LIFECYCLE)));
		self::assertNull(actual: $listing->declared(schema: self::schema(lifecycle: null)));
		self::assertSame(expected: self::LIFECYCLE, actual: $listing->annotationFor(schema: self::schema(lifecycle: self::LIFECYCLE), object: new ObjectEntity()));
	}
}
