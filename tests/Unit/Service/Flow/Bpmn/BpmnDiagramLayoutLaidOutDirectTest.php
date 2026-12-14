<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Bpmn;

use OCA\OpenRegister\Service\Flow\Bpmn\BpmnDiagramLayout;
use OCA\OpenRegister\Service\Flow\Bpmn\FlowBpmnImporter;
use PHPUnit\Framework\TestCase;

/**
 * BpmnDiagramLayout::laidOut called directly: an imported node keeps the position its
 * diagram gave it; a node on an edge gets a column by its longest path from a start and
 * a row by its order within that column; a node on no edge fills a grid below.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
class BpmnDiagramLayoutLaidOutDirectTest extends TestCase {

	private const X = FlowBpmnImporter::LAYOUT_X;
	private const Y = FlowBpmnImporter::LAYOUT_Y;

	/**
	 * @param array<int, array<string, mixed>> $nodes
	 *
	 * @return array<string, mixed>
	 */
	private static function positions(array $nodes): array {
		$out = [];
		foreach ($nodes as $node) {
			$out[$node['id']] = ($node['position'] ?? null);
		}
		return $out;
	}//end positions()

	private static function nodes(string ...$ids): array {
		return array_map(static fn (string $id): array => ['id' => $id, 'type' => 'task'], $ids);
	}//end nodes()

	public function testADiagramPositionWinsOverTheComputedOne(): void {
		$laid = (new BpmnDiagramLayout())->laidOut(
			self::nodes('a', 'b'),
			['b' => ['x' => 7, 'y' => 9]],
			[['from' => 'a', 'to' => 'b']]
		);

		$this->assertSame(['a' => ['x' => 0, 'y' => 0], 'b' => ['x' => 7, 'y' => 9]], self::positions($laid));
		$this->assertSame('task', $laid[1]['type']);
	}//end testADiagramPositionWinsOverTheComputedOne()

	public function testAColumnIsTheLongestPathAndARowTheOrderWithinIt(): void {
		$laid = (new BpmnDiagramLayout())->laidOut(
			self::nodes('start', 'left', 'right', 'end'),
			[],
			[
				['from' => 'start', 'to' => 'left'],
				['from' => 'start', 'to' => 'right'],
				['from' => 'left', 'to' => 'end'],
				['from' => 'start', 'to' => 'end'],
			]
		);

		$this->assertSame([
			'start' => ['x' => 0, 'y' => 0],
			'left'  => ['x' => self::X, 'y' => 0],
			'right' => ['x' => self::X, 'y' => self::Y],
			'end'   => ['x' => 2 * self::X, 'y' => 0],
		], self::positions($laid));
	}//end testAColumnIsTheLongestPathAndARowTheOrderWithinIt()

	public function testNodesOnNoEdgeFillAGridBelowTheTallestColumn(): void {
		$ids = ['a', 'b', 'c'];
		for ($i = 1; $i <= 7; $i++) {
			$ids[] = 'loose'.$i;
		}
		$laid = self::positions((new BpmnDiagramLayout())->laidOut(
			self::nodes(...$ids),
			[],
			[['from' => 'a', 'to' => 'b'], ['from' => 'a', 'to' => 'c']]
		));

		// Column 1 holds b and c, two rows: the grid starts two rows down.
		$top = 2 * self::Y;
		$this->assertSame(['x' => 0, 'y' => $top], $laid['loose1']);
		$this->assertSame(['x' => 5 * self::X, 'y' => $top], $laid['loose6']);
		$this->assertSame(['x' => 0, 'y' => $top + self::Y], $laid['loose7']);
	}//end testNodesOnNoEdgeFillAGridBelowTheTallestColumn()

	public function testWithoutUsableEdgesEveryNodeIsLooseFromTheTop(): void {
		$laid = (new BpmnDiagramLayout())->laidOut(
			self::nodes('a', 'b'),
			[],
			[
				['from' => 'a', 'to' => 'a'],
				['from' => 'a', 'to' => 'ghost'],
				['to' => 'b'],
			]
		);

		$this->assertSame(['a' => ['x' => 0, 'y' => 0], 'b' => ['x' => self::X, 'y' => 0]], self::positions($laid));
	}//end testWithoutUsableEdgesEveryNodeIsLooseFromTheTop()

	public function testACycleStopsAtTheNodeCount(): void {
		$laid = self::positions((new BpmnDiagramLayout())->laidOut(
			self::nodes('a', 'b'),
			[],
			[['from' => 'a', 'to' => 'b'], ['from' => 'b', 'to' => 'a']]
		));

		$this->assertSame(2 * self::X, $laid['a']['x']);
		$this->assertSame(2 * self::X, $laid['b']['x']);
		$this->assertSame([0, self::Y], [$laid['a']['y'], $laid['b']['y']]);
	}//end testACycleStopsAtTheNodeCount()

	public function testACycleBehindAStartCapsEveryNodeOnItAndPutsLooseNodesBelow(): void {
		$laid = self::positions((new BpmnDiagramLayout())->laidOut(
			self::nodes('start', 'a', 'b', 'c', 'tail', 'free'),
			[],
			[
				['from' => 'start', 'to' => 'a'],
				['from' => 'a', 'to' => 'b'],
				['from' => 'b', 'to' => 'c'],
				['from' => 'c', 'to' => 'a'],
				['from' => 'c', 'to' => 'tail'],
			]
		));

		$this->assertSame([
			'start' => ['x' => 0, 'y' => 0],
			'a'     => ['x' => 6 * self::X, 'y' => 0],
			'b'     => ['x' => 6 * self::X, 'y' => self::Y],
			'c'     => ['x' => 6 * self::X, 'y' => 2 * self::Y],
			'tail'  => ['x' => 6 * self::X, 'y' => 3 * self::Y],
			'free'  => ['x' => 0, 'y' => 4 * self::Y],
		], $laid);
	}//end testACycleBehindAStartCapsEveryNodeOnItAndPutsLooseNodesBelow()

	public function testNoNodesLayOutNothing(): void {
		$this->assertSame([], (new BpmnDiagramLayout())->laidOut([], ['a' => ['x' => 1, 'y' => 1]], [['from' => 'a', 'to' => 'b']]));
	}//end testNoNodesLayOutNothing()
}//end class
