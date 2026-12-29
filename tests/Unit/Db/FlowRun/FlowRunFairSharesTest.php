<?php

/**
 * The work queue's sharing rule: equal shares per waiting flow, longest-waiting first, never past the limit.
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
use OCA\OpenRegister\Db\FlowRun\FlowRunFairShares;
use PHPUnit\Framework\TestCase;

final class FlowRunFairSharesTest extends TestCase {

	/**
	 * The reads asked of the queue, in order.
	 *
	 * @var list<array<int, mixed>>
	 */
	private array $asked = [];

	/**
	 * A sharing rule over a queue of this many runs per flow, flows in this order.
	 *
	 * @param array<string, int> $depths Queued runs per flow, longest-waiting flow first.
	 *
	 * @return FlowRunFairShares The rule.
	 */
	private function shares(array $depths): FlowRunFairShares {
		return new FlowRunFairShares(
			waitingFlows: function (int $limit) use ($depths): array {
				$this->asked[] = ['flows', $limit];
				return array_slice(array_keys($depths), 0, $limit);
			},
			queuedRuns: function (string $flowId, int $limit) use ($depths): array {
				$this->asked[] = ['runs', $flowId, $limit];
				$runs = [];
				for ($i = 0; $i < min($limit, $depths[$flowId]); $i++) {
					$run = new FlowRun();
					$run->setFlowId($flowId);
					$runs[] = $run;
				}

				return $runs;
			}
		);
	}//end shares()

	/**
	 * Flow ids of the runs, counted.
	 *
	 * @param array<int, FlowRun> $runs The runs.
	 *
	 * @return array<string, int>
	 */
	private static function perFlow(array $runs): array {
		$counts = [];
		foreach ($runs as $run) {
			$counts[$run->getFlowId()] = (($counts[$run->getFlowId()] ?? 0) + 1);
		}

		return $counts;
	}//end perFlow()

	public function testEachWaitingFlowGetsAnEqualShare(): void {
		$runs = $this->shares(['a' => 100, 'b' => 100, 'c' => 100])->take(limit: 9);

		$this->assertSame(['a' => 3, 'b' => 3, 'c' => 3], self::perFlow($runs));
		$this->assertSame([['flows', 9], ['runs', 'a', 3], ['runs', 'b', 3], ['runs', 'c', 3]], $this->asked);
	}

	public function testTheShareRoundsUpSoManyFlowsStillGetWork(): void {
		$runs = $this->shares(['a' => 5, 'b' => 5, 'c' => 5])->take(limit: 2);

		// ceil(2 / 2 flows) = 1 each; the waiting-flow read is capped at the limit.
		$this->assertSame(['a' => 1, 'b' => 1], self::perFlow($runs));
	}

	public function testTheLastFlowGetsOnlyWhatIsLeftAndNeverPastTheLimit(): void {
		$runs = $this->shares(['a' => 10, 'b' => 10, 'c' => 10])->take(limit: 7);

		$this->assertCount(7, $runs);
		$this->assertSame(['a' => 3, 'b' => 3, 'c' => 1], self::perFlow($runs));
		$this->assertSame(['runs', 'c', 1], $this->asked[3]);
	}

	public function testAShallowFlowLeavesItsShareUnusedRatherThanStarvingLaterFlows(): void {
		$runs = $this->shares(['a' => 1, 'b' => 10])->take(limit: 10);

		$this->assertSame(['a' => 1, 'b' => 5], self::perFlow($runs));
	}

	public function testNoWaitingFlowTakesNothing(): void {
		$this->assertSame([], $this->shares([])->take(limit: 25));
		$this->assertSame([['flows', 25]], $this->asked);
	}

	public function testALimitBelowOneAsksNothing(): void {
		$this->assertSame([], $this->shares(['a' => 3])->take(limit: 0));
		$this->assertSame([], $this->asked);
	}
}//end class
