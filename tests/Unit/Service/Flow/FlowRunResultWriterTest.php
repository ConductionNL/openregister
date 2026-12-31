<?php

/**
 * FlowRunResultWriter: a walk's result written back onto its run and flow.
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
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/flow-runs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Db\FlowStateMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowResumeState;
use OCA\OpenRegister\Service\Flow\FlowRunResultWriter;
use OCA\OpenRegister\Service\Flow\FlowRunStores;
use OCA\OpenRegister\Service\Flow\FlowStepHistory;
use OCA\OpenRegister\Service\Flow\FlowToken;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionSecrets;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The run gets the walk's status, items, appended log and error; a resume time
 * and a correlation key only while suspended; the token as JSON; secrets
 * redacted; and a terminal run's outcome lands on its flow.
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowRunResultWriter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStoredContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowLastRunRecorder::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStateBinding::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStepHistory::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunStores::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunStreamStores::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowResumeState::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunMode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowToken::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionSecrets::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
final class FlowRunResultWriterTest extends TestCase {

	/**
	 * @var FlowRunMapperInterface&MockObject
	 */
	private $runs;

	/**
	 * @var FlowMapper&MockObject
	 */
	private $flows;

	/**
	 * The class under test.
	 *
	 * @var FlowRunResultWriter
	 */
	private FlowRunResultWriter $writer;

	/**
	 * A writer whose run mapper hands back what it is given and whose container answers the flow mapper.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->runs = $this->createMock(FlowRunMapperInterface::class);
		$this->runs->method('update')->willReturnArgument(0);
		$this->flows = $this->createMock(FlowMapper::class);
		$container   = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id): object {
				if ($id === 'OCA\OpenRegister\Db\FlowMapper') {
					return $this->flows;
				}

				throw new \RuntimeException('not available: ' . $id);
			}
		);

		$this->writer = new FlowRunResultWriter(
			stores: new FlowRunStores(mapper: $this->runs, stateMapper: $this->createMock(FlowStateMapperInterface::class)),
			history: new FlowStepHistory(),
			logger: $this->createMock(LoggerInterface::class),
			container: $container
		);
	}//end setUp()

	/**
	 * A run of flow f1 with one earlier log entry.
	 *
	 * @return FlowRun
	 */
	private static function flowRun(): FlowRun {
		$run = new FlowRun();
		$run->setUuid('run-1');
		$run->setFlowId('f1');
		$run->setLog([['node' => 'earlier']]);
		return $run;
	}//end flowRun()

	/**
	 * A suspended run keeps its resume time and correlation key, its log is appended, and its flow is not touched.
	 *
	 * @return void
	 */
	public function testASuspendedRunKeepsItsResumeTimeAndCorrelationKey(): void {
		$this->runs->expects($this->once())->method('update');
		$this->flows->expects($this->never())->method('findByUuid');

		$run = $this->writer->persist(
			run: self::flowRun(),
			result: [
				'status'   => FlowRun::STATUS_SUSPENDED,
				'items'    => [['json' => ['a' => 1]]],
				'log'      => [['node' => 'wait']],
				'resumeAt' => '2026-12-27 10:00:00',
				'context'  => [
					FlowToken::CONTEXT_KEY       => new FlowToken(values: ['k' => 'v']),
					FlowResumeState::CONTEXT_KEY => new FlowResumeState(byNode: ['wait' => ['correlationKey' => ' order-9 ']]),
				],
			]
		);

		$this->assertSame(FlowRun::STATUS_SUSPENDED, $run->getStatus());
		$this->assertSame([['json' => ['a' => 1]]], $run->getItems());
		$this->assertSame([['node' => 'earlier'], ['node' => 'wait']], $run->getLog());
		$this->assertSame('2026-12-27 10:00:00', $run->getResumeAt()?->format('Y-m-d H:i:s'));
		$this->assertSame('order-9', $run->getCorrelationKey());
		$this->assertSame(['k' => 'v'], $run->getContext()[FlowToken::CONTEXT_KEY]);
	}//end testASuspendedRunKeepsItsResumeTimeAndCorrelationKey()

	/**
	 * A completed run clears its resume time and correlation key and records its outcome on its flow.
	 *
	 * @return void
	 */
	public function testACompletedRunClearsItsWakeAndRecordsTheLastRun(): void {
		$flow = new Flow();
		$this->flows->expects($this->once())->method('findByUuid')->with('f1')->willReturn($flow);
		$this->flows->expects($this->once())->method('update')->with($flow)->willReturnArgument(0);

		$run = $this->writer->persist(
			run: self::flowRun(),
			result: [
				'status'   => FlowRun::STATUS_COMPLETED,
				'resumeAt' => '2026-12-27 10:00:00',
				'context'  => [FlowResumeState::CONTEXT_KEY => new FlowResumeState(byNode: ['wait' => ['correlationKey' => 'order-9']])],
			]
		);

		$this->assertSame(FlowRun::STATUS_COMPLETED, $run->getStatus());
		$this->assertSame([], $run->getItems());
		$this->assertNull($run->getResumeAt());
		$this->assertNull($run->getCorrelationKey());
		$this->assertSame('run-1', $flow->getLastRunUuid());
		$this->assertSame(FlowRun::STATUS_COMPLETED, $flow->getLastRunStatus());
	}//end testACompletedRunClearsItsWakeAndRecordsTheLastRun()

	/**
	 * A result without a status fails the run.
	 *
	 * @return void
	 */
	public function testAResultWithoutAStatusFailsTheRun(): void {
		$this->flows->method('findByUuid')->willReturn(new Flow());

		$run = $this->writer->persist(run: self::flowRun(), result: ['error' => 'engine broke']);

		$this->assertSame(FlowRun::STATUS_FAILED, $run->getStatus());
		$this->assertSame('engine broke', $run->getError());
	}//end testAResultWithoutAStatusFailsTheRun()

	/**
	 * A writeOnly input is redacted from the items, the log and the error before the run is stored.
	 *
	 * @return void
	 */
	public function testSecretsNeverReachTheRun(): void {
		$this->flows->method('findByUuid')->willReturn(new Flow());
		$ref = (new ObjectActionSecrets())->hold(values: ['pin' => '55555']);
		try {
			$run = $this->writer->persist(
				run: self::flowRun(),
				result: [
					'status'  => FlowRun::STATUS_FAILED,
					'items'   => [['json' => ['code' => '55555']]],
					'log'     => [['node' => 'n', 'output' => '55555']],
					'error'   => 'bad pin 55555',
					'context' => [ObjectActionSecrets::CONTEXT_KEY => $ref],
				]
			);
		} finally {
			(new ObjectActionSecrets())->release(ref: $ref);
		}

		$stored = (string)json_encode(value: [$run->getItems(), $run->getLog(), $run->getError(), $run->getContext()]);
		$this->assertStringNotContainsString('55555', $stored);
	}//end testSecretsNeverReachTheRun()
}//end class
