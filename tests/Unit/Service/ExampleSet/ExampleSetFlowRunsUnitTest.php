<?php

/**
 * ExampleSetFlowRuns on its own: the run checks, the waiting-run refusals,
 * the write of declared runs and the filling of a waiting run's slot.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use DateTime;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\FlowRunSeedInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetFlowRuns;
use OCA\OpenRegister\Service\Flow\FlowRunSeeds;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRunsWrite;
use OCP\AppFramework\Db\Entity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFlowRuns::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFlowRunCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRunsWrite::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunSeeds::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRun::class)]
class ExampleSetFlowRunsUnitTest extends TestCase {
	/**
	 * The runs the mapper was handed to insert.
	 *
	 * @var array<int, FlowRun>
	 */
	private array $inserted = [];

	/**
	 * The runs the mapper was handed to update.
	 *
	 * @var array<int, FlowRun>
	 */
	private array $updated = [];

	/**
	 * The flow the run seed port finds by uuid.
	 *
	 * @var Flow
	 */
	private Flow $flow;

	/**
	 * The Processes run seeds over a mapper that records inserts and updates and finds $found by uuid.
	 *
	 * @param FlowRun|null $found The run findByUuid hands back.
	 *
	 * @return FlowRunSeeds
	 */
	private function seeds(?FlowRun $found = null): FlowRunSeeds {
		$mapper = $this->createMock(FlowRunMapperInterface::class);
		$mapper->method('insert')->willReturnCallback(function (Entity $entity): Entity {
			$this->inserted[] = $entity;
			return $entity;
		});
		$mapper->method('update')->willReturnCallback(function (Entity $entity): FlowRun {
			$this->updated[] = $entity;
			return $entity;
		});
		if ($found !== null) {
			$mapper->expects($this->once())->method('findByUuid')->with($found->getUuid())->willReturn($found);
		} else {
			$mapper->expects($this->never())->method('findByUuid');
		}

		$flows = $this->createMock(FlowMapperInterface::class);
		$flows->method('findByUuid')->willReturnCallback(fn (string $uuid): Flow => $this->flow);

		return new FlowRunSeeds(runs: $mapper, flows: $flows);
	}

	/**
	 * Flow runs over a container that hands out the run seed port.
	 *
	 * @return ExampleSetFlowRuns
	 */
	private function runs(): ExampleSetFlowRuns {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(FlowRunSeedInterface::class)->willReturn($this->seeds());

		return new ExampleSetFlowRuns(container: $container);
	}

	/**
	 * A stored flow.
	 *
	 * @param string|null $trigger The flow's trigger.
	 *
	 * @return Flow
	 */
	private static function flow(?string $trigger = 'manual'): Flow {
		$flow = new Flow();
		$flow->setUuid('flow-1');
		$flow->setTrigger($trigger);
		$flow->setOrganisation('org-1');

		return $flow;
	}

	/**
	 * A write of $runs on a stored flow with this trigger.
	 *
	 * @param array<int, array<string, mixed>> $runs    The runs.
	 * @param string|null                      $trigger The flow's trigger.
	 *
	 * @return ExampleSetRunsWrite
	 */
	private function write(array $runs, ?string $trigger = 'manual'): ExampleSetRunsWrite {
		$this->flow = self::flow(trigger: $trigger);

		return new ExampleSetRunsWrite(flowUuid: 'flow-1', version: 3, runs: $runs);
	}

	/**
	 * The value with every stored run's uuid renamed `run-<n>` in the order the runs were stored.
	 *
	 * @param mixed $value An entry or a context.
	 *
	 * @return mixed
	 */
	private function numbered(mixed $value): mixed {
		$names = [];
		foreach ($this->inserted as $n => $run) {
			$names[(string) $run->getUuid()] = 'run-'.($n + 1);
		}

		return json_decode(strtr((string) json_encode($value), $names), true);
	}

	public function testRefusalNamesAShapeErrorAndTheFirstFaultyRun(): void {
		$runs  = $this->runs();
		$nodes = [['id' => 'ask', 'type' => 'openregister.user-task']];

		$this->assertSame('runs is a list', $runs->refusal(runs: 'x', nodes: $nodes));
		$this->assertSame('runs is a list', $runs->refusal(runs: ['a' => ['status' => 'completed']], nodes: $nodes));
		$this->assertSame('', $runs->refusal(runs: [], nodes: $nodes));
		$this->assertSame('', $runs->refusal(runs: [['status' => 'completed', 'subject' => 's']], nodes: $nodes));
		$this->assertSame(
			'a run needs the object it ran on (subject)',
			$runs->refusal(runs: [['status' => 'completed', 'subject' => 's'], ['status' => 'completed'], ['status' => 'queued']], nodes: $nodes)
		);
		$this->assertStringContainsString('field "foo"', $runs->refusal(runs: [['status' => 'completed', 'subject' => 's', 'foo' => 1]], nodes: $nodes));
	}

	public function testAWaitingRunNoTaskNamesIsRefusedWithItsFile(): void {
		$fragment = [
			'file'  => 'cases.json',
			'tasks' => [['data' => ['runUuid' => ' {{flow:bezwaar.runs.named}} ']], ['data' => []]],
			'flows' => [
				[
					'key'  => 'bezwaar',
					'data' => ['runs' => [
						['key' => 'named', 'status' => 'suspended'],
						['key' => 'loose', 'status' => 'suspended'],
						['key' => 'done', 'status' => 'completed'],
						['status' => 'suspended'],
						['key' => 5, 'status' => 'suspended'],
					]],
				],
				['key' => 'empty', 'data' => []],
			],
		];

		$this->assertSame(
			['cases.json: flow "bezwaar": waiting run "loose": no task of its fragment names it ({{flow:bezwaar.runs.loose}} as runUuid)'],
			$this->runs()->unnamedRefusals(fragment: $fragment)
		);
		$this->assertSame([], $this->runs()->unnamedRefusals(fragment: ['file' => 'f.json']));
	}

	public function testATaskRefusalChecksTheRunAndTheStepItWaitsOn(): void {
		$runs    = $this->runs();
		$context = ['flows' => [['waitsOn' => ['other' => 'x']], ['waitsOn' => ['run-1' => 'ask']]]];

		$together = 'runUuid and nodeId go together: the run the task waits in, and the step';
		$this->assertSame($together, $runs->taskRefusal(data: ['runUuid' => 'run-1'], context: $context));
		$this->assertSame($together, $runs->taskRefusal(data: ['nodeId' => 'ask', 'runUuid' => '  '], context: $context));
		$this->assertSame('', $runs->taskRefusal(data: [], context: $context));
		$this->assertSame('', $runs->taskRefusal(data: ['runUuid' => 'run-1', 'nodeId' => ' ask '], context: $context));
		$this->assertSame(
			'runUuid "run-9" is not a waiting run a flow of the set declares',
			$runs->taskRefusal(data: ['runUuid' => 'run-9', 'nodeId' => 'ask'], context: $context)
		);
		$this->assertSame(
			'runUuid "run-1" is not a waiting run a flow of the set declares',
			$runs->taskRefusal(data: ['runUuid' => 'run-1', 'nodeId' => 'ask'], context: [])
		);
		$this->assertSame(
			'nodeId "mail" is not the step run "run-1" waits on ("ask")',
			$runs->taskRefusal(data: ['runUuid' => 'run-1', 'nodeId' => 'mail'], context: $context)
		);
	}

	public function testWriteStoresAFinishedRunAsDeclared(): void {
		$entry = $this->runs()->write(write: $this->write(runs: [[
			'key'             => 'done',
			'status'          => 'completed',
			'subject'         => 'case-1',
			'subjectRegister' => 'cases',
			'subjectSchema'   => 'case',
			'trigger'         => 'cron',
			'triggeredBy'     => 'esra',
			'error'           => 'none',
			'created'         => '2024-01-01T10:00:00+00:00',
			'updated'         => '2024-01-02T11:00:00+00:00',
		]]));

		$this->assertSame(['runs' => ['done' => 'run-1']], $this->numbered(value: $entry));
		$this->assertCount(1, $this->inserted);
		$run = $this->inserted[0];
		$this->assertSame('run-1', $this->numbered(value: [$run->getUuid()])[0]);
		$this->assertSame('flow-1', $run->getFlowId());
		$this->assertSame(3, $run->getFlowVersion());
		$this->assertSame('completed', $run->getStatus());
		$this->assertSame('case-1', $run->getSubjectUuid());
		$this->assertSame('cases', $run->getSubjectRegister());
		$this->assertSame('case', $run->getSubjectSchema());
		$this->assertSame('cron', $run->getTrigger());
		$this->assertSame('esra', $run->getTriggeredBy());
		$this->assertSame('none', $run->getError());
		$this->assertSame('org-1', $run->getOrganisation());
		$this->assertSame('2024-01-01T10:00:00+00:00', $run->getCreated()->format('c'));
		$this->assertSame('2024-01-02T11:00:00+00:00', $run->getUpdated()->format('c'));
		$this->assertNull($run->getMarking());
		$this->assertNull($run->getContext());
	}

	public function testWriteFallsBackToTheFlowTriggerThenManualAndDatesUpdatedAsCreated(): void {
		$entry = $this->runs()->write(write: $this->write(runs: [
			['status' => 'completed', 'subject' => 'a', 'created' => '2024-03-01T09:00:00+00:00'],
		], trigger: 'webhook'));
		$this->runs()->write(write: $this->write(runs: [['status' => 'failed', 'subject' => 'b']], trigger: null));

		$this->assertSame([], $entry, 'a run without a key records nothing');
		$this->assertSame('webhook', $this->inserted[0]->getTrigger());
		$this->assertNull($this->inserted[0]->getTriggeredBy());
		$this->assertNull($this->inserted[0]->getSubjectRegister());
		$this->assertSame('2024-03-01T09:00:00+00:00', $this->inserted[0]->getUpdated()->format('c'));
		$this->assertSame('manual', $this->inserted[1]->getTrigger());
		$this->assertInstanceOf(DateTime::class, $this->inserted[1]->getCreated());
	}

	public function testAWaitingRunIsParkedOnItsStep(): void {
		$entry = $this->runs()->write(write: $this->write(runs: [
			['key' => 'wacht', 'status' => 'suspended', 'node' => 'ask', 'subject' => 'case-1', 'triggeredBy' => 'esra'],
			['key' => 'klaar', 'status' => 'completed', 'subject' => 'case-2'],
		]));

		$this->assertSame(['waitsOn' => ['run-1' => 'ask'], 'runs' => ['wacht' => 'run-1', 'klaar' => 'run-2']], $this->numbered(value: $entry));
		$run  = $this->inserted[0];
		$item = ['json' => [], 'binary' => [], 'pairedItem' => ['item' => 0]];
		$this->assertSame(['ask' => 1], $run->getMarking());
		$this->assertSame(['ask' => [$item]], $run->getPlaceItems());
		$this->assertSame([$item], $run->getItems());
		$this->assertSame('esra', $run->getRunAs());
		$this->assertNull($run->getResumeAt());
		$this->assertSame(
			['runUuid' => 'run-1', 'flowId' => 'flow-1', 'triggeredBy' => 'esra', 'runAs' => 'esra', 'resumeState' => ['ask' => []]],
			$this->numbered(value: $run->getContext())
		);
		$this->assertNull($this->inserted[1]->getMarking());
	}

	public function testFillPutsTheTaskInTheSlotKeepsTheRestAndSetsTheHeartbeat(): void {
		$run = new FlowRun();
		$run->setUuid('run-1');
		$run->setUpdated(new DateTime('2020-01-01T00:00:00Z'));
		$run->setContext(['keep' => 1, 'resumeState' => ['ask' => ['taskUuid' => 'old', 'extra' => 'kept'], 'other' => ['x' => 1]]]);

		$before = new DateTime();
		$this->seeds(found: $run)->holdTask(slot: ['run' => 'run-1', 'node' => 'ask', 'task' => 'task-7']);

		$this->assertSame([$run], $this->updated);
		$context = $run->getContext();
		$this->assertSame(1, $context['keep']);
		$this->assertSame(['x' => 1], $context['resumeState']['other']);
		$this->assertSame('task-7', $context['resumeState']['ask']['taskUuid']);
		$this->assertSame('kept', $context['resumeState']['ask']['extra']);
		$this->assertNotFalse(DateTime::createFromFormat(DATE_ATOM, $context['resumeState']['ask']['askedAt']));
		$minutes = ($run->getResumeAt()->getTimestamp() - $before->getTimestamp()) / 60;
		$this->assertGreaterThanOrEqual(14.9, $minutes);
		$this->assertLessThanOrEqual(15.1, $minutes);
		$this->assertGreaterThanOrEqual($before->getTimestamp(), $run->getUpdated()->getTimestamp());
	}

	public function testFillOnAnEmptyContextOpensTheSlot(): void {
		$run = new FlowRun();
		$run->setUuid('run-2');

		$this->seeds(found: $run)->holdTask(slot: ['run' => 'run-2', 'node' => 'ask', 'task' => 'task-1']);

		$this->assertSame(['ask'], array_keys($run->getContext()['resumeState']));
		$this->assertSame(['taskUuid', 'askedAt'], array_keys($run->getContext()['resumeState']['ask']));
	}

	public function testATaskThatNamesNoRunChangesNothing(): void {
		$this->seeds()->holdTask(slot: ['run' => '  ', 'node' => 'ask', 'task' => 'task-1']);
		$this->assertSame([], $this->updated);
	}
}
