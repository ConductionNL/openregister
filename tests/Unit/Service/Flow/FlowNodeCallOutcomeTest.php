<?php

/**
 * FlowNodeCallOutcome: a direct-invoked node's result recorded on its run.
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
 * @spec openspec/specs/flow-run-node/spec.md#requirement-a-node-type-opts-in-to-direct-invocation
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\Flow\FlowNodeCallOutcome;
use OCA\OpenRegister\Service\Flow\FlowNodeCallRun;
use OCA\OpenRegister\Service\Flow\FlowNodeHop;
use OCA\OpenRegister\Service\Flow\FlowStepHistory;
use OCA\OpenRegister\Service\Flow\FlowStepReport;
use OCA\OpenRegister\Service\Flow\FlowSuspension;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A completed node puts its items and a step on the run; a thrown error fails
 * the run with its message; a suspension fails it as unsupported.
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowNodeCallOutcome::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeCallRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeHop::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStepHistory::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStepReport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowSuspension::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRun::class)]
final class FlowNodeCallOutcomeTest extends TestCase {

	/**
	 * @var LoggerInterface&MockObject
	 */
	private $logger;

	/**
	 * The class under test.
	 *
	 * @var FlowNodeCallOutcome
	 */
	private FlowNodeCallOutcome $outcome;

	/**
	 * An outcome recorder without step persistence.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->logger  = $this->createMock(LoggerInterface::class);
		$this->outcome = new FlowNodeCallOutcome(history: new FlowStepHistory(), logger: $this->logger);
	}//end setUp()

	/**
	 * One call of node n1 on a running run with an earlier log entry.
	 *
	 * @param array<string, mixed> $context The dispatch context.
	 *
	 * @return FlowNodeCallRun
	 */
	private static function call(array $context = []): FlowNodeCallRun {
		$run = new FlowRun();
		$run->setUuid('run-1');
		$run->setStatus(FlowRun::STATUS_RUNNING);
		$run->setLog([['node' => 'earlier']]);

		$hop = new FlowNodeHop(nodeId: 'n1', stepType: 'mail', startedAt: microtime(true));

		return new FlowNodeCallRun(run: $run, hop: $hop, context: $context, itemsIn: 2);
	}//end call()

	/**
	 * A completed node sets the items and completes the run, appending a step with the counts and the report.
	 *
	 * @return void
	 */
	public function testACompletedNodeCompletesTheRun(): void {
		$report = new FlowStepReport();
		$report->put(key: 'sent', value: 1);
		$call = self::call(context: [FlowStepReport::CONTEXT_KEY => $report]);

		$this->outcome->complete(call: $call, output: [['json' => ['ok' => true]]]);

		$this->assertSame(FlowRun::STATUS_COMPLETED, $call->run->getStatus());
		$this->assertSame([['json' => ['ok' => true]]], $call->run->getItems());
		$log = $call->run->getLog();
		$this->assertCount(2, $log);
		$this->assertSame('completed', $log[1]['status']);
		$this->assertSame(2, $log[1]['itemsIn']);
		$this->assertSame(1, $log[1]['itemsOut']);
		$this->assertArrayHasKey('report', $log[1]);
	}//end testACompletedNodeCompletesTheRun()

	/**
	 * A thrown error fails the run with its message and a warning.
	 *
	 * @return void
	 */
	public function testAThrownErrorFailsTheRun(): void {
		$this->logger->expects($this->once())->method('warning');
		$call = self::call();

		$this->outcome->fail(call: $call, error: new \RuntimeException('smtp down'));

		$this->assertSame(FlowRun::STATUS_FAILED, $call->run->getStatus());
		$this->assertSame('smtp down', $call->run->getError());
		$this->assertSame('failed', $call->run->getLog()[1]['status']);
	}//end testAThrownErrorFailsTheRun()

	/**
	 * A node that suspends fails the run: direct invocation must complete synchronously.
	 *
	 * @return void
	 */
	public function testASuspensionIsNotSupported(): void {
		$this->logger->expects($this->never())->method('warning');
		$call = self::call();

		$this->outcome->fail(call: $call, error: new FlowSuspension(reason: 'waiting for approval'));

		$this->assertSame(FlowRun::STATUS_FAILED, $call->run->getStatus());
		$this->assertStringContainsString('waiting for approval', (string)$call->run->getError());
		$this->assertSame('suspended-unsupported', $call->run->getLog()[1]['reason']);
	}//end testASuspensionIsNotSupported()
}//end class
