<?php

/**
 * Unit test for ObjectActionFlowAnswers.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectAction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-running-an-action-validates-inputs-checks-the-right-and-the-precondition-then-executes-its-body
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectAction;

use OCA\OpenRegister\Db\Flow;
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
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Service\ObjectAction\ObjectActionFlowAnswers
 * @uses   \OCA\OpenRegister\Service\ObjectAction\ObjectActionFlowStart
 * @uses   \OCA\OpenRegister\Service\ObjectAction\ObjectActionRunOutcome
 */
class ObjectActionFlowAnswersTest extends TestCase {

	/**
	 * The macro resolver double.
	 *
	 * @var MacroActionResolver&MockObject
	 */
	private MacroActionResolver&MockObject $macros;

	/**
	 * The run recorder double.
	 *
	 * @var ObjectActionRunRecorder&MockObject
	 */
	private ObjectActionRunRecorder&MockObject $recorder;

	/**
	 * The outcomes the recorder was given.
	 *
	 * @var ObjectActionRunOutcome[]
	 */
	private array $recorded = [];

	protected function setUp(): void {
		$this->macros   = $this->createMock(originalClassName: MacroActionResolver::class);
		$this->recorder = $this->createMock(originalClassName: ObjectActionRunRecorder::class);
		$this->recorder->method('record')->willReturnCallback(
			callback: function ($object, $definition, $inputs, ObjectActionRunOutcome $outcome): void {
				$this->recorded[] = $outcome;
			}
		);
	}

	private function answers(): ObjectActionFlowAnswers {
		$engines = new ObjectActionFlowEngines(
			steps: $this->createMock(originalClassName: ObjectActionStepsFlow::class),
			flows: $this->createMock(originalClassName: FlowService::class),
			macros: $this->macros
		);

		return new ObjectActionFlowAnswers(engines: $engines, recorder: $this->recorder);
	}

	private function bodyRun(): FlowBodyRun {
		return new FlowBodyRun(
			target: new ObjectActionTarget(object: new ObjectEntity(), schema: new Schema(), register: 'zaken', schemaRef: 'zaak'),
			definition: ObjectActionDefinition::fromDeclaration(key: 'close', definition: ['flow' => 'close-and-notify']),
			storable: ['reason' => 'done']
		);
	}

	private function flowRun(string $status): FlowRun {
		$run = new FlowRun();
		$run->setUuid('run-1');
		$run->setStatus($status);

		return $run;
	}

	public function testAFailedStartAnswers422NamingTheAction(): void {
		$answer = $this->answers()->failed(
			definition: ObjectActionDefinition::fromDeclaration(key: 'close', definition: ['flow' => 'x']),
			error: new RuntimeException(message: 'no such flow')
		);

		$this->assertSame(expected: ['status' => 422, 'body' => ['error' => 'no such flow', 'action' => 'close']], actual: $answer);
		$this->assertSame(expected: [], actual: $this->recorded);
	}

	public function testAnAsyncStartAnswers202AndRecordsItQueued(): void {
		$this->macros->expects($this->never())->method('changesOf');
		$start = new ObjectActionFlowStart(run: $this->flowRun(status: FlowRun::STATUS_QUEUED), flowUuid: 'f', sync: false);

		$answer = $this->answers()->answerFor(run: $this->bodyRun(), start: $start);

		$this->assertSame(expected: 202, actual: $answer['status']);
		$this->assertSame(expected: 'queued', actual: $answer['body']['status']);
		$this->assertSame(expected: 'run-1', actual: $answer['body']['run']);
		$this->assertCount(expectedCount: 1, haystack: $this->recorded);
		$this->assertSame(expected: 'queued', actual: $this->recorded[0]->outcome);
		$this->assertSame(expected: [], actual: $this->recorded[0]->changes);
	}

	public function testACompletedRunAnswers200WithItsNextStepAndRecordsItsChanges(): void {
		$this->macros->method('changesOf')->willReturn(value: ['status' => 'closed']);
		$this->macros->method('nextForRun')->willReturn(value: 'archive');
		$start = new ObjectActionFlowStart(run: $this->flowRun(status: FlowRun::STATUS_COMPLETED), flowUuid: 'f', sync: true);

		$answer = $this->answers()->answerFor(run: $this->bodyRun(), start: $start);

		$this->assertSame(expected: 200, actual: $answer['status']);
		$this->assertSame(expected: 'archive', actual: $answer['body']['next']);
		$this->assertSame(expected: 'completed', actual: $answer['body']['outcome']);
		$this->assertSame(expected: ['status' => 'closed'], actual: $this->recorded[0]->changes);
		$this->assertSame(expected: 'completed', actual: $this->recorded[0]->outcome);
	}

	public function testARunThatEndedOtherwiseAnswers422AndIsStillRecorded(): void {
		$this->macros->method('changesOf')->willReturn(value: []);
		$this->macros->expects($this->never())->method('nextForRun');
		$start = new ObjectActionFlowStart(run: $this->flowRun(status: FlowRun::STATUS_FAILED), flowUuid: 'f', sync: true);

		$answer = $this->answers()->answerFor(run: $this->bodyRun(), start: $start);

		$this->assertSame(expected: 422, actual: $answer['status']);
		$this->assertSame(expected: 'failed', actual: $answer['body']['outcome']);
		$this->assertSame(expected: 'close', actual: $answer['body']['action']);
		$this->assertSame(expected: 'failed', actual: $this->recorded[0]->outcome);
	}
}//end class
