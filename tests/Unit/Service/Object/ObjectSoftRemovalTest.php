<?php

declare(strict_types=1);

/*
 * ObjectSoftRemoval Unit Tests
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\AuditRecording;
use OCA\OpenRegister\Service\Object\CacheHandler;
use OCA\OpenRegister\Service\Object\DeletionAttribution;
use OCA\OpenRegister\Service\Object\DeletionDelegates;
use OCA\OpenRegister\Service\Object\DeletionRecording;
use OCA\OpenRegister\Service\Object\DeletionStore;
use OCA\OpenRegister\Service\Object\DeletionTarget;
use OCA\OpenRegister\Service\Object\ObjectSoftRemoval;
use OCA\OpenRegister\Service\SettingsService;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A soft delete stamps the deleting user, invalidates caches, audits unless audit trails are off, and announces a soft delete.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
class ObjectSoftRemovalTest extends TestCase {

	/**
	 * @var MagicMapper&MockObject
	 */
	private $mapper;

	/**
	 * @var CacheHandler&MockObject
	 */
	private $cache;

	/**
	 * @var AuditTrailMapper&MockObject
	 */
	private $trail;

	/**
	 * @var SettingsService&MockObject
	 */
	private $settings;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private $logger;

	/**
	 * @var IUserSession&MockObject
	 */
	private $session;

	/**
	 * @var IEventDispatcher&MockObject
	 */
	private $events;

	/**
	 * Fresh mocks for every test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->mapper   = $this->createMock(MagicMapper::class);
		$this->cache    = $this->createMock(CacheHandler::class);
		$this->trail    = $this->createMock(AuditTrailMapper::class);
		$this->settings = $this->createMock(SettingsService::class);
		$this->logger   = $this->createMock(LoggerInterface::class);
		$this->session  = $this->createMock(IUserSession::class);
		$this->events   = $this->createMock(IEventDispatcher::class);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->session->method('getUser')->willReturn($user);
	}//end setUp()

	/**
	 * The unit over the mocks.
	 *
	 * @param bool $withEvents Whether an event dispatcher is wired.
	 *
	 * @return ObjectSoftRemoval
	 */
	private function removal(bool $withEvents = true): ObjectSoftRemoval {
		return new ObjectSoftRemoval(
			store: new DeletionStore(objectEntityMapper: $this->mapper, cacheHandler: $this->cache),
			recording: new DeletionRecording(
				audit: new AuditRecording(trail: $this->trail, logger: $this->logger),
				settingsService: $this->settings,
				attribution: new DeletionAttribution(
					userSession: $this->session,
					organisationMapper: $this->createMock(OrganisationMapper::class),
					logger: $this->logger
				)
			),
			delegates: new DeletionDelegates(eventDispatcher: ($withEvents === true ? $this->events : null))
		);
	}//end removal()

	/**
	 * An object to delete.
	 *
	 * @param string $folder The bound folder id, empty for none.
	 *
	 * @return ObjectEntity
	 */
	private function entity(string $folder = ''): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('uuid-1');
		$entity->setFolder(($folder === '' ? null : $folder));
		return $entity;
	}//end entity()

	/**
	 * The target of the delete.
	 *
	 * @param ObjectEntity $entity The object.
	 *
	 * @return DeletionTarget
	 */
	private function target(ObjectEntity $entity): DeletionTarget {
		return new DeletionTarget(object: $entity, register: new Register(), schema: new Schema());
	}//end target()

	/**
	 * The delete is stamped with the session user and persisted with the pre-delete state as the old entity.
	 *
	 * @return void
	 */
	public function testSoftDeleteStampsTheUserAndPersistsWithTheOldState(): void {
		$entity = $this->entity();
		$this->settings->method('getRetentionSettingsOnly')->willReturn(['auditTrailsEnabled' => false]);
		$this->mapper->expects($this->once())->method('update')->with(
			$this->callback(static fn ($e): bool => $e->getDeleted()['deletedBy'] === 'alice'),
			$this->anything(),
			$this->anything(),
			$this->callback(static fn ($old): bool => $old->getDeleted() === [])
		);

		$this->removal()->softDelete($this->target($entity), null);

		$deleted = $entity->getDeleted();
		$this->assertSame('alice', $deleted['deletedBy']);
		$this->assertSame('uuid-1', $deleted['objectId']);
		$this->assertSame($deleted['deletedAt'], $entity->getUpdated()->format(DATE_ATOM));
	}//end testSoftDeleteStampsTheUserAndPersistsWithTheOldState()

	/**
	 * A cache failure leaves the deletion standing and the soft event is still announced.
	 *
	 * @return void
	 */
	public function testACacheFailureDoesNotAbortTheDelete(): void {
		$this->settings->method('getRetentionSettingsOnly')->willReturn(['auditTrailsEnabled' => false]);
		$this->cache->expects($this->once())->method('invalidateForObjectChange')->willThrowException(new \Exception('cache down'));
		$this->events->expects($this->once())->method('dispatchTyped');

		$this->removal()->softDelete($this->target($this->entity()), null);
	}//end testACacheFailureDoesNotAbortTheDelete()

	/**
	 * With audit trails on, the delete is audited as `delete` and the entry keeps the bound folder.
	 *
	 * @return void
	 */
	public function testAnAuditedDeleteRecordsTheFolderAndTheLastLog(): void {
		$entity = $this->entity('folder-7');
		$this->settings->method('getRetentionSettingsOnly')->willReturn(['auditTrailsEnabled' => true]);
		$log = new AuditTrail();
		$this->trail->expects($this->once())->method('recordChange')->with(
			$this->callback(static fn ($c): bool => $c->action === 'delete' && $c->new === null && $c->details->marks === ['keptFolder' => 'folder-7'] && $c->details->cascadeContext === null)
		)->willReturn($log);

		$this->removal()->softDelete($this->target($entity), null);

		$this->assertSame($log->jsonSerialize(), $entity->getLastLog());
	}//end testAnAuditedDeleteRecordsTheFolderAndTheLastLog()

	/**
	 * A cascade names its own action and passes its context to the audit entry.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/referential-integrity/spec.md#scenario-audit-cascade-action
	 */
	public function testACascadeDeleteIsAuditedWithItsActionAndContext(): void {
		$this->settings->method('getRetentionSettingsOnly')->willReturn([]);
		$context = ['action_type' => 'referential_integrity.cascade_delete', 'parent' => 'p-1'];
		$this->trail->expects($this->once())->method('recordChange')->with(
			$this->callback(static fn ($c): bool => $c->action === 'referential_integrity.cascade_delete' && $c->details->cascadeContext === $context && $c->details->marks === [])
		)->willReturn(new AuditTrail());

		$this->removal()->softDelete($this->target($this->entity()), $context);
	}//end testACascadeDeleteIsAuditedWithItsActionAndContext()

	/**
	 * Audit trails switched off means no entry is written.
	 *
	 * @return void
	 */
	public function testNoAuditEntryWhenAuditTrailsAreOff(): void {
		$this->settings->method('getRetentionSettingsOnly')->willReturn(['auditTrailsEnabled' => false]);
		$this->trail->expects($this->never())->method('recordChange');

		$this->removal()->softDelete($this->target($this->entity()), null);
	}//end testNoAuditEntryWhenAuditTrailsAreOff()

	/**
	 * Unreadable settings default to auditing, with a warning.
	 *
	 * @return void
	 */
	public function testUnreadableSettingsDefaultToAuditing(): void {
		$this->settings->method('getRetentionSettingsOnly')->willThrowException(new \Exception('no settings'));
		$this->logger->expects($this->atLeastOnce())->method('warning');
		$this->trail->expects($this->once())->method('recordChange')->willReturn(new AuditTrail());

		$this->removal()->softDelete($this->target($this->entity()), null);
	}//end testUnreadableSettingsDefaultToAuditing()

	/**
	 * Without a dispatcher no event is announced and the delete still persists.
	 *
	 * @return void
	 */
	public function testNoDispatcherMeansNoEventButTheDeletePersists(): void {
		$this->settings->method('getRetentionSettingsOnly')->willReturn(['auditTrailsEnabled' => false]);
		$this->mapper->expects($this->once())->method('update');
		$this->events->expects($this->never())->method('dispatchTyped');

		$this->removal(false)->softDelete($this->target($this->entity()), null);
	}//end testNoDispatcherMeansNoEventButTheDeletePersists()

	/**
	 * Cache invalidation runs once per soft-deleted object and a failure for one does not stop the others.
	 *
	 * @return void
	 */
	public function testInvalidateCachesForDeletedGoesThroughEveryObject(): void {
		$calls = 0;
		$this->cache->method('invalidateForObjectChange')->willReturnCallback(function () use (&$calls): void {
			$calls++;
			if ($calls === 1) {
				throw new \Exception('first fails');
			}
		});
		$this->logger->expects($this->once())->method('warning');

		$this->removal()->invalidateCachesForDeleted([$this->entity(), $this->entity()]);

		$this->assertSame(2, $calls);
	}//end testInvalidateCachesForDeletedGoesThroughEveryObject()
}//end class
