<?php

/**
 * JourneyWriteShape: which writes repeat, their names, the item fields and the submissions built from them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

use OCA\OpenRegister\Service\Form\FormSubmission;
use OCA\OpenRegister\Service\Form\FormSubmitter;
use OCA\OpenRegister\Service\Form\JourneyStepCommit;
use OCA\OpenRegister\Service\Form\JourneyStepInput;
use OCA\OpenRegister\Service\Form\JourneyWriteShape;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The shape readers a repeating journey commit relies on (REQ-FJR-009, REQ-FJR-010).
 */
#[CoversClass(\OCA\OpenRegister\Service\Form\JourneyWriteShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyStepCommit::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyStepInput::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormSubmission::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormSubmitter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyItemKey::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyRepeatItem::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyListItem::class)]
final class JourneyWriteShapeTest extends TestCase {

	private JourneyWriteShape $shape;

	protected function setUp(): void {
		$this->shape = new JourneyWriteShape();
	}//end setUp()

	public function testAWriteRepeatsOnlyWithANonEmptyForEachName(): void {
		self::assertTrue(condition: $this->shape->repeats(write: ['forEach' => 'lines']));
		self::assertFalse(condition: $this->shape->repeats(write: ['forEach' => '  ']));
		self::assertFalse(condition: $this->shape->repeats(write: ['forEach' => ['lines']]));
		self::assertFalse(condition: $this->shape->repeats(write: ['as' => 'order']));
	}//end testAWriteRepeatsOnlyWithANonEmptyForEachName()

	public function testAWriteIsNamedByItsAsElseByItsPosition(): void {
		self::assertSame(expected: 'order', actual: $this->shape->nameOf(write: ['as' => ' order '], index: 3));
		self::assertSame(expected: 'write3', actual: $this->shape->nameOf(write: ['as' => ''], index: 3));
		self::assertSame(expected: 'write0', actual: $this->shape->nameOf(write: [], index: 0));
	}//end testAWriteIsNamedByItsAsElseByItsPosition()

	public function testPartitionSplitsTheWritesByNameIntoOnceAndRepeating(): void {
		$order = ['as' => 'order'];
		$lines = ['as' => 'line', 'forEach' => 'lines'];
		$bare  = ['schema' => 'note'];
		$both  = $this->shape->partition(writes: [$order, $lines, $bare]);

		self::assertSame(expected: ['order' => $order, 'write2' => $bare], actual: $both[0]);
		self::assertSame(expected: ['line' => $lines], actual: $both[1]);
	}//end testPartitionSplitsTheWritesByNameIntoOnceAndRepeating()

	public function testIdsAreKeyedByTheWritesAs(): void {
		$ids = $this->shape->idsOf(objects: [['as' => 'order', 'id' => 'o-1'], ['as' => 'note', 'id' => 7]]);

		self::assertSame(expected: ['order' => 'o-1', 'note' => '7'], actual: $ids);
		self::assertSame(expected: [], actual: $this->shape->idsOf(objects: []));
	}//end testIdsAreKeyedByTheWritesAs()

	public function testOnlyAListOfArraysIsAListOfItems(): void {
		self::assertTrue(condition: $this->shape->isListOfItems(list: []));
		self::assertTrue(condition: $this->shape->isListOfItems(list: [['a' => 1], []]));
		self::assertFalse(condition: $this->shape->isListOfItems(list: [['a' => 1], 'x']));
		self::assertFalse(condition: $this->shape->isListOfItems(list: ['k' => ['a' => 1]]));
		self::assertFalse(condition: $this->shape->isListOfItems(list: 'lines'));
	}//end testOnlyAListOfArraysIsAListOfItems()

	public function testItemFieldsAreHiddenFromTheAnswersAndPrefixedOnTheItem(): void {
		$answers = ['title' => 'T', 'item.qty' => 2, 'item.sku' => 'x'];

		self::assertSame(expected: ['title' => 'T'], actual: $this->shape->withoutItemFields(answers: $answers));
		self::assertSame(expected: ['item.qty' => 2, 'item.sku' => 'x'], actual: $this->shape->itemFields(item: ['qty' => 2, 'sku' => 'x']));
	}//end testItemFieldsAreHiddenFromTheAnswersAndPrefixedOnTheItem()

	public function testTheOnceSubmissionCarriesTheWritesPayloadWithoutItemFieldsAndUuids(): void {
		$step   = $this->step(answers: ['title' => 'T', 'item.qty' => 2]);
		$writes = ['once' => ['order' => ['as' => 'order']], 'uuids' => ['order' => 'u-1']];

		$submission = $this->shape->onceSubmission(step: $step, writes: $writes);

		self::assertInstanceOf(expected: FormSubmission::class, actual: $submission);
		self::assertSame(expected: [['as' => 'order']], actual: $submission->writes);
		self::assertSame(expected: ['title' => 'T'], actual: $submission->payload);
		self::assertSame(expected: ['order' => 'u-1'], actual: $submission->uuids);
	}//end testTheOnceSubmissionCarriesTheWritesPayloadWithoutItemFieldsAndUuids()

	public function testTheItemSubmissionAddsTheItemsFieldsAndDropsAMissingUuid(): void {
		$step   = $this->step(answers: ['title' => 'T', 'item.old' => 'stale']);
		$repeat = $this->shape->repeatItem(name: 'line', repeat: ['write' => ['as' => 'line'], 'items' => [['qty' => 2], ['qty' => 5]]], index: 1, ids: ['order' => 'o-1']);

		$stamped   = $this->shape->itemSubmission(step: $step, item: ['repeat' => $repeat, 'write' => ['as' => 'line'], 'uuid' => 'u-9']);
		$unstamped = $this->shape->itemSubmission(step: $step, item: ['repeat' => $repeat, 'write' => ['as' => 'line'], 'uuid' => null]);

		self::assertSame(expected: ['title' => 'T', 'item.qty' => 5], actual: $stamped->payload);
		self::assertSame(expected: ['line' => 'u-9'], actual: $stamped->uuids);
		self::assertSame(expected: [], actual: $unstamped->uuids);
	}//end testTheItemSubmissionAddsTheItemsFieldsAndDropsAMissingUuid()

	public function testARepeatItemReadsItsIndexFromTheWritesList(): void {
		$repeat = $this->shape->repeatItem(name: 'line', repeat: ['write' => ['as' => 'line'], 'items' => [['qty' => 2], ['qty' => 5]]], index: 1, ids: ['order' => 'o-1']);

		self::assertSame(expected: 'line', actual: $repeat->name);
		self::assertSame(expected: 1, actual: $repeat->item->index);
		self::assertSame(expected: ['qty' => 5], actual: $repeat->item->values);
		self::assertSame(expected: ['order' => 'o-1'], actual: $repeat->ids);
	}//end testARepeatItemReadsItsIndexFromTheWritesList()

	public function testAKeyCarriesTheNameAndAnOptionalIndex(): void {
		$once = $this->shape->keyOf(name: 'order');
		$item = $this->shape->keyOf(name: 'line', index: 2);

		self::assertSame(expected: 'order', actual: $once->name);
		self::assertNull(actual: $once->index);
		self::assertSame(expected: 2, actual: $item->index);
	}//end testAKeyCarriesTheNameAndAnOptionalIndex()

	/**
	 * @param array<string, mixed> $answers The step's answers.
	 */
	private function step(array $answers): JourneyStepCommit {
		return new JourneyStepCommit(
			input: new JourneyStepInput(journeyId: 'journey-1', stepId: 'step-1', answers: $answers),
			writes: [],
			submitter: new FormSubmitter()
		);
	}//end step()
}//end class
