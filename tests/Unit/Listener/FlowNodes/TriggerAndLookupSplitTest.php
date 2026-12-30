<?php

/**
 * Unit tests for DateAndWebhookTriggerFlowNodes and EnrichFlowNodes.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener\FlowNodes;

use OCA\OpenRegister\Listener\FlowNodes\DateAndWebhookTriggerFlowNodes;
use OCA\OpenRegister\Listener\FlowNodes\EnrichFlowNodes;
use OCA\OpenRegister\Listener\FlowNodes\ObjectLookupFlowNodes;
use OCA\OpenRegister\Listener\FlowNodes\TriggerFlowNodes;
use OCA\OpenRegister\Service\Flow\Nodes\AuditTrailNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\EntityReadNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\ExtendInputNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\LinkObjectNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectReadNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerCalendarNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerManualNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerObjectNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerScheduleNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerWebhookNodeInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The trigger and object-lookup bundles keep their registration order after their last two nodes moved to a bundle of their own.
 *
 *
 * @spec openspec/specs/flow-nodes/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Listener\FlowNodes\DateAndWebhookTriggerFlowNodes::class)]
#[CoversClass(\OCA\OpenRegister\Listener\FlowNodes\EnrichFlowNodes::class)]
#[CoversClass(\OCA\OpenRegister\Listener\FlowNodes\TriggerFlowNodes::class)]
#[CoversClass(\OCA\OpenRegister\Listener\FlowNodes\ObjectLookupFlowNodes::class)]
class TriggerAndLookupSplitTest extends TestCase {

	/**
	 * The calendar entry point comes before the webhook one.
	 *
	 * @return void
	 */
	public function testTheDateTriggerComesBeforeTheWebhook(): void {
		$calendar = $this->createMock(TriggerCalendarNodeInterface::class);
		$webhook  = $this->createMock(TriggerWebhookNodeInterface::class);

		$this->assertSame([$calendar, $webhook], (new DateAndWebhookTriggerFlowNodes($calendar, $webhook))->nodes());
	}//end testTheDateTriggerComesBeforeTheWebhook()

	/**
	 * The triggers keep the order object, schedule, manual, calendar, webhook.
	 *
	 * @return void
	 */
	public function testTheTriggersKeepTheirOrder(): void {
		$object   = $this->createMock(TriggerObjectNodeInterface::class);
		$schedule = $this->createMock(TriggerScheduleNodeInterface::class);
		$manual   = $this->createMock(TriggerManualNodeInterface::class);
		$calendar = $this->createMock(TriggerCalendarNodeInterface::class);
		$webhook  = $this->createMock(TriggerWebhookNodeInterface::class);

		$triggers = new TriggerFlowNodes($object, $schedule, $manual, new DateAndWebhookTriggerFlowNodes($calendar, $webhook));

		$this->assertSame([$object, $schedule, $manual, $calendar, $webhook], $triggers->nodes());
	}//end testTheTriggersKeepTheirOrder()

	/**
	 * Extend references comes before reading entity state.
	 *
	 * @return void
	 */
	public function testExtendComesBeforeEntityRead(): void {
		$extend = $this->createMock(ExtendInputNodeInterface::class);
		$entity = $this->createMock(EntityReadNodeInterface::class);

		$this->assertSame([$extend, $entity], (new EnrichFlowNodes($extend, $entity))->nodes());
	}//end testExtendComesBeforeEntityRead()

	/**
	 * The object lookups keep the order link, read, audit trail, extend, entity read.
	 *
	 * @return void
	 */
	public function testTheObjectLookupsKeepTheirOrder(): void {
		$link   = $this->createMock(LinkObjectNodeInterface::class);
		$read   = $this->createMock(ObjectReadNodeInterface::class);
		$audit  = $this->createMock(AuditTrailNodeInterface::class);
		$extend = $this->createMock(ExtendInputNodeInterface::class);
		$entity = $this->createMock(EntityReadNodeInterface::class);

		$lookups = new ObjectLookupFlowNodes($link, $read, $audit, new EnrichFlowNodes($extend, $entity));

		$this->assertSame([$link, $read, $audit, $extend, $entity], $lookups->nodes());
	}//end testTheObjectLookupsKeepTheirOrder()
}//end class
