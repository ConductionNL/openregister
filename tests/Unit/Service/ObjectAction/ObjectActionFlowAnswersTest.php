<?php

/**
 * Unit test for ObjectActionFlowAnswers: the status and body of each way a run can end.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectAction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectAction;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers take positional args by convention.

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Flow\FlowService;
use OCA\OpenRegister\Service\Flow\MacroActionResolver;
use OCA\OpenRegister\Service\ObjectAction\FlowBodyRun;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionDefinition;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionFlowAnswers;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionFlowEngines;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionFlowStart;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionRunOutcome;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionRunRecorder;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionStepsFlow;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionTarget;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Pins the answer and the single recorded outcome of each run end.
 */
class ObjectActionFlowAnswersTest extends TestCase {

	private MacroActionResolver&MockObject $macros;

	private ObjectActionRunRecorder&MockObject $recorder;

	protected function setUp(): void {
		parent::setUp();
		$this->macros   = $this->createMock(MacroActionResolver::class);
		$this->recorder = $this->createMock(ObjectActionRunRecorder::class);
	}//end setUp()

	private function answers(): ObjectActionFlowAnswers {
		$engines = new ObjectActionFlowEngines($this->createMock(ObjectActionStepsFlow::class), $this->createMock(FlowService::class), $this->macros);

		return new ObjectActionFlowAnswers($engines, $this->recorder);
	}//end answers()

	private function body(): FlowBodyRun {
		return new FlowBodyRun(
			new ObjectActionTarget(new ObjectEntity(), new Schema(), 'reg', 'sch'),
			ObjectActionDefinition::fromDeclaration('act', ['steps' => []]),
			[]
		);
	}//end body()

	private function flowRun(string $status): FlowRun {
		$run = new FlowRun();
		$run->setUuid('run-1');
		$run->setStatus($status);

		return $run;
	}//end flowRun()

	/**
	 * Expect exactly one recorded outcome and return it through a holder.
	 *
	 * @return \ArrayObject<int, ObjectActionRunOutcome>
	 */
	private function expectOneRecord(): \ArrayObject {
		$seen = new \ArrayObject();
		$this->recorder->expects($this->once())->method('record')->willReturnCallback(
			function (ObjectEntity $object, ObjectActionDefinition $definition, array $inputs, ObjectActionRunOutcome $outcome) use ($seen): void {
				$seen[] = $outcome;
			}
		);

		return $seen;
	}//end expectOneRecord()

	public function testAnAsyncStartRecordsQueuedAndAnswers202(): void {
		$seen = $this->expectOneRecord();

		$answer = $this->answers()->answerFor($this->body(), new ObjectActionFlowStart($this->flowRun(FlowRun::STATUS_QUEUED), 'f1', false));

		$this->assertSame(202, $answer['status']);
		$this->assertSame('run-1', $answer['body']['run']);
		$this->assertSame(FlowRun::STATUS_QUEUED, $answer['body']['status']);
		$this->assertSame(FlowRun::STATUS_QUEUED, $seen[0]->outcome);
		$this->assertSame([], $seen[0]->changes);
	}//end testAnAsyncStartRecordsQueuedAndAnswers202()

	public function testASuspendedSyncRunRecordsSuspendedAndAnswers202(): void {
		$seen = $this->expectOneRecord();

		$answer = $this->answers()->answerFor($this->body(), new ObjectActionFlowStart($this->flowRun(FlowRun::STATUS_SUSPENDED), 'f1', true));

		$this->assertSame(202, $answer['status']);
		$this->assertSame(FlowRun::STATUS_SUSPENDED, $seen[0]->outcome);
	}//end testASuspendedSyncRunRecordsSuspendedAndAnswers202()

	public function testACompletedRunAnswers200WithNextAndItsChanges(): void {
		$this->macros->method('changesOf')->willReturn([['field' => 'x']]);
		$this->macros->method('nextForRun')->willReturn('next-step');
		$seen = $this->expectOneRecord();

		$answer = $this->answers()->answerFor($this->body(), new ObjectActionFlowStart($this->flowRun(FlowRun::STATUS_COMPLETED), 'f1', true));

		$this->assertSame(200, $answer['status']);
		$this->assertSame('next-step', $answer['body']['next']);
		$this->assertSame(FlowRun::STATUS_COMPLETED, $answer['body']['outcome']);
		$this->assertSame('act', $answer['body']['action']);
		$this->assertSame(FlowRun::STATUS_COMPLETED, $seen[0]->outcome);
		$this->assertSame([['field' => 'x']], $seen[0]->changes);
	}//end testACompletedRunAnswers200WithNextAndItsChanges()

	public function testARunThatEndedOtherwiseAnswers422WithTheEndedBody(): void {
		$this->macros->method('changesOf')->willReturn([]);
		$this->macros->expects($this->never())->method('nextForRun');
		$seen = $this->expectOneRecord();

		$answer = $this->answers()->answerFor($this->body(), new ObjectActionFlowStart($this->flowRun(FlowRun::STATUS_FAILED), 'f1', true));

		$this->assertSame(422, $answer['status']);
		$this->assertSame('The run ended failed.', $answer['body']['error']);
		$this->assertSame('act', $answer['body']['action']);
		$this->assertSame(FlowRun::STATUS_FAILED, $seen[0]->outcome);
	}//end testARunThatEndedOtherwiseAnswers422WithTheEndedBody()

	public function testAnswerWrapsStatusAndBody(): void {
		$this->assertSame(['status' => 418, 'body' => ['a' => 1]], $this->answers()->answer(418, ['a' => 1]));
	}//end testAnswerWrapsStatusAndBody()
}//end class
