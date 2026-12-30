<?php

/**
 * Unit tests for FlowDeadEndSteps.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowDeadEndSteps;
use OCA\OpenRegister\Service\Flow\FlowNodePreflight;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The dead-end step ids a graph reports, taken from the preflight warnings.
 */
#[CoversClass(FlowDeadEndSteps::class)]
class FlowDeadEndStepsTest extends TestCase {

	/** @var FlowNodePreflight&MockObject */
	private FlowNodePreflight $preflight;

	/**
	 * Build the preflight double.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->preflight = $this->createMock(originalClassName: FlowNodePreflight::class);
	}//end setUp()

	/**
	 * Only dead-end warnings count, in the order the preflight reports them.
	 *
	 * @return void
	 */
	public function testOnlyDeadEndWarningsAreReturnedInOrder(): void {
		$this->preflight->method('inspect')->willReturn(
			[
				'warnings' => [
					['reason' => FlowNodePreflight::REASON_DEAD_END, 'step' => 'b'],
					['reason' => 'something-else', 'step' => 'x'],
					['reason' => FlowNodePreflight::REASON_DEAD_END, 'step' => 'a'],
				],
			]
		);

		$steps = (new FlowDeadEndSteps(preflight: $this->preflight))->inGraph(graph: []);

		$this->assertSame(expected: ['b', 'a'], actual: $steps);
	}//end testOnlyDeadEndWarningsAreReturnedInOrder()

	/**
	 * A sound graph, with no warnings at all, has no dead ends.
	 *
	 * @return void
	 */
	public function testAGraphWithoutWarningsHasNoDeadEnds(): void {
		$this->preflight->method('inspect')->willReturn(['errors' => []]);

		$this->assertSame(expected: [], actual: (new FlowDeadEndSteps(preflight: $this->preflight))->inGraph(graph: []));
	}//end testAGraphWithoutWarningsHasNoDeadEnds()

	/**
	 * The graph's nodes and edges reach the preflight, and a missing key becomes an empty list.
	 *
	 * @return void
	 */
	public function testTheGraphIsHandedOverAsNodesAndEdges(): void {
		$this->preflight->expects($this->once())
			->method('inspect')
			->with(['nodes' => [['id' => 'n1']], 'edges' => []])
			->willReturn([]);

		(new FlowDeadEndSteps(preflight: $this->preflight))->inGraph(graph: ['nodes' => [['id' => 'n1']], 'other' => 1]);
	}//end testTheGraphIsHandedOverAsNodesAndEdges()

	/**
	 * A dead-end warning with no step name reports an empty id rather than failing.
	 *
	 * @return void
	 */
	public function testADeadEndWithoutAStepNameReportsAnEmptyId(): void {
		$this->preflight->method('inspect')->willReturn(
			['warnings' => [['reason' => FlowNodePreflight::REASON_DEAD_END]]]
		);

		$this->assertSame(expected: [''], actual: (new FlowDeadEndSteps(preflight: $this->preflight))->inGraph(graph: []));
	}//end testADeadEndWithoutAStepNameReportsAnEmptyId()
}//end class
