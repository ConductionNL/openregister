<?php

/**
 * Unit tests for TaskStepGraph: a task's step config comes from the version
 * its run is pinned to, or the live document for an unpinned test run, and
 * a graph that cannot be resolved fails naming the flow and the version.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/flow-task-forms/spec.md#requirement-the-form-a-task-presents-is-the-one-its-flow-version-declared
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapper;
use OCA\OpenRegister\Db\FormLinkMapper;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Service\Flow\FlowPublishedGraph;
use OCA\OpenRegister\Service\Task\TaskFormResolverServices;
use OCA\OpenRegister\Service\Task\TaskStepGraph;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class TaskStepGraphTest extends TestCase {
	private const FLOW = 'flow-uuid-1';

	/**
	 * The live flow reader.
	 *
	 * @var FlowMapper&MockObject
	 */
	private FlowMapper&MockObject $flows;

	/**
	 * The published-graph reader.
	 *
	 * @var FlowPublishedGraph&MockObject
	 */
	private FlowPublishedGraph&MockObject $published;

	/**
	 * The lookup under test.
	 *
	 * @var TaskStepGraph
	 */
	private TaskStepGraph $graph;

	protected function setUp(): void {
		$this->flows     = $this->createMock(FlowMapper::class);
		$this->published = $this->createMock(FlowPublishedGraph::class);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters)
		);

		$this->graph = new TaskStepGraph(
			services: new TaskFormResolverServices(
				runs: $this->createMock(FlowRunMapper::class),
				flows: $this->flows,
				published: $this->published,
				formLinks: $this->createMock(FormLinkMapper::class),
			),
			l10n: $l10n
		);
	}//end setUp()

	private function task(string $nodeId): Task {
		$task = new Task();
		$task->setUuid('task-1');
		$task->setNodeId($nodeId);

		return $task;
	}//end task()

	private function flowRun(?int $version): FlowRun {
		$run = new FlowRun();
		$run->setUuid('run-1');
		$run->setFlowId(self::FLOW);
		$run->setFlowVersion($version);

		return $run;
	}//end flowRun()

	/**
	 * @return array<int, array<string, mixed>>
	 */
	private static function nodes(): array {
		return [
			['id' => 'start', 'config' => ['a' => 1]],
			'not a node',
			['id' => ' ask ', 'config' => ['formKind' => 'fields']],
			['id' => 'ask', 'config' => ['formKind' => 'second']],
		];
	}//end nodes()

	public function testPinnedRunReadsTheFirstMatchingStepOfItsPublishedVersion(): void {
		$this->published->method('ofRun')->willReturn(['nodes' => self::nodes()]);
		$this->flows->expects($this->never())->method('findByUuid');

		$this->assertSame(['formKind' => 'fields'], $this->graph->stepConfig($this->task(' ask'), $this->flowRun(3)));
	}//end testPinnedRunReadsTheFirstMatchingStepOfItsPublishedVersion()

	public function testUnpinnedTestRunReadsTheLiveDocument(): void {
		$this->published->expects($this->never())->method('ofRun');
		$live = new Flow();
		$live->setNodes(self::nodes());
		$this->flows->method('findByUuid')->with(self::FLOW)->willReturn($live);

		$this->assertSame(['a' => 1], $this->graph->stepConfig($this->task('start'), $this->flowRun(null)));
	}//end testUnpinnedTestRunReadsTheLiveDocument()

	public function testAStepWithoutConfigHasAnEmptyConfig(): void {
		$this->published->method('ofRun')->willReturn(['nodes' => [['id' => 'ask']]]);

		$this->assertSame([], $this->graph->stepConfig($this->task('ask'), $this->flowRun(1)));
	}//end testAStepWithoutConfigHasAnEmptyConfig()

	public function testAnUnresolvablePinnedVersionNamesTheFlowAndVersion(): void {
		$this->published->method('ofRun')->willReturn(null);

		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('Version 4 of flow '.self::FLOW.' cannot be resolved');

		$this->graph->stepConfig($this->task('ask'), $this->flowRun(4));
	}//end testAnUnresolvablePinnedVersionNamesTheFlowAndVersion()

	public function testAMissingLiveFlowSaysSo(): void {
		$this->flows->method('findByUuid')->willThrowException(new DoesNotExistException('gone'));

		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('Flow '.self::FLOW.' no longer exists.');

		$this->graph->stepConfig($this->task('ask'), $this->flowRun(null));
	}//end testAMissingLiveFlowSaysSo()

	public function testAMissingStepNamesTheStepTaskAndDraftVersion(): void {
		$live = new Flow();
		$live->setNodes(self::nodes());
		$this->flows->method('findByUuid')->willReturn($live);

		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('Version draft of flow '.self::FLOW.' has no step "review", so the form of task task-1 cannot be resolved.');

		$this->graph->stepConfig($this->task('review'), $this->flowRun(null));
	}//end testAMissingStepNamesTheStepTaskAndDraftVersion()
}//end class
