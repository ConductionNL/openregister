<?php

/**
 * DraftFinder answers the drafts port by the classes that do the draft work.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Event\ObjectActivatedEvent;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectDraftsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Object\DraftFinder;
use OCA\OpenRegister\Service\Object\DraftStatusPolicy;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Each method of the drafts port delegates without changing order or outcome.
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-be-able-to-be-owned-by-a-scope-value
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\DraftFinder::class)]
#[CoversTrait(\OCA\OpenRegister\Service\Object\DraftFinderLifecycle::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftStatusPolicy::class)]
class DraftFinderPortTest extends TestCase {

	protected function tearDown(): void {
		DraftStatusPolicy::resetPromotions();
		DraftStatusPolicy::consumeLeaving(uuid: 'u-1');
	}

	private function drafts(?IEventDispatcher $events = null): DraftFinder {
		return new DraftFinder(objects: $this->createMock(ObjectOperationsInterface::class), events: ($events ?? $this->createMock(IEventDispatcher::class)));
	}

	private static function draft(): ObjectEntity {
		$draft = new ObjectEntity();
		$draft->setId(1);
		$draft->setUuid('u-1');
		$draft->setStatus(ObjectEntity::STATUS_DRAFT);
		$draft->setObject(['id' => 'u-1', '@self' => ['status' => 'draft'], 'name' => 'Ann', 'age' => 3]);

		return $draft;
	}

	public function testItIsThePort(): void {
		$this->assertInstanceOf(ObjectDraftsInterface::class, $this->drafts());
	}

	public function testTheAnswerAndTheDataAreTheFindersOwn(): void {
		$draft = self::draft();

		$this->assertSame(DraftFinder::answer(draft: $draft), $this->drafts()->draftAnswer(draft: $draft));
		$this->assertSame(['name' => 'Ann', 'age' => 3], $this->drafts()->draftData(draft: $draft));
	}

	public function testAPromotionTheWriteUsedReturnsWhatItWroteAndResetsTheAllowance(): void {
		$draft = self::draft();

		$written = $this->drafts()->promoteOnce(
			uuid: 'u-1',
			write: static function () use ($draft): array {
				(new DraftStatusPolicy())->resolveStatus(entity: $draft, selfData: ['status' => ObjectEntity::STATUS_ACTIVE]);
				return ['written'];
			}
		);

		$this->assertSame(['written'], $written);
		$this->assertTrue(DraftStatusPolicy::promotionWasUsed(uuid: 'u-1'));
	}

	public function testAPromotionTheWriteDidNotUseAnswersNullAndResetsTheAllowance(): void {
		$this->assertNull($this->drafts()->promoteOnce(uuid: 'u-1', write: static fn (): array => ['written']));
		$this->assertTrue(DraftStatusPolicy::promotionWasUsed(uuid: 'u-1'));
	}

	public function testAWriteThatThrowsStillResetsTheAllowance(): void {
		try {
			$this->drafts()->promoteOnce(uuid: 'u-1', write: static fn (): array => throw new RuntimeException('refused'));
			$this->fail('The write\'s refusal must reach the caller.');
		} catch (RuntimeException $e) {
			$this->assertSame('refused', $e->getMessage());
		}

		$this->assertTrue(DraftStatusPolicy::promotionWasUsed(uuid: 'u-1'));
	}

	public function testTheExcusalsAreThePolicysOwnInItsOrder(): void {
		$schema = new Schema();
		$schema->setRequired(['name']);
		$schema->setProperties(['name' => ['type' => 'string'], 'number' => ['type' => 'string']]);
		$policy = new DraftStatusPolicy();
		$object = ['name' => null];

		$this->assertSame($policy->serverFilledExcusals(schema: $schema, object: $object), $this->drafts()->excusals(schema: $schema, object: $object, draft: false));
		$this->assertSame(
			array_merge($policy->requiredExcusals(schema: $schema), $policy->serverFilledExcusals(schema: $schema, object: $object)),
			$this->drafts()->excusals(schema: $schema, object: $object, draft: true)
		);
	}

	public function testAFinderBuiltBareRefusesToAnnounce(): void {
		$this->expectException(\LogicException::class);
		(new DraftFinder(objects: $this->createMock(ObjectOperationsInterface::class)))->leftDraft(object: self::draft(), receivedAt: new DateTimeImmutable());
	}

	public function testLeavingDraftAnnouncesTheCreationThenTheActivation(): void {
		$object     = self::draft();
		$receivedAt = new DateTimeImmutable('2026-12-10T10:00:00+00:00');
		$events     = $this->createMock(IEventDispatcher::class);
		$seen       = [];
		$events->expects($this->exactly(2))->method('dispatchTyped')->willReturnCallback(
			static function (object $event) use (&$seen): void {
				$seen[] = $event;
			}
		);

		$this->drafts(events: $events)->leftDraft(object: $object, receivedAt: $receivedAt);

		$this->assertInstanceOf(ObjectCreatedEvent::class, $seen[0]);
		$this->assertInstanceOf(ObjectActivatedEvent::class, $seen[1]);
		$this->assertSame($object, $seen[0]->getObject());
	}
}
