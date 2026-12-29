<?php

/**
 * Tests for FlowRunAdvanceRecording, the bundle FlowRunAdvancer is built from,
 * and for advanceStream() taking its stream and budget as one FlowStreamAdvance.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ProcessRevealAuditInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RevealingProcess;
use OCA\OpenRegister\Service\Flow\FlowExecution;
use OCA\OpenRegister\Service\Flow\FlowLocator;
use OCA\OpenRegister\Service\Flow\FlowRunAdvanceRecording;
use OCA\OpenRegister\Service\Flow\FlowRunAdvancer;
use OCA\OpenRegister\Service\Flow\FlowRunPass;
use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;
use OCA\OpenRegister\Service\Flow\FlowStreamAdvance;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use stdClass;

/**
 * The recording bundle hands the advancer its run store and its reveal audit.
 */
class FlowRunAdvanceRecordingTest extends TestCase {

	/**
	 * The bundle keeps the store it was given; the audit is optional and null by default.
	 *
	 * @return void
	 */
	public function testTheBundleKeepsItsCollaborators(): void {
		$mapper = $this->createMock(FlowRunMapperInterface::class);
		$audit  = $this->createMock(ProcessRevealAuditInterface::class);

		$bare = new FlowRunAdvanceRecording(mapper: $mapper);
		$full = new FlowRunAdvanceRecording(mapper: $mapper, processAudit: $audit);

		$this->assertSame($mapper, $bare->mapper);
		$this->assertNull($bare->processAudit);
		$this->assertSame($mapper, $full->mapper);
		$this->assertSame($audit, $full->processAudit);
	}//end testTheBundleKeepsItsCollaborators()

	/**
	 * A resolved stream advance runs through the bundle's reveal audit, named
	 * after the run, and hands the engine the very advance it was given.
	 *
	 * @return void
	 */
	public function testAStreamAdvanceRunsThroughTheBundlesAudit(): void {
		$run = new FlowRun();
		$run->setUuid('run-9');
		$run->setFlowId('f1');
		$run->setSubjectUuid('o1');
		$run->setSubjectRegister('r');
		$run->setSubjectSchema('s');

		$locator = $this->createMock(FlowLocator::class);
		$locator->method('resolveFlow')->willReturn(['id' => 'f1']);
		$locator->method('resolveObject')->willReturn(new stdClass());

		$advance = new FlowStreamAdvance(streamId: 's-ask', budget: 2);
		$runner  = $this->createMock(FlowRunServiceInterface::class);
		$runner->expects($this->once())->method('advanceBranch')->willReturnCallback(
			function (FlowRunPass $pass, FlowStreamAdvance $given) use ($advance): FlowRun {
				$this->assertSame($advance, $given);
				return $pass->run;
			}
		);

		$audit = $this->createMock(ProcessRevealAuditInterface::class);
		$audit->expects($this->once())->method('run')->willReturnCallback(
			function (RevealingProcess $process, callable $operation): mixed {
				$this->assertSame(['flow', 'run-9'], [$process->process, $process->runId]);
				return $operation();
			}
		);

		$mapper = $this->createMock(FlowRunMapperInterface::class);
		$mapper->expects($this->never())->method('update');

		$advancer = new FlowRunAdvancer(
			recording: new FlowRunAdvanceRecording(mapper: $mapper, processAudit: $audit),
			execution: new FlowExecution($locator, $runner, new NullLogger())
		);

		$this->assertSame($run, $advancer->advanceStream(run: $run, advance: $advance));
	}//end testAStreamAdvanceRunsThroughTheBundlesAudit()
}//end class
