<?php

/**
 * Where a flow node's exits lead: the step a node id names, the places one exit reaches, and the condition guarding the edge into a node.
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

use OCA\OpenRegister\Service\Flow\FlowExitPlaces;
use OCA\OpenRegister\Service\Flow\FlowNodeExits;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowGraph::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeExits::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowExitPlaces::class)]
class FlowExitPlacesTest extends TestCase {

	/**
	 * A switch node `sw` with a guarded exit `big`, an unguarded `else`, and a third exit that names an empty condition.
	 *
	 * @var array<string, mixed>
	 */
	private const FLOW = [
		'nodes' => [
			'not-a-node',
			['id' => ' start ', 'type' => 'trigger'],
			[
				'id' => 'sw',
				'exits' => [
					['id' => 'big', 'condition' => ['>' => [['var' => 'json.n'], 10]]],
					['id' => 'else'],
					['id' => 'empty', 'condition' => []],
				],
			],
		],
		'edges' => [
			'not-an-edge',
			['from' => 'start', 'to' => 'sw'],
			['from' => 'sw', 'fromExit' => 'big', 'to' => ['p-big', 'p-outside']],
			['from' => ['sw', 'other'], 'fromExit' => 'else', 'to' => 'p-else'],
			['from' => 'sw', 'fromExit' => 'big', 'to' => 'p-big'],
			['from' => 'sw', 'fromExit' => 'empty', 'to' => 'p-empty'],
			['from' => 'sw', 'fromExit' => 'ghost', 'to' => 'p-ghost'],
			['from' => 'elsewhere', 'fromExit' => 'big', 'to' => 'p-foreign'],
		],
	];

	private FlowExitPlaces $places;

	/**
	 * Set up the subject; it has no collaborators to inject.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->places = new FlowExitPlaces();
	}//end setUp()

	/**
	 * The node is found by its trimmed id, skipping entries that are not nodes.
	 *
	 * @return void
	 */
	public function testStepForFindsTheNodeByTrimmedId(): void {
		$this->assertSame('trigger', $this->places->stepFor(flow: self::FLOW, transitionName: 'start')['type']);
		$this->assertSame('sw', $this->places->stepFor(flow: self::FLOW, transitionName: 'sw')['id']);
	}//end testStepForFindsTheNodeByTrimmedId()

	/**
	 * An unknown id, or a flow without nodes, gives an empty step.
	 *
	 * @return void
	 */
	public function testStepForUnknownNodeIsEmpty(): void {
		$this->assertSame([], $this->places->stepFor(flow: self::FLOW, transitionName: 'nope'));
		$this->assertSame([], $this->places->stepFor(flow: [], transitionName: 'sw'));
	}//end testStepForUnknownNodeIsEmpty()

	/**
	 * An exit reaches only the candidate places of edges that leave this node by that exit, without duplicates.
	 *
	 * @return void
	 */
	public function testPlacesForExitKeepsOnlyCandidatesOfThisNodesExit(): void {
		$exits = new FlowNodeExits(flow: self::FLOW, nodeId: 'sw', candidates: ['p-big', 'p-else', 'p-foreign']);

		$this->assertSame(['p-big'], $this->places->placesForExit(exits: $exits, exitId: 'big'));
		$this->assertSame(['p-else'], $this->places->placesForExit(exits: $exits, exitId: 'else'));
		$this->assertSame([], $this->places->placesForExit(exits: $exits, exitId: 'empty'));
		$this->assertSame([], $this->places->placesForExit(exits: $exits, exitId: 'unknown'));
	}//end testPlacesForExitKeepsOnlyCandidatesOfThisNodesExit()

	/**
	 * An edge out of a guarded exit carries that exit's condition.
	 *
	 * @return void
	 */
	public function testConditionReachingReturnsTheGuardOfTheEdgesExit(): void {
		$this->assertSame(
			['>' => [['var' => 'json.n'], 10]],
			$this->places->conditionReaching(flow: self::FLOW, nodeId: 'p-big')
		);
	}//end testConditionReachingReturnsTheGuardOfTheEdgesExit()

	/**
	 * An unbranched edge, a default exit, an empty condition, an undeclared exit and an unreached node are all unconditional.
	 *
	 * @return void
	 */
	public function testConditionReachingIsNullWhenNothingGuardsTheEdge(): void {
		$this->assertNull($this->places->conditionReaching(flow: self::FLOW, nodeId: 'sw'));
		$this->assertNull($this->places->conditionReaching(flow: self::FLOW, nodeId: 'p-else'));
		$this->assertNull($this->places->conditionReaching(flow: self::FLOW, nodeId: 'p-empty'));
		$this->assertNull($this->places->conditionReaching(flow: self::FLOW, nodeId: 'p-ghost'));
		$this->assertNull($this->places->conditionReaching(flow: self::FLOW, nodeId: 'nowhere'));
	}//end testConditionReachingIsNullWhenNothingGuardsTheEdge()

	/**
	 * The exit's condition is found on whichever source node declares it, not only the first `from`.
	 *
	 * @return void
	 */
	public function testConditionReachingLooksUpTheSourceThatDeclaresTheExit(): void {
		$flow = [
			'nodes' => [
				['id' => 'a', 'exits' => [['id' => 'other']]],
				['id' => 'b', 'exits' => [['id' => 'yes', 'condition' => ['==' => [1, 1]]]]],
			],
			'edges' => [['from' => ['a', 'b'], 'fromExit' => 'yes', 'to' => 'target']],
		];

		$this->assertSame(['==' => [1, 1]], $this->places->conditionReaching(flow: $flow, nodeId: 'target'));
	}//end testConditionReachingLooksUpTheSourceThatDeclaresTheExit()

	/**
	 * An edge that names no exit is unconditional, even when its source declares a guarded exit without an id.
	 *
	 * @return void
	 */
	public function testConditionReachingIgnoresExitsWhenTheEdgeNamesNone(): void {
		$flow = [
			'nodes' => [['id' => 'a', 'exits' => [['condition' => ['==' => [1, 2]]]]]],
			'edges' => [['from' => 'a', 'fromExit' => '  ', 'to' => 'target']],
		];

		$this->assertNull($this->places->conditionReaching(flow: $flow, nodeId: 'target'));
	}//end testConditionReachingIgnoresExitsWhenTheEdgeNamesNone()

	/**
	 * Only a non-empty array condition is a guard.
	 *
	 * @return void
	 */
	public function testOnlyANonEmptyArrayConditionIsAGuard(): void {
		$this->assertSame(['var' => 'x'], $this->places->guardOf(exit: ['condition' => ['var' => 'x']]));
		$this->assertNull($this->places->guardOf(exit: ['condition' => []]));
		$this->assertNull($this->places->guardOf(exit: ['condition' => 'x > 1']));
		$this->assertNull($this->places->guardOf(exit: []));
	}//end testOnlyANonEmptyArrayConditionIsAGuard()
}//end class
