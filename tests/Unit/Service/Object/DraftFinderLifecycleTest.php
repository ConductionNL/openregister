<?php

/**
 * DraftFinder's lifecycle half: draft versions, the one-shot promotion and the left-draft events.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-a-drafts-owner-must-be-able-to-make-it-definitive-through-the-object-api
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use DateTimeImmutable;
use LogicException;
use OCA\OpenRegister\Db\DraftVersion;
use OCA\OpenRegister\Db\DraftVersionMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectActivatedEvent;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Object\DraftFinder;
use OCA\OpenRegister\Service\Object\DraftService;
use OCA\OpenRegister\Service\Object\DraftStatusPolicy;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[UsesClass(\OCA\OpenRegister\Service\Object\DraftStatusPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectEventGate::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\DraftFinder::class)]
#[CoversTrait(\OCA\OpenRegister\Service\Object\DraftFinderLifecycle::class)]
#[UsesClass(\OCA\OpenRegister\Db\DraftVersion::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
final class DraftFinderLifecycleTest extends TestCase {

	protected function tearDown(): void {
		DraftStatusPolicy::resetPromotions();
	}//end tearDown()

	private function bareFinder(): DraftFinder {
		return new DraftFinder(objects: $this->createMock(ObjectOperationsInterface::class));
	}//end bareFinder()

	private function draftEntity(string $uuid): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setStatus(ObjectEntity::STATUS_DRAFT);
		return $object;
	}//end draftEntity()

	public function testDraftVersionsAreListedAndDeletedThroughTheMapper(): void {
		$version = new DraftVersion();
		$rows = $this->createMock(DraftVersionMapper::class);
		$rows->expects($this->once())->method('findForObject')->with('object-1')->willReturn([$version]);
		$rows->expects($this->once())->method('delete')->with($version);
		$finder = new DraftFinder(objects: $this->createMock(ObjectOperationsInterface::class), versionRows: $rows);

		$this->assertSame([$version], $finder->draftVersionsOf(objectUuid: 'object-1'));
		$finder->deleteDraftVersion(draft: $version);
	}//end testDraftVersionsAreListedAndDeletedThroughTheMapper()

	public function testTheMergedDraftVersionComesFromTheDraftService(): void {
		$object = new ObjectEntity();
		$version = new DraftVersion();
		$service = $this->createMock(DraftService::class);
		$service->expects($this->once())->method('merged')->with($object, $version)->willReturn(['title' => 'merged']);
		$finder = new DraftFinder(objects: $this->createMock(ObjectOperationsInterface::class), versions: $service);

		$this->assertSame(['title' => 'merged'], $finder->mergedDraftVersion(object: $object, draft: $version));
	}//end testTheMergedDraftVersionComesFromTheDraftService()

	public function testABareFinderRefusesDraftVersionsWithoutTheMapper(): void {
		$this->expectException(LogicException::class);
		$this->expectExceptionMessage('draft-version mapper');

		$this->bareFinder()->draftVersionsOf(objectUuid: 'object-1');
	}//end testABareFinderRefusesDraftVersionsWithoutTheMapper()

	public function testABareFinderRefusesAMergeWithoutTheDraftService(): void {
		$this->expectException(LogicException::class);
		$this->expectExceptionMessage('draft service');

		$this->bareFinder()->mergedDraftVersion(object: new ObjectEntity(), draft: new DraftVersion());
	}//end testABareFinderRefusesAMergeWithoutTheDraftService()

	public function testAWriteThatUsesThePromotionReturnsWhatItWrote(): void {
		$draft = $this->draftEntity(uuid: 'uuid-1');

		$written = $this->bareFinder()->promoteOnce(
			uuid: 'uuid-1',
			write: fn (): string => (new DraftStatusPolicy())->resolveStatus(entity: $draft, selfData: ['status' => 'active'])
		);

		$this->assertSame(ObjectEntity::STATUS_ACTIVE, $written);
		$this->assertFalse(DraftStatusPolicy::consumeLeaving(uuid: 'uuid-1'), 'the allowance and the leaving mark are reset afterwards');
	}//end testAWriteThatUsesThePromotionReturnsWhatItWrote()

	public function testAWriteThatDoesNotUseThePromotionAnswersNullAndLeavesNoAllowance(): void {
		$finder = $this->bareFinder();

		$this->assertNull($finder->promoteOnce(uuid: 'uuid-2', write: fn (): string => 'saved without promoting'));
		$this->assertTrue(DraftStatusPolicy::promotionWasUsed(uuid: 'uuid-2'), 'no allowance is left behind');
	}//end testAWriteThatDoesNotUseThePromotionAnswersNullAndLeavesNoAllowance()

	public function testAFailingWriteStillResetsTheAllowance(): void {
		try {
			$this->bareFinder()->promoteOnce(
				uuid: 'uuid-3',
				write: function (): never {
					throw new RuntimeException('save failed');
				}
			);
			$this->fail('the write\'s exception is rethrown');
		} catch (RuntimeException $e) {
			$this->assertSame('save failed', $e->getMessage());
		}

		$this->assertTrue(DraftStatusPolicy::promotionWasUsed(uuid: 'uuid-3'), 'the allowance is gone after a failed write');
	}//end testAFailingWriteStillResetsTheAllowance()

	public function testLeavingDraftAnnouncesTheCreationThenTheActivation(): void {
		$object = $this->draftEntity(uuid: 'uuid-4');
		$receivedAt = new DateTimeImmutable('2026-12-28 10:00:00');
		$events = [];
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			function (Event $event) use (&$events): void {
				$events[] = $event;
			}
		);
		$finder = new DraftFinder(objects: $this->createMock(ObjectOperationsInterface::class), events: $dispatcher);

		$finder->leftDraft(object: $object, receivedAt: $receivedAt);

		$this->assertCount(2, $events);
		$this->assertInstanceOf(ObjectCreatedEvent::class, $events[0]);
		$this->assertSame($object, $events[0]->getObject());
		$this->assertInstanceOf(ObjectActivatedEvent::class, $events[1]);
		$this->assertSame($object, $events[1]->getObject());
		$this->assertSame($receivedAt, $events[1]->getReceivedAt());
	}//end testLeavingDraftAnnouncesTheCreationThenTheActivation()

	public function testABareFinderRefusesToAnnounceWithoutADispatcher(): void {
		$this->expectException(LogicException::class);
		$this->expectExceptionMessage('event dispatcher');

		$this->bareFinder()->leftDraft(object: new ObjectEntity(), receivedAt: new DateTimeImmutable());
	}//end testABareFinderRefusesToAnnounceWithoutADispatcher()
}//end class
