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
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Service\Lifecycle\LifecycleActionListing
 * @uses   \OCA\OpenRegister\Db\ObjectEntity
 * @uses   \OCA\OpenRegister\Db\Schema
 * @uses   \OCA\OpenRegister\Db\SchemaCatalog
 * @uses   \OCA\OpenRegister\Db\Schema\SchemaHydrateInput
 * @uses   \OCA\OpenRegister\Service\CauseFrame
 * @uses   \OCA\OpenRegister\Service\Lifecycle\GraphMoveCatalogue
 * @uses   \OCA\OpenRegister\Service\Lifecycle\GraphSiblingRead
 * @uses   \OCA\OpenRegister\Service\Lifecycle\LifecycleActionWords
 * @uses   \OCA\OpenRegister\Service\Lifecycle\LifecycleCallerPermission
 * @uses   \OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeMode
 * @uses   \OCA\OpenRegister\Service\Lifecycle\LifecycleGraphCandidates
 * @uses   \OCA\OpenRegister\Service\Lifecycle\LifecycleGraphMode
 * @uses   \OCA\OpenRegister\Service\Lifecycle\LifecycleProviderMode
 * @uses   \OCA\OpenRegister\Service\Lifecycle\LifecycleProviderMove
 * @uses   \OCA\OpenRegister\Service\Lifecycle\LifecycleStaticMode
 * @uses   \OCA\OpenRegister\Service\Lifecycle\LifecycleWriteBoundary
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionAnnouncer
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionDispatch
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionEngineParts
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionEngineServices
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionEventScope
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionInputs
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionPlatform
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionSave
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionSubjectLookup
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionSubjects
 * @uses   \OCA\OpenRegister\Service\Object\PermissionAsk
 * @uses   \OCA\OpenRegister\Service\WriteCause
 */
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
		$this->objects     = $this->createMock(ObjectService::class);
		$this->schemas     = $this->createMock(SchemaMapper::class);
		$this->permissions = $this->createMock(PermissionHandler::class);
	}

	private function listing(): LifecycleActionListing {
		$services = new TransitionEngineServices(
			new TransitionSubjects($this->objects, new SchemaCatalog($this->createMock(RegisterMapper::class), $this->schemas, $this->createMock(MagicMapperInterface::class))),
			new TransitionDispatch($this->createMock(IEventDispatcher::class), new LifecycleWriteBoundary(new LifecycleActionContext()), $this->createMock(LifecycleActionProviderRegistry::class)),
			new TransitionPlatform($this->createMock(IUserSession::class), $this->createMock(IAppConfig::class), new NullLogger()),
			$this->permissions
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
		$this->schemas->method('find')->willReturn(self::schema(self::LIFECYCLE));
		$this->permissions->method('hasPermission')->willReturn(true);

		self::assertSame(['close'], array_column($this->listing()->actions(objectId: 'o-1'), 'action'));
	}

	public function testACallerWhoMayNotReadTheObjectIsRefused(): void {
		$this->subject();
		$this->schemas->method('find')->willReturn(self::schema(self::LIFECYCLE));
		$this->permissions->method('hasPermission')->willReturn(false);
		$this->expectException(NotAuthorizedException::class);
		$this->expectExceptionMessage('You do not have permission to read object "o-1".');

		$this->listing()->actions(objectId: 'o-1');
	}

	public function testNoSchemaOrNoLifecycleListsNothing(): void {
		$this->subject();
		$this->permissions->method('hasPermission')->willReturn(true);
		$this->schemas->method('find')->willReturnOnConsecutiveCalls(self::schema(null), self::throwException(new RuntimeException('gone')));

		self::assertSame([], $this->listing()->actions(objectId: 'o-1'));
		self::assertSame([], $this->listing()->actions(objectId: 'o-1'));
	}

	public function testTheSchemaIsReadWithoutTheOrganisationFilterAndNotForAnEmptyReference(): void {
		$schema = self::schema(self::LIFECYCLE);
		$this->schemas->expects($this->once())->method('find')->with('7', [], true, false)->willReturn($schema);
		$listing = $this->listing();

		self::assertSame($schema, $listing->schemaOf(object: $this->subject()));
		$empty = new ObjectEntity();
		$empty->setSchema('');
		self::assertNull($listing->schemaOf(object: $empty));
	}

	public function testTheDeclaredLifecycleIsTheSchemasAnnotationOrNull(): void {
		$listing = $this->listing();

		self::assertSame(self::LIFECYCLE, $listing->declared(schema: self::schema(self::LIFECYCLE)));
		self::assertNull($listing->declared(schema: self::schema(null)));
		self::assertSame(self::LIFECYCLE, $listing->annotationFor(schema: self::schema(self::LIFECYCLE), object: new ObjectEntity()));
	}
}
