<?php

/**
 * Which exits a fired flow step takes: a holding condition first, then the exits its items are routed to, then the first unconditioned exit.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowExitChooser;
use OCA\OpenRegister\Service\Flow\FlowExitPlaces;
use OCA\OpenRegister\Service\Flow\FlowNodeExits;
use OCA\OpenRegister\Service\Flow\FlowStepOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowExitPlaces::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowExitChoice::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeExits::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStepOutput::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowExpression::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowExpressionDataOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowGraph::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItems::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItemShape::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowExitChooser::class)]
class FlowExitChooserTest extends TestCase {

	private const CANDIDATES = ['p-big', 'p-small', 'p-left', 'p-right'];

	private FlowExitChooser $chooser;

	/**
	 * Set up the subject over the real exit-place lookup.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->chooser = new FlowExitChooser(places: new FlowExitPlaces());
	}//end setUp()

	/**
	 * A switch `sw`: `big` when json.n > 10, `small` when json.n < 0, otherwise the unconditioned `left`, and `right`.
	 *
	 * @return array<string, mixed>
	 */
	private function switchFlow(): array {
		return [
			'nodes' => [
				[
					'id' => 'sw',
					'exits' => [
						'not-an-exit',
						['id' => 'big', 'condition' => ['>' => [['var' => 'json.n'], 10]]],
						['id' => 'small', 'condition' => ['<' => [['var' => 'json.n'], 0]]],
						['id' => 'left'],
						['id' => 'right'],
					],
				],
			],
			'edges' => [
				['from' => 'sw', 'fromExit' => 'big', 'to' => 'p-big'],
				['from' => 'sw', 'fromExit' => 'small', 'to' => 'p-small'],
				['from' => 'sw', 'fromExit' => 'left', 'to' => 'p-left'],
				['from' => 'sw', 'fromExit' => 'right', 'to' => 'p-right'],
			],
		];
	}//end switchFlow()

	/**
	 * Fire `sw` with the given items and return the places it reaches.
	 *
	 * @param array<int, mixed> $items The step's output items.
	 * @param array<string, mixed> $flow The flow; the switch flow when empty.
	 *
	 * @return array<int, string>
	 */
	private function fire(array $items, array $flow = []): array {
		$exits = new FlowNodeExits(flow: ($flow === [] ? $this->switchFlow() : $flow), nodeId: 'sw', candidates: self::CANDIDATES);

		return $this->chooser->normalExitsTaken(exits: $exits, output: new FlowStepOutput(items: $items));
	}//end fire()

	/**
	 * The first conditioned exit whose condition holds on the first item wins.
	 *
	 * @return void
	 */
	public function testHoldingConditionWins(): void {
		$this->assertSame(['p-big'], $this->fire(items: [['json' => ['n' => 42]]]));
		$this->assertSame(['p-small'], $this->fire(items: [['json' => ['n' => -1]]]));
	}//end testHoldingConditionWins()

	/**
	 * A holding condition beats an output tag on the item.
	 *
	 * @return void
	 */
	public function testHoldingConditionBeatsRoutedTag(): void {
		$this->assertSame(['p-big'], $this->fire(items: [['json' => ['n' => 42], 'output' => 'right']]));
	}//end testHoldingConditionBeatsRoutedTag()

	/**
	 * With no condition holding and no tag, the first unconditioned exit is the else.
	 *
	 * @return void
	 */
	public function testElseIsFirstUnconditionedExit(): void {
		$this->assertSame(['p-left'], $this->fire(items: [['json' => ['n' => 5]]]));
		$this->assertSame(['p-left'], $this->fire(items: []));
	}//end testElseIsFirstUnconditionedExit()

	/**
	 * An item tagged for an unconditioned exit, by exit id or by place, takes that exit instead of the else.
	 *
	 * @return void
	 */
	public function testRoutedTagChoosesTheUnconditionedExit(): void {
		$this->assertSame(['p-right'], $this->fire(items: [['json' => ['n' => 5], 'output' => 'right']]));
		$this->assertSame(['p-right'], $this->fire(items: [['json' => ['n' => 5], 'output' => 'p-right']]));
	}//end testRoutedTagChoosesTheUnconditionedExit()

	/**
	 * Items tagged for two exits reach both, in declaration order and without duplicates.
	 *
	 * @return void
	 */
	public function testItemsTaggedForTwoExitsReachBoth(): void {
		$items = [
			['json' => ['n' => 5], 'output' => 'right'],
			['json' => ['n' => 5], 'output' => 'left'],
			['json' => ['n' => 5], 'output' => 'p-right'],
		];

		$this->assertSame(['p-left', 'p-right'], $this->fire(items: $items));
	}//end testItemsTaggedForTwoExitsReachBoth()

	/**
	 * Two tagged exits that lead to the same place mark it once.
	 *
	 * @return void
	 */
	public function testTaggedExitsSharingAPlaceMarkItOnce(): void {
		$flow = $this->switchFlow();
		$flow['edges'][] = ['from' => 'sw', 'fromExit' => 'right', 'to' => 'p-left'];

		$items = [
			['json' => ['n' => 5], 'output' => 'left'],
			['json' => ['n' => 5], 'output' => 'right'],
		];

		$this->assertSame(['p-left', 'p-right'], $this->fire(items: $items, flow: $flow));
	}//end testTaggedExitsSharingAPlaceMarkItOnce()

	/**
	 * A tag naming a conditioned exit does not take it when its condition fails; the else is taken.
	 *
	 * @return void
	 */
	public function testTagForConditionedExitDoesNotBypassItsCondition(): void {
		$this->assertSame(['p-left'], $this->fire(items: [['json' => ['n' => 5], 'output' => 'big']]));
	}//end testTagForConditionedExitDoesNotBypassItsCondition()

	/**
	 * A node that declares no exits sends the token to every candidate place.
	 *
	 * @return void
	 */
	public function testNodeWithoutExitsTakesEveryCandidate(): void {
		$flow = ['nodes' => [['id' => 'sw', 'exits' => []]], 'edges' => []];

		$this->assertSame(self::CANDIDATES, $this->fire(items: [['json' => []]], flow: $flow));
	}//end testNodeWithoutExitsTakesEveryCandidate()

	/**
	 * Exits that only carry conditions, none holding, reach nothing rather than broadcasting.
	 *
	 * @return void
	 */
	public function testNoHoldingConditionAndNoElseReachesNothing(): void {
		$flow = $this->switchFlow();
		$flow['nodes'][0]['exits'] = [$flow['nodes'][0]['exits'][1], $flow['nodes'][0]['exits'][2]];

		$this->assertSame([], $this->fire(items: [['json' => ['n' => 5]]], flow: $flow));
	}//end testNoHoldingConditionAndNoElseReachesNothing()

	/**
	 * An exit with no edge to a candidate place is skipped, even when its condition holds.
	 *
	 * @return void
	 */
	public function testExitWithoutPlacesIsSkipped(): void {
		$flow = $this->switchFlow();
		$flow['edges'][0]['to'] = 'p-not-a-candidate';

		$this->assertSame(['p-left'], $this->fire(items: [['json' => ['n' => 42]]], flow: $flow));
	}//end testExitWithoutPlacesIsSkipped()

	/**
	 * The routed tags are the non-empty string outputs the items carry.
	 *
	 * @return void
	 */
	public function testRoutedTags(): void {
		$tags = $this->chooser->routedTags(items: [
			['output' => 'a'],
			['output' => ''],
			['output' => 3],
			['json' => []],
			['output' => 'b'],
			['output' => 'a'],
		]);

		$this->assertSame(['a' => true, 'b' => true], $tags);
	}//end testRoutedTags()
}//end class
