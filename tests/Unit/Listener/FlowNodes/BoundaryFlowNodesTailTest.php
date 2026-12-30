<?php

/**
 * Tail test for BoundaryFlowNodes: the harvest-source node comes last when it is wired.
 *
 * With a harvest-source node the boundary bundle lists the case nodes, the
 * trigger nodes and then the harvest node.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Listener\FlowNodes;

use OCA\OpenRegister\Listener\FlowNodes\BoundaryFlowNodes;
use OCA\OpenRegister\Listener\FlowNodes\CaseFlowNodes;
use OCA\OpenRegister\Listener\FlowNodes\TriggerFlowNodes;
use OCA\OpenRegister\Listener\FlowNodes\DateAndWebhookTriggerFlowNodes;
use OCA\OpenRegister\Service\Case\Nodes\CaseAdvanceNodeInterface;
use OCA\OpenRegister\Service\Case\Nodes\CaseOpenNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\HarvestSourceNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerCalendarNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerManualNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerObjectNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerScheduleNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerWebhookNodeInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BoundaryFlowNodes::class)]
#[UsesClass(CaseFlowNodes::class)]
#[UsesClass(TriggerFlowNodes::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Listener\FlowNodes\DateAndWebhookTriggerFlowNodes::class)]
final class BoundaryFlowNodesTailTest extends TestCase {

	public function testTheHarvestSourceNodeComesLastWhenWired(): void {
		$harvest = $this->createMock(HarvestSourceNodeInterface::class);
		$bundle = new BoundaryFlowNodes(
			cases: new CaseFlowNodes(caseOpen: $this->createMock(CaseOpenNodeInterface::class), caseAdvance: $this->createMock(CaseAdvanceNodeInterface::class)),
			triggers: new TriggerFlowNodes(
				triggerObject: $this->createMock(TriggerObjectNodeInterface::class),
				triggerSchedule: $this->createMock(TriggerScheduleNodeInterface::class),
				triggerManual: $this->createMock(TriggerManualNodeInterface::class),
				dateAndWebhook: new DateAndWebhookTriggerFlowNodes(triggerCalendar: $this->createMock(TriggerCalendarNodeInterface::class), triggerWebhook: $this->createMock(TriggerWebhookNodeInterface::class)),
			),
			harvest: $harvest
		);

		$nodes = $bundle->nodes();

		$this->assertCount(8, $nodes);
		$this->assertSame($harvest, $nodes[7]);
	}
}
