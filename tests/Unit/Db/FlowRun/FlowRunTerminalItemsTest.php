<?php

/**
 * A finished top-level run stores a bounded sample of its final items.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\FlowRun;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRun\FlowRunSampledJson;
use OCA\OpenRegister\Db\FlowRun\FlowRunTerminalItems;
use PHPUnit\Framework\TestCase;

/**
 * Tests for FlowRunTerminalItems.
 */
class FlowRunTerminalItemsTest extends TestCase {
	/**
	 * Synthetic items.
	 *
	 * @param integer $count How many.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function items(int $count): array {
		return array_map(static fn (int $i): array => ['json' => ['n' => $i]], range(1, $count));
	}

	/**
	 * A run with synthetic items.
	 *
	 * @param string  $status The run status.
	 * @param integer $count  How many items.
	 *
	 * @return FlowRun
	 */
	private function aRun(string $status, int $count): FlowRun {
		$run = new FlowRun();
		$run->setUuid('run-1');
		$run->setStatus($status);
		$run->setTrigger('manual');
		$run->setItems($this->items($count));
		$run->setContext(['payload' => ['a' => 1]]);

		return $run;
	}

	public function testAFinishedTopLevelRunStoresTheFirstFiveAndTheExactCount(): void {
		$run = $this->aRun(FlowRun::STATUS_COMPLETED, 10000);

		$stored = (new FlowRunTerminalItems())->persistable($run);

		self::assertNotSame($run, $stored);
		self::assertSame($this->items(5), $stored->getItems());
		self::assertSame(10000, (new FlowRunTerminalItems())->countOf($stored));
		self::assertSame(['a' => 1], $stored->getContext()['payload'], 'the rest of the context is kept');
		self::assertArrayHasKey('items', $stored->getUpdatedFields());
		self::assertCount(10000, $run->getItems(), 'the caller keeps every item');
		self::assertNull((new FlowRunTerminalItems())->countOf($run));
	}

	public function testEveryTerminalStatusIsCut(): void {
		foreach ([FlowRun::STATUS_FAILED, FlowRun::STATUS_STOPPED, FlowRun::STATUS_DEAD_LETTER] as $status) {
			$stored = (new FlowRunTerminalItems())->persistable($this->aRun($status, 20));
			self::assertCount(5, $stored->getItems(), $status);
		}
	}

	public function testARunThatIsNotCutIsWrittenAsItIs(): void {
		$live = $this->aRun(FlowRun::STATUS_RUNNING, 20);
		$small = $this->aRun(FlowRun::STATUS_COMPLETED, 5);
		$child = $this->aRun(FlowRun::STATUS_COMPLETED, 20);
		$child->setParentRunUuid('parent-1');
		$webhook = $this->aRun(FlowRun::STATUS_COMPLETED, 20);
		$webhook->setTrigger('webhook');

		foreach ([$live, $small, $child, $webhook] as $run) {
			self::assertSame($run, (new FlowRunTerminalItems())->persistable($run));
		}
		self::assertCount(20, $child->getItems(), 'a parent can read a child back whole');
	}

	/**
	 * Scenario "A child run is stored whole": a finished run with a parent run is written with all 20 items.
	 *
	 * @spec openspec/specs/flow-runs/spec.md#scenario-a-child-run-is-stored-whole
	 *
	 * @return void
	 */
	public function testAFinishedChildRunStoresAllItsItems(): void {
		$child = $this->aRun(status: FlowRun::STATUS_COMPLETED, count: 20);
		$child->setParentRunUuid('parent-1');

		$stored = (new FlowRunTerminalItems())->persistable(run: $child);

		self::assertCount(expectedCount: 20, haystack: $stored->getItems());
		self::assertSame(expected: $this->items(count: 20), actual: $stored->getItems());
		self::assertNull(actual: (new FlowRunTerminalItems())->countOf(run: $stored));
	}//end testAFinishedChildRunStoresAllItsItems()

	public function testADebugRunKeepsItsOwnCap(): void {
		$run = $this->aRun(FlowRun::STATUS_COMPLETED, 2000);
		$run->setContext(['debugItems' => 50]);

		$stored = (new FlowRunTerminalItems())->persistable($run);

		self::assertCount(50, $stored->getItems());
		self::assertSame(2000, (new FlowRunTerminalItems())->countOf($stored));
	}

	public function testARetryDoesNotInheritTheCountOfTheRunItCopied(): void {
		$stored = (new FlowRunTerminalItems())->persistable($this->aRun(FlowRun::STATUS_COMPLETED, 10000));
		$retry = new FlowRun();
		$retry->setUuid('run-2');
		$retry->setStatus(FlowRun::STATUS_COMPLETED);
		$retry->setItems($this->items(3));
		$retry->setContext($stored->getContext());

		self::assertNull((new FlowRunTerminalItems())->countOf($retry));
		self::assertSame(3, (new FlowRunSampledJson())->serialise($retry)['itemCount']);
	}

	public function testTheCallerGetsItsOwnRunBackClean(): void {
		$run = $this->aRun(FlowRun::STATUS_COMPLETED, 20);
		$stored = (new FlowRunTerminalItems())->persistable($run);

		$returned = (new FlowRunTerminalItems())->returned($run, $stored);

		self::assertSame($run, $returned);
		self::assertSame([], $run->getUpdatedFields());
		self::assertCount(20, $returned->getItems());
	}

	public function testACutRunIsReadAsItsExactCountAndItsSample(): void {
		$stored = (new FlowRunTerminalItems())->persistable($this->aRun(FlowRun::STATUS_COMPLETED, 10000));

		$json = (new FlowRunSampledJson())->serialise($stored);

		self::assertSame(10000, $json['itemCount']);
		self::assertTrue($json['itemsTruncated']);
		self::assertSame($this->items(5), $json['items']);
	}
}
