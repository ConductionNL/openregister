<?php

/**
 * A finished run keeps a bounded sample of its place items.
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
use OCA\OpenRegister\Db\FlowRun\FlowRunTerminalPlaceItems;
use PHPUnit\Framework\TestCase;

/**
 * Tests for FlowRunTerminalPlaceItems.
 */
class FlowRunTerminalPlaceItemsTest extends TestCase {
	/**
	 * A run in a status, with place items, and its change tracking reset.
	 *
	 * @param string               $status     The status.
	 * @param array<string, mixed> $placeItems The items by place.
	 *
	 * @return FlowRun
	 */
	private function runWith(string $status, array $placeItems): FlowRun {
		$run = new FlowRun();
		$run->setStatus($status);
		$run->setPlaceItems($placeItems);
		$run->resetUpdatedFields();

		return $run;
	}

	/**
	 * Synthetic items.
	 *
	 * @param integer $count How many.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function items(int $count): array {
		return array_map(static fn (int $i): array => ['json' => ['n' => $i, 'pad' => str_repeat('x', 100)]], range(1, $count));
	}

	public function testATerminalRunWithTenThousandItemsPerPlaceKeepsTheFirstSample(): void {
		$run = $this->runWith(FlowRun::STATUS_COMPLETED, ['fetch' => $this->items(10000), 'write' => $this->items(10000)]);

		(new FlowRunTerminalPlaceItems())->compact($run);

		$stored = $run->getPlaceItems();
		self::assertSame(['fetch', 'write'], array_keys($stored));
		self::assertSame($this->items(FlowRunTerminalPlaceItems::SAMPLE), $stored['fetch']);
		self::assertLessThan(10000, strlen((string)json_encode($stored)));
		self::assertArrayHasKey('placeItems', $run->getUpdatedFields());
	}

	public function testEveryTerminalStatusIsSampled(): void {
		foreach (FlowRun::TERMINAL as $status) {
			$run = $this->runWith($status, ['p' => $this->items(20)]);
			(new FlowRunTerminalPlaceItems())->compact($run);
			self::assertCount(FlowRunTerminalPlaceItems::SAMPLE, $run->getPlaceItems()['p'], $status);
		}
	}

	public function testALiveRunKeepsEveryItemBecauseItMustResume(): void {
		foreach ([FlowRun::STATUS_RUNNING, FlowRun::STATUS_SUSPENDED, FlowRun::STATUS_QUEUED] as $status) {
			$run = $this->runWith($status, ['p' => $this->items(20)]);
			(new FlowRunTerminalPlaceItems())->compact($run);
			self::assertCount(20, $run->getPlaceItems()['p'], $status);
			self::assertArrayNotHasKey('placeItems', $run->getUpdatedFields());
		}
	}

	public function testAnAlreadyBoundedRunIsNotRewritten(): void {
		$run = $this->runWith(FlowRun::STATUS_FAILED, ['p' => $this->items(3), 'q' => []]);

		(new FlowRunTerminalPlaceItems())->compact($run);

		self::assertSame(['p' => $this->items(3), 'q' => []], $run->getPlaceItems());
		self::assertArrayNotHasKey('placeItems', $run->getUpdatedFields());
	}

	public function testARunWithoutPlaceItemsStaysWithout(): void {
		$run = new FlowRun();
		$run->setStatus(FlowRun::STATUS_COMPLETED);

		(new FlowRunTerminalPlaceItems())->compact($run);

		self::assertNull($run->getPlaceItems());
	}

	public function testAnOldRowWithKeyedOrScalarBucketsStillCompacts(): void {
		$run = $this->runWith(FlowRun::STATUS_COMPLETED, ['p' => array_combine(range(10, 19), $this->items(10)), 'odd' => 'scalar']);

		(new FlowRunTerminalPlaceItems())->compact($run);

		self::assertSame($this->items(FlowRunTerminalPlaceItems::SAMPLE), $run->getPlaceItems()['p']);
		self::assertSame(['scalar'], $run->getPlaceItems()['odd']);
	}

	/**
	 * A finished run whose context asks for debug items.
	 *
	 * @param mixed   $asked The `debugItems` value.
	 * @param integer $count Items on the place.
	 *
	 * @return FlowRun
	 */
	private function debugRun(mixed $asked, int $count): FlowRun {
		$run = $this->runWith(FlowRun::STATUS_COMPLETED, ['p' => $this->items($count)]);
		$run->setContext([FlowRunTerminalPlaceItems::DEBUG_KEY => $asked]);

		return $run;
	}

	public function testADebugRunKeepsWhatItAskedFor(): void {
		$run = $this->debugRun(50, 10000);

		(new FlowRunTerminalPlaceItems())->compact($run);

		self::assertSame($this->items(50), $run->getPlaceItems()['p']);
	}

	public function testADebugRequestIsCapped(): void {
		$run = $this->debugRun(100000, 2000);

		(new FlowRunTerminalPlaceItems())->compact($run);

		self::assertCount(FlowRunTerminalPlaceItems::DEBUG_MAX, $run->getPlaceItems()['p']);
	}

	public function testAMalformedDebugRequestFallsBackToTheSample(): void {
		foreach (['all', true, -3, 2, null] as $asked) {
			$run = $this->debugRun($asked, 20);

			(new FlowRunTerminalPlaceItems())->compact($run);

			self::assertSame($this->items(FlowRunTerminalPlaceItems::SAMPLE), $run->getPlaceItems()['p']);
		}
	}

	public function testADebugRunWithinItsCapIsNotRewritten(): void {
		$run = $this->debugRun(50, 30);

		(new FlowRunTerminalPlaceItems())->compact($run);

		self::assertArrayNotHasKey('placeItems', $run->getUpdatedFields());
	}
}
