<?php

/**
 * FlowWriteSimulator: a dry run counts the writes a node would make and reports them.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowStepReport;
use OCA\OpenRegister\Service\Flow\FlowWriteOutcomes;
use OCA\OpenRegister\Service\Flow\FlowWriteSimulator;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowWriteSimulation;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-sync-dry-run/spec.md#requirement-a-dry-run-simulates-the-writing-steps-req-fesr-002
 */
class FlowWriteSimulatorTest extends TestCase {

	/**
	 * @return array<string, mixed>
	 */
	private function item(string $outcome, string $uuid): array {
		return [FlowItems::JSON => [FlowWriteOutcomes::ITEM_KEY => ['outcome' => $outcome, 'uuid' => $uuid, 'error' => null]]];
	}

	public function testASimulatedWriteCountsOnlyTheNodesOwnRecordsAndReportsThem(): void {
		$inherited = $this->item(FlowWriteOutcomes::CREATED, 'a');
		$own       = $this->item(FlowWriteOutcomes::UPDATED, 'b');
		$node      = $this->createMockForIntersectionOfInterfaces([IFlowNode::class, IFlowWriteSimulation::class]);
		$node->method('simulate')->willReturn([$inherited, $own]);
		$node->method('getDisplayName')->willReturn('Save object');
		$report = new FlowStepReport();

		$result = (new FlowWriteSimulator())->simulate($node, new FlowNodeCall(items: [$inherited], context: [FlowStepReport::CONTEXT_KEY => $report]));

		$this->assertSame([$inherited, $own], $result['items']);
		$this->assertNull($result['error']);
		$this->assertFalse($result['preview']['performed']);
		$this->assertTrue($result['preview']['simulated']);
		$this->assertSame('Save object was simulated', $result['preview']['summary']);
		$counts = $result['preview'][FlowWriteOutcomes::REPORT_KEY];
		$this->assertSame(1, $counts[FlowWriteOutcomes::UPDATED]);
		$this->assertSame(0, $counts[FlowWriteOutcomes::CREATED]);
		$this->assertSame($counts, $report->take()[FlowWriteOutcomes::REPORT_KEY]);
	}

	public function testASimulationWithoutAReportStillAnswersThePreview(): void {
		$node = $this->createMockForIntersectionOfInterfaces([IFlowNode::class, IFlowWriteSimulation::class]);
		$node->method('simulate')->willReturn([]);
		$node->method('getDisplayName')->willReturn('Delete');

		$result = (new FlowWriteSimulator())->simulate($node, new FlowNodeCall());

		$this->assertSame([], $result['items']);
		$this->assertSame(0, $result['preview'][FlowWriteOutcomes::REPORT_KEY][FlowWriteOutcomes::CREATED]);
	}

	/**
	 * A step that reported its own outcomes (a sub-flow adding up its children) keeps them.
	 *
	 * @spec openspec/changes/dry-run-sub-flow-outcomes/specs/flow-run-outcome-summary/spec.md
	 */
	public function testAStepThatReportedItsOwnOutcomesKeepsThem(): void {
		$report = new FlowStepReport();
		$children = (new FlowWriteOutcomes())->sum(left: [], right: [FlowWriteOutcomes::CREATED => 7, FlowWriteOutcomes::SKIPPED => 2]);
		$written = $this->item(FlowWriteOutcomes::UPDATED, 'c');
		$node = $this->createMockForIntersectionOfInterfaces([IFlowNode::class, IFlowWriteSimulation::class]);
		$node->method('simulate')->willReturnCallback(
			static function () use ($report, $children, $written): array {
				$report->put(key: FlowWriteOutcomes::REPORT_KEY, value: $children);
				return [$written];
			}
		);
		$node->method('getDisplayName')->willReturn('Run a flow');

		$result = (new FlowWriteSimulator())->simulate($node, new FlowNodeCall(items: [], context: [FlowStepReport::CONTEXT_KEY => $report]));

		$this->assertSame($children, $result['preview'][FlowWriteOutcomes::REPORT_KEY], 'the children\'s outcomes, not a recount of the output items');
		$this->assertSame($children, $report->take()[FlowWriteOutcomes::REPORT_KEY]);
	}

	public function testAFailingSimulationAnswersItsErrorAndNoItems(): void {
		$node = $this->createMockForIntersectionOfInterfaces([IFlowNode::class, IFlowWriteSimulation::class]);
		$node->method('simulate')->willThrowException(new RuntimeException('schema gone'));

		$result = (new FlowWriteSimulator())->simulate($node, new FlowNodeCall());

		$this->assertSame(['items' => null, 'preview' => [], 'error' => 'schema gone'], $result);
	}
}
