<?php

/**
 * FlowProgressServiceTailTest: a step without a label or name is shown by its node id.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use DateTime;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Db\FlowRunStepMapperInterface;
use OCA\OpenRegister\Db\TaskInboxCriteria;
use OCA\OpenRegister\Db\TaskMapper;
use OCA\OpenRegister\Service\Flow\FlowProgressPeriod;
use OCA\OpenRegister\Service\Flow\FlowProgressService;
use OCA\OpenRegister\Service\Flow\FlowProgressSources;
use OCA\OpenRegister\Service\Task\TaskTemporalProjection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(FlowProgressService::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxAnchor::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxAudience::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxCriteria::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxDueWindow::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxFilter::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxOrder::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxSelection::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowProgressTaskReads::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowProgressPeriod::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowProgressSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskTemporalProjection::class)]
class FlowProgressServiceTailTest extends TestCase {

	public function testAStepWithoutALabelOrNameIsShownByItsId(): void {
		$flow = new Flow();
		$flow->setUuid('flow-1');
		$flow->setOrganisation('org-a');
		$flow->setNodes([['id' => 'check-docs', 'type' => 'openregister.user-task', 'label' => '  ']]);

		$service = new FlowProgressService(
			sources: new FlowProgressSources(
				runs: $this->createMock(FlowRunMapperInterface::class),
				steps: $this->createMock(FlowRunStepMapperInterface::class),
				tasks: $this->createMock(TaskMapper::class)
			),
			temporal: new TaskTemporalProjection()
		);

		$report = $service->forFlow(flow: $flow, period: new FlowProgressPeriod(from: '2026-08-01T00:00:00+00:00', to: '2026-10-30T00:00:00+00:00', now: new DateTime('2026-10-30T00:00:00+00:00')));

		$this->assertSame(['check-docs'], array_column($report['steps'], 'nodeId'));
		$this->assertSame('check-docs', $report['steps'][0]['name']);
	}
	public function testANodeWithoutAnIdIsSkippedAndANonStringTypeReadsAsAutomatic(): void {
		$flow = new Flow();
		$flow->setUuid('flow-1');
		$flow->setOrganisation('org-a');
		$flow->setNodes([['label' => 'No id'], 'not-a-node', ['id' => 'route', 'name' => 'Route', 'type' => ['x']]]);

		$service = new FlowProgressService(
			sources: new FlowProgressSources(
				runs: $this->createMock(FlowRunMapperInterface::class),
				steps: $this->createMock(FlowRunStepMapperInterface::class),
				tasks: $this->createMock(TaskMapper::class)
			),
			temporal: new TaskTemporalProjection()
		);

		$period = new FlowProgressPeriod(
			from: '2026-08-01T00:00:00+00:00',
			to: '2026-10-30T00:00:00+00:00',
			now: new DateTime('2026-10-30T00:00:00+00:00')
		);
		$report = $service->forFlow(flow: $flow, period: $period);

		$this->assertSame(['route'], array_column($report['steps'], 'nodeId'));
		$this->assertSame('Route', $report['steps'][0]['name']);
		$this->assertNull($report['steps'][0]['type']);
		$this->assertSame('automatic', $report['steps'][0]['kind']);
		$numbers = array_intersect_key($report['steps'][0], array_flip(['open', 'done', 'overdue', 'executions', 'failed']));
		$this->assertSame(['open' => 0, 'done' => 0, 'overdue' => 0, 'executions' => 0, 'failed' => 0], $numbers);
	}
}
