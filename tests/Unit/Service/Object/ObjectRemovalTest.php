<?php

/**
 * ObjectRemoval: a permanent delete removes the folder and the record, announces it and clears the caches.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit helpers use positional args.

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectDelete;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Event\DraftDeletedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFolderLookupInterface;
use OCA\OpenRegister\Service\Object\AuditRecording;
use OCA\OpenRegister\Service\Object\CacheHandlerInterface;
use OCA\OpenRegister\Service\Object\DeletionAttribution;
use OCA\OpenRegister\Service\Object\DeletionDelegates;
use OCA\OpenRegister\Service\Object\DeletionRecording;
use OCA\OpenRegister\Service\Object\DeletionStore;
use OCA\OpenRegister\Service\Object\DeletionTarget;
use OCA\OpenRegister\Service\Object\ObjectRemoval;
use OCA\OpenRegister\Kernel\Contracts\Core\SettingsServiceInterface;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\Folder;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicObjectDelete::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\AuditRecording::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DeletionAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DeletionDelegates::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DeletionRecording::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DeletionStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DeletionTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftRemovalRecord::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectEventGate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RemovedDraft::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\ObjectRemoval::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class ObjectRemovalTest extends TestCase {

	/**
	 * The object mapper the record is deleted through.
	 *
	 * @var MagicMapperInterface&MockObject
	 */
	private MagicMapperInterface&MockObject $mapper;

	/**
	 * The cache handler that is told about the delete.
	 *
	 * @var CacheHandlerInterface&MockObject
	 */
	private CacheHandlerInterface&MockObject $cache;

	/**
	 * The audit trail a removed draft is written to.
	 *
	 * @var AuditTrailMapperInterface&MockObject
	 */
	private AuditTrailMapperInterface&MockObject $trail;

	/**
	 * The deletion logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		$this->mapper = $this->createMock(MagicMapperInterface::class);
		$this->cache  = $this->createMock(CacheHandlerInterface::class);
		$this->trail  = $this->createMock(AuditTrailMapperInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	/**
	 * A removal with this file service and event dispatcher.
	 *
	 * @param ObjectFolderLookupInterface|null $files  The file service, or none.
	 * @param IEventDispatcher|null            $events The event dispatcher, or none.
	 *
	 * @return ObjectRemoval The removal.
	 */
	private function removal(?ObjectFolderLookupInterface $files=null, ?IEventDispatcher $events=null): ObjectRemoval {
		return new ObjectRemoval(
			store: new DeletionStore(objectEntityMapper: $this->mapper, cacheHandler: $this->cache, fileService: $files),
			recording: new DeletionRecording(
				audit: new AuditRecording(trail: $this->trail, logger: $this->logger),
				settingsService: $this->createMock(SettingsServiceInterface::class),
				attribution: new DeletionAttribution(
					$this->createMock(IUserSession::class),
					$this->createMock(OrganisationMapperInterface::class),
					$this->logger
				)
			),
			delegates: new DeletionDelegates(eventDispatcher: $events)
		);
	}

	/**
	 * A target object in register 3, schema 7.
	 *
	 * @param string|null $folder The folder binding, or none.
	 * @param string|null $status The lifecycle status.
	 *
	 * @return DeletionTarget The target.
	 */
	private function target(?string $folder=null, ?string $status=null): DeletionTarget {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');
		$object->setRegister('3');
		$object->setSchema('7');
		$object->setFolder($folder);
		$object->setStatus($status);

		return new DeletionTarget(object: $object, register: new Register(), schema: new Schema());
	}

	public function testTheRecordIsHardDeletedWithoutASecondGuardRoundAndTheCachesAreCleared(): void {
		$target = $this->target();
		$this->mapper->expects($this->once())->method('deleteObjectIn')->with(
			$this->callback(static fn (RegisterSchema $table): bool => $table->register === $target->register && $table->schema === $target->schema),
			$this->callback(static fn (MagicObjectDelete $delete): bool => $delete->entity === $target->object && $delete->hardDelete === true && $delete->dispatchEvents === false)
		);
		$this->cache->expects($this->once())->method('invalidateForObjectChange')->with(null, 'permanent_delete', 3, 7);

		$this->removal()->deletePermanently(target: $target);
	}

	public function testABoundFolderIsRemovedBeforeTheRecord(): void {
		$order  = [];
		$folder = $this->createMock(Folder::class);
		$folder->expects($this->once())->method('delete')->willReturnCallback(
			static function () use (&$order): void {
				$order[] = 'folder';
			}
		);
		$files = $this->createMock(ObjectFolderLookupInterface::class);
		$files->method('getObjectFolder')->willReturn($folder);
		$this->mapper->method('deleteObjectIn')->willReturnCallback(
			static function () use (&$order): ObjectEntity {
				$order[] = 'record';
				return new ObjectEntity();
			}
		);

		$this->removal(files: $files)->deletePermanently(target: $this->target(folder: '42'));

		$this->assertSame(['folder', 'record'], $order);
	}

	/**
	 * An object without a folder binding asks the file service nothing.
	 *
	 * @param string|null $binding The folder binding.
	 *
	 * @return void
	 */
	#[DataProvider('unboundFolders')]
	public function testAnObjectWithoutAFolderAsksTheFileServiceNothing(?string $binding): void {
		$files = $this->createMock(ObjectFolderLookupInterface::class);
		$files->expects($this->never())->method('getObjectFolder');
		$this->mapper->expects($this->once())->method('deleteObjectIn');

		$this->removal(files: $files)->deletePermanently(target: $this->target(folder: $binding));
	}

	/**
	 * @return array<string, array{0: ?string}>
	 */
	public static function unboundFolders(): array {
		return ['null' => [null], 'empty' => ['']];
	}

	public function testAFolderThatCannotBeRemovedIsLoggedAndTheRecordStillGoes(): void {
		$files = $this->createMock(ObjectFolderLookupInterface::class);
		$files->method('getObjectFolder')->willThrowException(new RuntimeException('folder gone'));
		$this->logger->expects($this->once())->method('warning')->with(
			'[DeleteObject] Failed to remove Nextcloud folder during permanent delete',
			$this->callback(static fn (array $context): bool => $context['uuid'] === 'obj-1' && $context['error'] === 'folder gone')
		);
		$this->mapper->expects($this->once())->method('deleteObjectIn');

		$this->removal(files: $files)->deletePermanently(target: $this->target(folder: '42'));
	}

	public function testAMissingFolderIsSkippedQuietly(): void {
		$files = $this->createMock(ObjectFolderLookupInterface::class);
		$files->method('getObjectFolder')->willReturn(null);
		$this->logger->expects($this->never())->method('warning');
		$this->mapper->expects($this->once())->method('deleteObjectIn');

		$this->removal(files: $files)->deletePermanently(target: $this->target(folder: '42'));
	}

	public function testAPublishedObjectAnnouncesAnObjectDeletedEventAndWritesNoDraftAudit(): void {
		$events = $this->createMock(IEventDispatcher::class);
		$events->expects($this->once())->method('dispatchTyped')->with($this->isInstanceOf(ObjectDeletedEvent::class));
		$this->trail->expects($this->never())->method('writeObjectEvent');

		$this->removal(events: $events)->deletePermanently(target: $this->target(status: 'active'));
	}

	public function testADraftAnnouncesADraftDeletedEventAndWritesItsRemovalToTheAuditTrail(): void {
		$events = $this->createMock(IEventDispatcher::class);
		$events->expects($this->once())->method('dispatchTyped')->with($this->isInstanceOf(DraftDeletedEvent::class));
		$this->trail->expects($this->once())->method('writeObjectEvent');

		$this->removal(events: $events)->deletePermanently(target: $this->target(status: ObjectEntity::STATUS_DRAFT));
	}

	public function testWithoutADispatcherADraftRemovalIsStillAudited(): void {
		$this->trail->expects($this->once())->method('writeObjectEvent');
		$this->mapper->expects($this->once())->method('deleteObjectIn');

		$this->removal()->deletePermanently(target: $this->target(status: ObjectEntity::STATUS_DRAFT));
	}
}
