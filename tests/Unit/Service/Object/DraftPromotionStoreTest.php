<?php

/**
 * DraftPromotionStore unit tests: the transaction, the save target and the base-version read.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-must-be-promotable-to-published-version
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Contract\ObjectFindTarget;
use OCA\OpenRegister\Contract\ObjectSaveOptions;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\AuditTrail\RevertOptions;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\DraftVersion;
use OCA\OpenRegister\Db\DraftVersionMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Object\DraftAccess;
use OCA\OpenRegister\Service\Object\DraftPromoter;
use OCA\OpenRegister\Service\Object\DraftPromotionStore;
use OCA\OpenRegister\Service\Object\DraftPromotionWrites;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(DraftPromotionStore::class)]
#[UsesClass(DraftPromotionWrites::class)]
#[UsesClass(DraftAccess::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(DraftVersion::class)]
#[UsesClass(Schema::class)]
#[UsesClass(ObjectAuditEvent::class)]
#[UsesClass(RevertOptions::class)]
#[UsesClass(HookStoppedException::class)]
#[UsesClass(ObjectSaveOptions::class)]
#[UsesClass(ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class DraftPromotionStoreTest extends TestCase {

	private AuditTrailMapperInterface&MockObject $auditTrails;

	private ObjectOperationsInterface&MockObject $objects;

	private DraftVersionMapper&MockObject $draftVersions;

	private DraftPromotionStore $store;

	/** @var array<int, string> */
	private array $steps = [];

	protected function setUp(): void {
		$this->auditTrails   = $this->createMock(AuditTrailMapperInterface::class);
		$this->objects       = $this->createMock(ObjectOperationsInterface::class);
		$this->draftVersions = $this->createMock(DraftVersionMapper::class);
		$db = $this->createMock(IDBConnection::class);
		foreach (['beginTransaction', 'commit', 'rollBack'] as $step) {
			$db->method($step)->willReturnCallback(function () use ($step): void {
				$this->steps[] = $step;
			});
		}

		$this->store = new DraftPromotionStore(
			writes: new DraftPromotionWrites(draftVersions: $this->draftVersions, auditTrails: $this->auditTrails, objects: $this->objects, db: $db)
		);
	}

	private static function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('vergunning-1');
		$object->setRegister('3');
		$object->setObject(['titel' => 'Dakkapel']);
		return $object;
	}

	public function testAHookRefusalCommitsWhatTheHookStoredAndIsRethrown(): void {
		$refusal = new HookStoppedException(message: 'held');
		try {
			$this->store->inTransaction(work: static function () use ($refusal): ObjectEntity {
				throw $refusal;
			});
			self::fail('The refusal must be rethrown.');
		} catch (HookStoppedException $caught) {
			self::assertSame($refusal, $caught);
		}

		self::assertSame(['beginTransaction', 'commit'], $this->steps);
	}

	public function testAnyOtherFailureRollsBack(): void {
		$this->expectException(RuntimeException::class);
		try {
			$this->store->inTransaction(work: static function (): ObjectEntity {
				throw new RuntimeException('invalid');
			});
		} finally {
			self::assertSame(['beginTransaction', 'rollBack'], $this->steps);
		}
	}

	public function testSuccessfulWorkCommitsAndReturnsItsObject(): void {
		$saved = self::object();
		self::assertSame($saved, $this->store->inTransaction(work: static fn (): ObjectEntity => $saved));
		self::assertSame(['beginTransaction', 'commit'], $this->steps);
	}

	public function testTheMergedDataIsSavedOnThePublishedObjectsRegisterSchemaAndUuid(): void {
		$object = self::object();
		$schema = new Schema();
		$saved  = self::object();
		$this->objects->expects(self::once())->method('saveObject')->with(
			['titel' => 'Dakkapel groot'],
			self::callback(static fn (ObjectSaveOptions $options): bool => $options->uuid === 'vergunning-1'
				&& $options->target->register === '3' && $options->target->schema === $schema)
		)->willReturn($saved);

		self::assertSame($saved, $this->store->save(access: new DraftAccess(object: $object, schema: $schema, caller: 'wendy'), merged: ['titel' => 'Dakkapel groot']));
	}

	public function testThePromotionIsRecordedUnderItsAuditAction(): void {
		$saved = self::object();
		$this->auditTrails->expects(self::once())->method('recordObjectEvent')->with(
			self::callback(static fn (ObjectAuditEvent $event): bool => $event->object === $saved
				&& $event->action === DraftPromoter::AUDIT_ACTION && $event->context === ['draft' => 'status-update'])
		);

		$this->store->recordPromotion(saved: $saved, context: ['draft' => 'status-update']);
	}

	public function testTheDraftIsDeleted(): void {
		$draft = new DraftVersion();
		$this->draftVersions->expects(self::once())->method('delete')->with($draft);
		$this->store->deleteDraft(draft: $draft);
	}

	public function testTheObjectAtABaseVersionIsRebuiltOnACopy(): void {
		$object = self::object();
		$atBase = self::object();
		$this->auditTrails->expects(self::once())->method('revertObjectWith')->with(
			self::callback(static fn (ObjectEntity $copy): bool => $copy !== $object && $copy->getUuid() === 'vergunning-1'),
			self::callback(static fn (RevertOptions $options): bool => $options->until === '1.0.1' && $options->overwriteVersion === true)
		)->willReturn($atBase);

		self::assertSame($atBase, $this->store->objectAtVersion(object: $object, version: '1.0.1'));
	}

	public function testAnUnrebuildableBaseVersionIsNull(): void {
		$this->auditTrails->method('revertObjectWith')->willThrowException(new RuntimeException('no trail'));
		self::assertNull($this->store->objectAtVersion(object: self::object(), version: '0.9'));
	}
}
