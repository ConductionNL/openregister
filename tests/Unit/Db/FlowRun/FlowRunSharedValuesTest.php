<?php

/**
 * A run's place items keep a record its exploded items share once, after a read from JSON.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\FlowRun
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-explode-shared-record/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\FlowRun;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRun\FlowRunMapperSupport;
use OCA\OpenRegister\Db\FlowRun\FlowRunSharedValues;
use OCA\OpenRegister\Db\FlowRunStep;
use OCA\OpenRegister\Service\Flow\FlowStepOutcome;
use PHPUnit\Framework\TestCase;

/**
 * Tests for FlowRunSharedValues and its use when a run's place items are set.
 */
class FlowRunSharedValuesTest extends TestCase {
	/**
	 * A record of about 700 KB: a long description and 25 comments.
	 *
	 * @return array<string, mixed>
	 */
	private function record(): array {
		$comments = array_map(static fn (int $i): array => ['id' => $i, 'body' => str_repeat('comment '.$i.' ', 1800)], range(1, 25));

		return ['key' => 'ISSUE-1', 'description' => str_repeat('description ', 20000), 'comments' => $comments];
	}

	/**
	 * The run's place items as an explode step with the default keepRecord leaves them: 57 notes, each with the record.
	 *
	 * @return array<string, mixed>
	 */
	private function exploded(): array {
		$record = $this->record();
		$items = array_map(static fn (int $i): array => ['json' => $record + ['note' => 'part '.$i]], range(1, 57));

		return ['notes' => $items];
	}

	public function testTheColumnStoresTheSharedRecordOnceAndReadsBackTheSameItems(): void {
		$placeItems = $this->exploded();
		$packed = (new FlowRunSharedValues())->packed($placeItems);
		$stored = json_encode($packed, JSON_THROW_ON_ERROR);

		self::assertLessThan(2 * 700000, strlen($stored), 'the record is stored once, not 57 times');

		$before = memory_get_usage();
		$run = FlowRun::fromRow(['place_items' => $stored]);
		self::assertLessThan(3 * 700000, (memory_get_usage() - $before));
		self::assertSame($placeItems, $run->getPlaceItems());
	}

	public function testTheMapperWritesAPackedCopyAndLeavesTheCallersRunAlone(): void {
		$run = new FlowRun();
		$run->setStatus(FlowRun::STATUS_RUNNING);
		$run->setPlaceItems($this->exploded());

		$written = (new FlowRunMapperSupport())->persistable($run);

		self::assertNotSame($run, $written);
		self::assertArrayHasKey(FlowRunSharedValues::STORE_KEY, $written->getPlaceItems());
		self::assertSame($this->exploded(), $run->getPlaceItems());
	}

	public function testNothingSharedIsStoredAsItWas(): void {
		$run = new FlowRun();
		$run->setStatus(FlowRun::STATUS_RUNNING);
		$run->setPlaceItems(['p' => [['json' => ['n' => 1]], ['json' => ['n' => 2]]]]);

		self::assertSame($run, (new FlowRunMapperSupport())->persistable($run));
	}

	public function testARunReadFromJsonHoldsTheSharedRecordOnce(): void {
		$stored = json_encode($this->exploded(), JSON_THROW_ON_ERROR);
		self::assertGreaterThan(57 * 600000, strlen($stored), 'the fixture is the 57-part case');

		$before = memory_get_usage();
		$decoded = json_decode($stored, true);
		$plain = (memory_get_usage() - $before);
		unset($decoded);

		$before = memory_get_usage();
		$run = FlowRun::fromRow(['place_items' => $stored]);
		$shared = (memory_get_usage() - $before);

		self::assertGreaterThan(57 * 500000, $plain, 'a plain decode holds one copy per item');
		self::assertLessThan(3 * 700000, $shared, 'the run holds the record about once, not 57 times');
		self::assertCount(57, $run->getPlaceItems()['notes']);
	}

	public function testEveryItemReadsTheSameValuesAsBefore(): void {
		$stored = json_encode($this->exploded(), JSON_THROW_ON_ERROR);

		$run = FlowRun::fromRow(['place_items' => $stored]);

		self::assertSame(json_decode($stored, true), $run->getPlaceItems());
		self::assertSame([], $run->getUpdatedFields(), 'a read leaves nothing to write back');
	}

	public function testAWriteToOneItemLeavesTheOthersAlone(): void {
		$run = new FlowRun();
		$run->setPlaceItems($this->exploded());
		$items = $run->getPlaceItems()['notes'];

		$items[0]['json']['comments'][0]['body'] = 'changed';

		self::assertSame('changed', $items[0]['json']['comments'][0]['body']);
		self::assertNotSame('changed', $items[1]['json']['comments'][0]['body']);
	}

	public function testDifferentValuesAndSmallFieldsStayAsTheyAre(): void {
		$long = str_repeat('x', FlowRunSharedValues::MIN_STRING_BYTES);
		$placeItems = [
			'a'    => [['json' => ['text' => $long, 'list' => [1, 2], 'n' => 1]], ['json' => ['text' => $long.'y', 'list' => [1, 3], 'n' => 1]]],
			'b'    => 'not a list',
			'c'    => [['nojson' => true], ['json' => 'scalar']],
		];

		self::assertSame($placeItems, (new FlowRunSharedValues())->shared($placeItems));
	}

	/**
	 * A repeated array whose JSON is below the floor stays in every item, so packing never enlarges the column.
	 *
	 * @return void
	 */
	public function testASmallRepeatedArrayIsNotPacked(): void {
		$items = array_map(static fn (int $i): array => ['json' => ['status' => ['state' => 'open'], 'n' => $i]], range(1, 57));
		$placeItems = ['notes' => $items];

		self::assertSame($placeItems, (new FlowRunSharedValues())->packed($placeItems));
		self::assertLessThan(FlowRunSharedValues::MIN_STRING_BYTES, strlen(json_encode(['state' => 'open'], JSON_THROW_ON_ERROR)));
	}

	/**
	 * A repeated array at the floor is packed, and reads back the same.
	 *
	 * @return void
	 */
	public function testARepeatedArrayAtTheFloorIsPacked(): void {
		$value = ['text' => str_repeat('x', FlowRunSharedValues::MIN_STRING_BYTES)];
		$placeItems = ['notes' => [['json' => ['rec' => $value]], ['json' => ['rec' => $value]]]];

		$packed = (new FlowRunSharedValues())->packed($placeItems);

		self::assertArrayHasKey(FlowRunSharedValues::STORE_KEY, $packed);
		self::assertSame($placeItems, (new FlowRunSharedValues())->unpacked($packed));
	}

	/**
	 * The step row of a firing keeps counts and key names, never the items, so it has nothing to pack.
	 *
	 * @return void
	 */
	public function testTheStepRowOfAFiringCarriesNoItems(): void {
		$record = $this->exploded()['notes'][0]['json'];
		$step = new FlowRunStep();

		FlowStepOutcome::stamp(step: $step, entry: ['itemsIn' => 1, 'itemsOut' => 57, 'items' => [['json' => $record]], 'produced' => [$record]]);

		self::assertLessThan(1024, strlen(json_encode($step->getOutput(), JSON_THROW_ON_ERROR)));
		self::assertSame(['itemsIn' => 1, 'itemsOut' => 57, 'produced' => [array_keys($record)]], $step->getOutput());
	}
}//end class
