<?php

/**
 * The state and flow parts of an inbox selection reach the criteria the mapper reads.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\TaskInboxAnchor;
use OCA\OpenRegister\Db\TaskInboxAudience;
use OCA\OpenRegister\Db\TaskInboxCriteria;
use OCA\OpenRegister\Db\TaskInboxFilter;
use OCA\OpenRegister\Db\TaskInboxFlowNode;
use OCA\OpenRegister\Db\TaskInboxSelection;
use OCA\OpenRegister\Db\TaskInboxStates;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for {@see TaskInboxStates} and {@see TaskInboxFlowNode} as parts of a selection.
 */
#[CoversClass(TaskInboxStates::class)]
#[CoversClass(TaskInboxFlowNode::class)]
#[CoversClass(TaskInboxFilter::class)]
#[CoversClass(TaskInboxAnchor::class)]
#[UsesClass(TaskInboxCriteria::class)]
#[UsesClass(TaskInboxAudience::class)]
#[UsesClass(TaskInboxSelection::class)]
final class TaskInboxNestedSelectionTest extends TestCase {

	/**
	 * An empty filter and anchor restrict nothing.
	 *
	 * @return void
	 */
	public function testDefaultsRestrictNothing(): void {
		$criteria = new TaskInboxCriteria(audience: new TaskInboxAudience(uid: 'anna'), selection: new TaskInboxSelection());

		$this->assertSame([], $criteria->states);
		$this->assertNull($criteria->isTerminal);
		$this->assertNull($criteria->flowId);
		$this->assertNull($criteria->nodeId);
	}//end testDefaultsRestrictNothing()

	/**
	 * The states, terminality, flow and node given in the parts end up on the criteria.
	 *
	 * @return void
	 */
	public function testPartsReachTheCriteria(): void {
		$selection = new TaskInboxSelection(
			filter: new TaskInboxFilter(
				state: new TaskInboxStates(states: ['active', 'enabled'], isTerminal: false),
				priority: 'high',
				kind: 'form',
				term: 'permit'
			),
			anchor: new TaskInboxAnchor(
				objectUuid: 'case-1',
				includeBlocked: true,
				flow: new TaskInboxFlowNode(flowId: 'flow-1', nodeId: 'review')
			)
		);

		$criteria = new TaskInboxCriteria(audience: new TaskInboxAudience(uid: 'anna'), selection: $selection);

		$this->assertSame(['active', 'enabled'], $criteria->states);
		$this->assertFalse($criteria->isTerminal);
		$this->assertSame('high', $criteria->priority);
		$this->assertSame('form', $criteria->kind);
		$this->assertSame('permit', $criteria->term);
		$this->assertSame('case-1', $criteria->objectUuid);
		$this->assertTrue($criteria->includeBlocked);
		$this->assertSame('flow-1', $criteria->flowId);
		$this->assertSame('review', $criteria->nodeId);
	}//end testPartsReachTheCriteria()

	/**
	 * A flow without a node narrows to the flow only.
	 *
	 * @return void
	 */
	public function testFlowWithoutNode(): void {
		$anchor = new TaskInboxAnchor(flow: new TaskInboxFlowNode(flowId: 'flow-2'));

		$this->assertSame('flow-2', $anchor->flow->flowId);
		$this->assertNull($anchor->flow->nodeId);
		$this->assertNull($anchor->objectUuid);
		$this->assertFalse($anchor->includeBlocked);
	}//end testFlowWithoutNode()
}//end class
