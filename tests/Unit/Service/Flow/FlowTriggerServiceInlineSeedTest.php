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
use OCA\OpenRegister\Service\Flow\FlowTriggerService;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use stdClass;

/**
 * Characterises the inline seeding of a sync flow: a resolved subject runs
 * unseeded against the live object, a subjectless run without a payload runs
 * unseeded against a bare holder, and a flow that is not `sync` never runs inline.
 */
class FlowTriggerServiceInlineSeedTest extends TestCase {

	/**
	 * A locator wiring one flow in the given execution mode, resolving objects to `$object`.
	 *
	 * @param string      $mode   The flow's executionMode.
	 * @param object|null $object What resolveObject returns.
	 *
	 * @return FlowLocator
	 */
	private function locator(string $mode, ?object $object=null): FlowLocator {
		$locator = $this->createMock(FlowLocator::class);
		$locator->method('flowsForEvent')->willReturn(['flow-1']);
		$locator->method('resolveFlow')->willReturn(['id' => 'flow-1', 'executionMode' => $mode]);
		$locator->method('resolveObject')->willReturnCallback(
			function (ObjectRef $ref) use ($object): ?object {
				$this->assertSame(['r', 's', 'u-1'], [$ref->register, $ref->schema, $ref->id]);
				return $object;
			}
		);

		return $locator;
	}//end locator()

	/**
	 * Fire one event and capture what the inline pass received.
	 *
	 * @param FlowLocator $locator The locator.
	 * @param FlowRun     $run     The run queueRun hands back.
	 * @param array       $subject The subject descriptor.
	 *
	 * @return array{0: int, 1: array<int, array{0: FlowRunPass, 1: FlowRunOrigin}>}
	 */
	private function fire(FlowLocator $locator, FlowRun $run, array $subject): array {
		$passes = [];
		$runner = $this->createMock(FlowRunService::class);
		$runner->method('queueRun')->willReturn($run);
		$runner->method('executePass')->willReturnCallback(
			function (FlowRunPass $pass, FlowRunOrigin $origin) use (&$passes, $run): FlowRun {
				$passes[] = [$pass, $origin];
				return $run;
			}
		);

		$service = new FlowTriggerService(new FlowExecution($locator, $runner, new NullLogger()));
		$count   = $service->fire(event: 'object.created', subject: $subject);

		return [$count, $passes];
	}//end fire()

	public function testAResolvedSubjectRunsUnseededAgainstTheLiveObject(): void {
		$object = new stdClass();
		$run    = new FlowRun();
		$run->setContext(['payload' => ['ignored' => true]]);

		[$count, $passes] = $this->fire($this->locator('  SYNC ', $object), $run, ['uuid' => ' u-1 ', 'register' => 'r', 'schema' => 's']);

		$this->assertSame(1, $count);
		$this->assertCount(1, $passes);
		$this->assertSame($object, $passes[0][0]->subject);
		$this->assertNull($passes[0][1]->items);
	}//end testAResolvedSubjectRunsUnseededAgainstTheLiveObject()

	public function testASubjectlessRunWithoutPayloadRunsUnseededAgainstABareHolder(): void {
		$run = new FlowRun();

		[$count, $passes] = $this->fire($this->locator('sync'), $run, []);

		$this->assertSame(1, $count);
		$this->assertCount(1, $passes);
		$this->assertInstanceOf(stdClass::class, $passes[0][0]->subject);
		$this->assertNull($passes[0][1]->items);
	}//end testASubjectlessRunWithoutPayloadRunsUnseededAgainstABareHolder()

	public function testAFlowThatIsNotSyncNeverRunsInline(): void {
		[$count, $passes] = $this->fire($this->locator('async', new stdClass()), new FlowRun(), ['uuid' => 'u-1', 'register' => 'r', 'schema' => 's']);

		$this->assertSame(1, $count);
		$this->assertSame([], $passes);
	}//end testAFlowThatIsNotSyncNeverRunsInline()
}//end class
