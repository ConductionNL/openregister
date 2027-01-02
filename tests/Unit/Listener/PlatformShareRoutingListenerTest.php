<?php

/**
 * A platform share of an object folder passes the schema's opt-in and the permission mapping.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/platform-share-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Tests\Unit\Support\OneServiceContainer;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Listener\PlatformShareRoutingListener;
use OCA\OpenRegister\Service\Rbac\ObjectSharingServiceInterface;
use OCA\OpenRegister\Service\Sharing\PlatformShareGate;
use OCA\OpenRegister\Service\Sharing\PlatformShareObjects;
use OCP\Constants;
use OCP\EventDispatcher\Event;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\IRequest;
use OCP\Share\Events\BeforeShareCreatedEvent;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Listener\PlatformShareRoutingListener::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\PlatformShareGate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\PlatformShareObjects::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\PlatformSharePermissions::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\AnnotationVocabulary::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValueRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\LinkedTypesRule::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\VocabularyEntries::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\WriteOnlyPathsDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calendar\ObjectDateDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\TrimmedRequestParam::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calendar\CalendarDateDeclarationCheck::class)]
final class PlatformShareRoutingListenerTest extends TestCase {

	private const UUID = '710d44a4-0000-4000-8000-000000000002';

	private const FOLDER_ID = 4242;

	/**
	 * The request path the share is created on.
	 *
	 * @var string
	 */
	private string $path = '/ocs/v2.php/apps/files_sharing/api/v1/shares';

	/**
	 * The object's schema configuration.
	 *
	 * @var array<string, mixed>
	 */
	private array $configuration = ['platformSharing' => true];

	/**
	 * The objects the uuid lookup answers.
	 *
	 * @var list<ObjectEntity>
	 */
	private array $found = [];

	/**
	 * The uuid lookup.
	 *
	 * @var MagicMapperInterface&MockObject
	 */
	private MagicMapperInterface&MockObject $objects;

	protected function setUp(): void {
		parent::setUp();
		$this->found   = [$this->object(folder: (string)self::FOLDER_ID)];
		$this->objects = $this->createMock(MagicMapperInterface::class);
		$this->objects->method('findStoredAcrossAllMagicTables')->willReturnCallback(
			fn (array $uuids): array => $uuids === [self::UUID] ? $this->found : []
		);
	}

	private function object(string $folder): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid(self::UUID);
		$object->setSchema('7');
		$object->setFolder($folder);

		return $object;
	}

	private function listener(): PlatformShareRoutingListener {
		$request = $this->createMock(IRequest::class);
		$request->method('getPathInfo')->willReturnCallback(fn (): string => $this->path);

		$schema = new Schema();
		$schema->setSlug('zaken');
		$schema->setConfiguration($this->configuration);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturnCallback(
			static fn (string|int $id): Schema => (string)$id === '7' ? $schema : throw new \RuntimeException('no schema ' . $id)
		);

		return new PlatformShareRoutingListener(
			request: $request,
			shareObjects: new PlatformShareObjects(objects: $this->objects, schemas: $schemas),
			container: new OneServiceContainer(PlatformShareGate::class, new PlatformShareGate(sharing: $this->createMock(ObjectSharingServiceInterface::class))),
			logger: $this->createMock(LoggerInterface::class)
		);
	}

	public function testAShareOutsideThePlatformApiNeverBuildsTheGate(): void {
		$request = $this->createMock(\OCP\IRequest::class);
		$request->method('getPathInfo')->willReturn('/apps/files_sharing/api/v1/shares');
		$container = $this->createMock(\Psr\Container\ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$listener = new PlatformShareRoutingListener(
			request: $request,
			shareObjects: new PlatformShareObjects(objects: $this->objects, schemas: $this->createMock(SchemaMapperInterface::class)),
			container: $container,
			logger: $this->createMock(LoggerInterface::class)
		);
		$event = $this->createMock(\OCP\Share\Events\BeforeShareCreatedEvent::class);
		$event->expects($this->never())->method('setError');

		$listener->handle($event);
	}

	public function testAnUnreadableRequestPathIsNotThePlatformApi(): void {
		$request = $this->createMock(\OCP\IRequest::class);
		$request->method('getPathInfo')->willThrowException(new \RuntimeException('no path info'));
		$container = $this->createMock(\Psr\Container\ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$listener = new PlatformShareRoutingListener(
			request: $request,
			shareObjects: new PlatformShareObjects(objects: $this->objects, schemas: $this->createMock(SchemaMapperInterface::class)),
			container: $container,
			logger: $this->createMock(LoggerInterface::class)
		);
		$event = $this->createMock(\OCP\Share\Events\BeforeShareCreatedEvent::class);
		$event->expects($this->never())->method('setError');

		$listener->handle($event);
	}

	private function folder(string $name, int $id = self::FOLDER_ID): Folder {
		$folder = $this->createMock(Folder::class);
		$folder->method('getName')->willReturn($name);
		$folder->method('getId')->willReturn($id);

		return $folder;
	}

	/**
	 * The share's error after the listener ran, or null when it let the share through.
	 */
	private function errorFor(int $permissions, ?\OCP\Files\Node $node = null): ?string {
		$share = $this->createMock(IShare::class);
		$share->method('getNode')->willReturn($node ?? $this->folder(name: self::UUID));
		$share->method('getPermissions')->willReturn($permissions);

		$event = new BeforeShareCreatedEvent($share);
		$this->listener()->handle($event);

		// Core throws the error only when propagation is stopped as well (Share20\Manager::createShare()).
		if ($event->getError() !== null && $event->isPropagationStopped() === false) {
			return 'ignored by core: ' . $event->getError();
		}

		return $event->getError();
	}

	public function testAReadShareOfAnOptedInObjectIsLetThrough(): void {
		$this->assertNull($this->errorFor(permissions: Constants::PERMISSION_READ));
	}

	public function testAReadAndUpdateShareIsLetThrough(): void {
		$this->assertNull($this->errorFor(permissions: Constants::PERMISSION_READ | Constants::PERMISSION_UPDATE));
	}

	/**
	 * @spec openspec/specs/platform-share-provider/spec.md#requirement-an-object-share-is-a-nextcloud-share-req-psh-001
	 */
	public function testAnOptedOutSchemaIsNotOffered(): void {
		$this->configuration = [];

		$this->assertSame('This record is not offered for sharing here', $this->errorFor(permissions: Constants::PERMISSION_READ));
	}

	public function testAnUnmappedBitIsRefusedNamingTheBit(): void {
		$this->assertSame(
			'Permission bit 8 (delete) maps to no object verb',
			$this->errorFor(permissions: Constants::PERMISSION_READ | Constants::PERMISSION_DELETE)
		);
	}

	public function testTheFilesDefaultFolderShareIsRefusedOnItsFirstUnmappedBit(): void {
		$this->assertSame('Permission bit 4 (create) maps to no object verb', $this->errorFor(permissions: Constants::PERMISSION_ALL));
	}

	public function testTheOptInIsCheckedBeforeTheBits(): void {
		$this->configuration = ['platformSharing' => false];

		$this->assertSame('This record is not offered for sharing here', $this->errorFor(permissions: Constants::PERMISSION_DELETE));
	}

	public function testAnUnloadableSchemaIsRefused(): void {
		$this->found = [$this->object(folder: (string)self::FOLDER_ID)];
		$this->found[0]->setSchema('99');

		$this->assertSame('This record is not offered for sharing here', $this->errorFor(permissions: Constants::PERMISSION_READ));
	}

	public function testOpenRegistersOwnShareWritesAreNotGated(): void {
		$this->path          = '/apps/openregister/api/objects/zaken/case/' . self::UUID . '/shares';
		$this->configuration = [];

		$this->assertNull($this->errorFor(permissions: Constants::PERMISSION_ALL));
	}

	public function testAFolderNotNamedByAUuidIsNotAnObjectFolder(): void {
		$this->objects->expects($this->never())->method('findStoredAcrossAllMagicTables');

		$this->assertNull($this->errorFor(permissions: Constants::PERMISSION_ALL, node: $this->folder(name: 'Projects')));
	}

	public function testAUuidNamedFolderTheObjectDoesNotRecordIsNotGated(): void {
		$this->assertNull($this->errorFor(permissions: Constants::PERMISSION_ALL, node: $this->folder(name: self::UUID, id: 99)));
	}

	public function testAUuidWithNoObjectIsNotGated(): void {
		$this->found = [];

		$this->assertNull($this->errorFor(permissions: Constants::PERMISSION_ALL));
	}

	public function testAFailingObjectLookupRefusesTheShare(): void {
		$this->objects = $this->createMock(MagicMapperInterface::class);
		$this->objects->method('findStoredAcrossAllMagicTables')->willThrowException(new \RuntimeException('database gone'));

		$this->assertSame('This record is not offered for sharing here', $this->errorFor(permissions: Constants::PERMISSION_READ));
	}

	public function testAnUnreadableNodeRefusesTheShare(): void {
		$share = $this->createMock(IShare::class);
		$share->method('getNode')->willThrowException(new \OCP\Files\NotFoundException('gone'));
		$share->method('getPermissions')->willReturn(Constants::PERMISSION_READ);

		$event = new BeforeShareCreatedEvent($share);
		$this->listener()->handle($event);

		$this->assertSame('This record is not offered for sharing here', $event->getError());
		$this->assertTrue($event->isPropagationStopped(), 'core ignores an error without stopped propagation');
	}

	public function testAFileIsNotAnObjectFolder(): void {
		$file = $this->createMock(File::class);
		$file->method('getName')->willReturn(self::UUID);

		$this->assertNull($this->errorFor(permissions: Constants::PERMISSION_ALL, node: $file));
	}

	public function testAnotherEventIsIgnored(): void {
		$this->objects->expects($this->never())->method('findStoredAcrossAllMagicTables');

		$this->listener()->handle(new Event());
		$this->addToAssertionCount(1);
	}
}
