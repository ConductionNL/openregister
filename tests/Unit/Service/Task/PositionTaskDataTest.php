<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskSequence;
use OCA\OpenRegister\Service\Task\ChainPosition;
use OCA\OpenRegister\Service\Task\PositionTaskData;
use PHPUnit\Framework\TestCase;

/**
 * Pins the task data PositionTaskData builds for one step of an approval
 * chain: the step's title and description, the first step enabled and the
 * rest available, the role as the one candidate group, the anchor's fields,
 * the step's form as metadata, and the sequence's place in its run.
 */
final class PositionTaskDataTest extends TestCase {

	private static function sequence(): TaskSequence {
		$sequence = new TaskSequence();
		$sequence->setUuid('seq-1');
		$sequence->setChainKey('budget-amendment');
		$sequence->setAnchorObjectUuid('obj-9');
		$sequence->setRequesterId('alice');
		$sequence->setRegisterId(4);
		$sequence->setSchemaId(12);
		$sequence->setTemplateId('tpl-approval');
		$sequence->setTemplateVersion(3);
		$sequence->setRunUuid('run-7');
		$sequence->setNodeId('node-approve');
		return $sequence;
	}

	public function testTheFirstStepIsEnabledAndCarriesEveryField(): void {
		$snapshot = ['role' => ' finance ', 'form' => ['fields' => [['name' => 'reason']]]];

		$data = (new PositionTaskData())->of(sequence: self::sequence(), position: new ChainPosition(snapshot: $snapshot, index: 1, count: 3));

		$this->assertSame(
			[
				'title'            => 'Approve budget-amendment (step 1 of 3)',
				'description'      => 'Approval step 1 of 3 for budget-amendment on object obj-9.',
				'state'            => Task::STATE_ENABLED,
				'performerType'    => Task::PERFORMER_GROUP,
				'candidateGroups'  => ['finance'],
				'routingStrategy'  => 'single-role',
				'requester'        => 'alice',
				'objectUuid'       => 'obj-9',
				'registerId'       => 4,
				'schemaId'         => 12,
				'templateId'       => 'tpl-approval',
				'templateVersion'  => 3,
				'metadata'         => ['form' => ['fields' => [['name' => 'reason']]]],
				'templateSnapshot' => $snapshot,
				'sequenceUuid'     => 'seq-1',
				'sequencePosition' => 1,
				'runUuid'          => 'run-7',
				'nodeId'           => 'node-approve',
			],
			$data
		);
	}

	public function testALaterStepIsAvailableAndItsDeclaredOrderNamesTheStep(): void {
		$position = new ChainPosition(snapshot: ['role' => 'board', 'order' => 5], index: 2, count: 6);

		$data = (new PositionTaskData())->of(sequence: self::sequence(), position: $position);

		$this->assertSame(Task::STATE_AVAILABLE, $data['state']);
		$this->assertSame('Approve budget-amendment (step 5 of 6)', $data['title']);
		$this->assertSame('Approval step 5 of 6 for budget-amendment on object obj-9.', $data['description']);
		$this->assertSame(5, $data['sequencePosition']);
		$this->assertSame(['board'], $data['candidateGroups']);
	}

	public function testAStepWithoutAFormHasNoMetadataAndWithoutARoleAnEmptyGroup(): void {
		$withoutForm = (new PositionTaskData())->of(sequence: self::sequence(), position: new ChainPosition(snapshot: [], index: 2, count: 2));
		$emptyForm   = (new PositionTaskData())->of(sequence: self::sequence(), position: new ChainPosition(snapshot: ['form' => []], index: 2, count: 2));
		$notAForm    = (new PositionTaskData())->of(sequence: self::sequence(), position: new ChainPosition(snapshot: ['form' => 'x'], index: 2, count: 2));

		$this->assertArrayNotHasKey('metadata', $withoutForm);
		$this->assertArrayNotHasKey('metadata', $emptyForm);
		$this->assertArrayNotHasKey('metadata', $notAForm);
		$this->assertSame([''], $withoutForm['candidateGroups']);
		$this->assertSame(2, $withoutForm['sequencePosition']);
	}

	public function testAnEmptySequenceStillNamesTheStep(): void {
		$data = (new PositionTaskData())->of(sequence: new TaskSequence(), position: new ChainPosition(snapshot: [], index: 1, count: 1));

		$this->assertSame('Approve  (step 1 of 1)', $data['title']);
		$this->assertSame('Approval step 1 of 1 for  on object .', $data['description']);
		$this->assertNull($data['objectUuid']);
		$this->assertNull($data['sequenceUuid']);
	}
}
