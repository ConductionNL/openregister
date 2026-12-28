<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Flow\FlowExecution;
use OCA\OpenRegister\Service\Flow\FlowLocator;
use OCA\OpenRegister\Service\Flow\FlowRunOrigin;
use OCA\OpenRegister\Service\Flow\FlowRunPass;
use OCA\OpenRegister\Service\Flow\FlowRunService;
use OCA\OpenRegister\Service\Flow\FlowSyncInlineRun;
use OCA\OpenRegister\Service\Flow\QueuedFlowRun;
use OCA\OpenRegister\Service\Flow\FlowTrigger;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use stdClass;

/**
 * A just-queued sync flow runs inline; everything else is left to the worker.
 *
 * @spec openspec/specs/flow-execution-mode/spec.md
 */
class FlowSyncInlineRunTest extends TestCase {

	private FlowLocator&MockObject $locator;

	private FlowRunService&MockObject $runner;

	private LoggerInterface&MockObject $logger;

	/**
	 * The passes the runner was asked to execute.
	 *
	 * @var array<int, array{0: FlowRunPass, 1: FlowRunOrigin}>
	 */
	private array $passes = [];

	protected function setUp(): void {
		parent::setUp();
		$this->locator = $this->createMock(FlowLocator::class);
		$this->runner  = $this->createMock(FlowRunService::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
		$this->runner->method('executePass')->willReturnCallback(
			function (FlowRunPass $pass, FlowRunOrigin $origin): FlowRun {
				$this->passes[] = [$pass, $origin];
				return $pass->run;
			}
		);
	}//end setUp()

	public function testASyncFlowRunsAgainstItsResolvedSubject(): void {
		$object = new stdClass();
		$this->flow(mode: ' Sync ');
		$this->locator->method('resolveObject')->willReturnCallback(
			function (ObjectRef $ref) use ($object): object {
				$this->assertSame(['r', 's', 'u-1'], [$ref->register, $ref->schema, $ref->id]);
				return $object;
			}
		);

		$this->runInline(run: new FlowRun(), subject: ['uuid' => ' u-1 ', 'register' => 'r', 'schema' => 's']);

		$this->assertCount(1, $this->passes);
		$this->assertSame($object, $this->passes[0][0]->subject);
		$this->assertNull($this->passes[0][1]->items);
	}//end testASyncFlowRunsAgainstItsResolvedSubject()

	public function testAnAsyncOrUnknownFlowIsLeftToTheWorker(): void {
		$this->locator->method('resolveFlow')->willReturnOnConsecutiveCalls(['executionMode' => 'async'], null);

		$this->runInline(run: new FlowRun(), subject: []);
		$this->runInline(run: new FlowRun(), subject: []);

		$this->assertSame([], $this->passes);
	}//end testAnAsyncOrUnknownFlowIsLeftToTheWorker()

	public function testAnUnresolvedSubjectIsLeftToTheWorker(): void {
		$this->flow(mode: 'sync');
		$this->locator->method('resolveObject')->willReturn(null);

		$this->runInline(run: new FlowRun(), subject: ['uuid' => 'u-1', 'register' => 'r', 'schema' => 's']);

		$this->assertSame([], $this->passes);
	}//end testAnUnresolvedSubjectIsLeftToTheWorker()

	public function testASubjectlessRunIsSeededFromItsPayload(): void {
		$this->flow(mode: 'sync');
		$run = new FlowRun();
		$run->setContext(['payload' => ['file' => 'a.pdf']]);

		$this->runInline(run: $run, subject: []);

		$this->assertCount(1, $this->passes);
		$this->assertInstanceOf(stdClass::class, $this->passes[0][0]->subject);
		$this->assertCount(1, (array)$this->passes[0][1]->items);
	}//end testASubjectlessRunIsSeededFromItsPayload()

	public function testAFailedInlineRunIsLoggedAndSwallowed(): void {
		$this->locator->method('resolveFlow')->willThrowException(new \RuntimeException('flow table gone'));
		$this->logger->expects($this->once())->method('error')
			->with($this->stringContains('Inline execution of a sync flow failed; the run stays queued and the worker takes over: flow table gone'));

		$this->runInline(run: new FlowRun(), subject: []);

		$this->assertSame([], $this->passes);
	}//end testAFailedInlineRunIsLoggedAndSwallowed()

	private function flow(string $mode): void {
		$this->locator->method('resolveFlow')->willReturn(['id' => 'flow-1', 'executionMode' => $mode]);
	}//end flow()

	private function runInline(FlowRun $run, array $subject): void {
		$inline = new FlowSyncInlineRun(execution: new FlowExecution($this->locator, $this->runner, $this->logger));
		$inline->deferAfterCommit(queued: new QueuedFlowRun(run: $run, flowId: 'flow-1'), trigger: new FlowTrigger(event: 'object.created', subject: $subject));
	}//end runInline()
}//end class
