<?php

/**
 * PositionTaskData builds the task one approval position is provisioned as:
 * its title and description, who it is offered to and whether it starts
 * enabled, the anchor and template identity, and the form it presents.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskSequence;
use OCA\OpenRegister\Service\Task\ChainPosition;
use OCA\OpenRegister\Service\Task\PositionTaskData;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Task\PositionTaskData
 * @uses \OCA\OpenRegister\Service\Task\ChainPosition
 * @uses \OCA\OpenRegister\Db\TaskSequence
 */
class PositionTaskDataTest extends TestCase {

	private function sequence(): TaskSequence {
		$sequence = new TaskSequence();
		$sequence->setUuid('seq-1');
		$sequence->setChainKey('purchase');
		$sequence->setAnchorObjectUuid('obj-9');
		$sequence->setRequesterId('alice');
		$sequence->setRegisterId(4);
		$sequence->setSchemaId(5);
		$sequence->setTemplateId('6');
		$sequence->setTemplateVersion(2);
		$sequence->setRunUuid('run-1');
		$sequence->setNodeId('node-3');

		return $sequence;
	}//end sequence()

	public function testThePositionTaskCarriesTextRoutingAndTheSequenceIdentity(): void {
		$snapshot = ['order' => 2, 'role' => ' managers '];
		$data     = (new PositionTaskData())->of(sequence: $this->sequence(), position: new ChainPosition(snapshot: $snapshot, index: 2, count: 3));

		self::assertSame('Approve purchase (step 2 of 3)', $data['title']);
		self::assertSame('Approval step 2 of 3 for purchase on object obj-9.', $data['description']);
		self::assertSame(Task::STATE_AVAILABLE, $data['state'], 'only the first position starts enabled');
		self::assertSame(Task::PERFORMER_GROUP, $data['performerType']);
		self::assertSame(['managers'], $data['candidateGroups'], 'the role is trimmed');
		self::assertSame('single-role', $data['routingStrategy']);
		self::assertSame('alice', $data['requester']);
		self::assertSame('obj-9', $data['objectUuid']);
		self::assertSame(4, $data['registerId']);
		self::assertSame(5, $data['schemaId']);
		self::assertSame('6', $data['templateId']);
		self::assertSame(2, $data['templateVersion']);
		self::assertSame($snapshot, $data['templateSnapshot']);
		self::assertSame('seq-1', $data['sequenceUuid']);
		self::assertSame(2, $data['sequencePosition']);
		self::assertSame('run-1', $data['runUuid']);
		self::assertSame('node-3', $data['nodeId']);
		self::assertArrayNotHasKey('metadata', $data, 'a position without a form adds no metadata');
	}//end testThePositionTaskCarriesTextRoutingAndTheSequenceIdentity()

	public function testTheFirstPositionStartsEnabled(): void {
		$data = (new PositionTaskData())->of(sequence: $this->sequence(), position: new ChainPosition(snapshot: ['role' => 'a'], index: 1, count: 2));

		self::assertSame(Task::STATE_ENABLED, $data['state']);
		self::assertSame(1, $data['sequencePosition'], 'without an order the position index is its place');
	}//end testTheFirstPositionStartsEnabled()

	public function testAPositionFormIsCopiedUnderMetadata(): void {
		$form = ['fields' => [['key' => 'reason']]];
		$data = (new PositionTaskData())->of(sequence: $this->sequence(), position: new ChainPosition(snapshot: ['role' => 'a', 'form' => $form], index: 1, count: 1));

		self::assertSame(['form' => $form], $data['metadata']);
	}//end testAPositionFormIsCopiedUnderMetadata()

	public function testAnEmptyOrMalformedFormAddsNothing(): void {
		$generator = new PositionTaskData();

		foreach ([[], 'text', null] as $form) {
			$data = $generator->of(sequence: $this->sequence(), position: new ChainPosition(snapshot: ['role' => 'a', 'form' => $form], index: 1, count: 1));
			self::assertArrayNotHasKey('metadata', $data);
		}
	}//end testAnEmptyOrMalformedFormAddsNothing()

	public function testAMissingRoleLeavesAnEmptyCandidateGroup(): void {
		$data = (new PositionTaskData())->of(sequence: $this->sequence(), position: new ChainPosition(snapshot: [], index: 2, count: 2));

		self::assertSame([''], $data['candidateGroups']);
	}//end testAMissingRoleLeavesAnEmptyCandidateGroup()

	public function testADeclaredOrderOtherThanTheIndexNamesTheStep(): void {
		$data = (new PositionTaskData())->of(sequence: $this->sequence(), position: new ChainPosition(snapshot: ['role' => 'board', 'order' => 5], index: 2, count: 6));

		self::assertSame('Approve purchase (step 5 of 6)', $data['title']);
		self::assertSame('Approval step 5 of 6 for purchase on object obj-9.', $data['description']);
		self::assertSame(5, $data['sequencePosition'], 'the declared order wins over the index');
		self::assertSame(Task::STATE_AVAILABLE, $data['state'], 'the state follows the index, not the order');
	}//end testADeclaredOrderOtherThanTheIndexNamesTheStep()

	public function testAnEmptySequenceStillNamesTheStep(): void {
		$data = (new PositionTaskData())->of(sequence: new TaskSequence(), position: new ChainPosition(snapshot: [], index: 1, count: 1));

		self::assertSame('Approve  (step 1 of 1)', $data['title']);
		self::assertSame('Approval step 1 of 1 for  on object .', $data['description']);
		self::assertNull($data['objectUuid']);
		self::assertNull($data['sequenceUuid']);
	}//end testAnEmptySequenceStillNamesTheStep()
}//end class
