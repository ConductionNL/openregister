<?php

/**
 * A repeat step that runs in slices: it pauses after a bounded slice and goes on from the page it kept.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-iteration-slices/specs/flow-iteration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowNodeResumeState;
use OCA\OpenRegister\Service\Flow\FlowPageCursor;
use OCA\OpenRegister\Service\Flow\FlowResumeState;
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use OCA\OpenRegister\Service\Flow\FlowSuspension;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCA\OpenRegister\Service\Flow\Nodes\IterateNode;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;
use UnexpectedValueException;

/**
 * Tests for slicing a repeat step across processes.
 */
final class IterateNodeSlicesTest extends TestCase {

	/**
	 * Six pages of two records, keyed by the cursor that names them.
	 */
	private const PAGES = ['' => 'p2', 'p2' => 'p3', 'p3' => 'p4', 'p4' => 'p5', 'p5' => 'p6', 'p6' => null];

	/**
	 * The pages the source read, in order.
	 *
	 * @var array<int, mixed>
	 */
	private array $read = [];

	/**
	 * The records the body saw, in order.
	 *
	 * @var array<int, string>
	 */
	private array $handled = [];

	/**
	 * The page on which the body fails, or null.
	 *
	 * @var string|null
	 */
	private ?string $failOn = null;

	/**
	 * The step under test.
	 *
	 * @var IterateNode
	 */
	private IterateNode $node;

	/**
	 * Build the node over a cursor source of six pages.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$dispatcher = $this->createMock(FlowStepDispatcher::class);
		$dispatcher->method('dispatch')->willReturnCallback(fn (array $step, array $items, array $context): array => $this->dispatch(step: $step, call: ['items' => $items, 'context' => $context]));
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($dispatcher);
		$this->node = new IterateNode(presentation: new FlowNodePresentation(l10n: $l10n, urls: $this->createMock(IURLGenerator::class)), container: $container);
	}//end setUp()

	/**
	 * The fake source and body.
	 *
	 * @param array $step The step.
	 * @param array $call The items and the context.
	 *
	 * @return array The items.
	 */
	private function dispatch(array $step, array $call): array {
		if ($step['type'] === 'src') {
			$cursor = FlowPageCursor::fromContext(context: $call['context']);
			$page = (string)$cursor->current();
			$this->read[] = $cursor->current();
			$cursor->next(cursor: self::PAGES[$page]);

			return [FlowItems::item(json: ['record' => $page . '-a']), FlowItems::item(json: ['record' => $page . '-b'])];
		}

		if ($step['type'] === 'slow') {
			usleep(600000);
		}

		foreach ($call['items'] as $item) {
			if ($this->failOn !== null && str_starts_with((string)$item['json']['record'], $this->failOn . '-') === true) {
				throw new RuntimeException('the body failed on ' . $this->failOn);
			}

			$this->handled[] = (string)$item['json']['record'];
		}

		return $call['items'];
	}//end dispatch()

	/**
	 * Run the step once, as one process of the run, against the run's resume state.
	 *
	 * @param FlowResumeState $state  The run's resume state.
	 * @param array           $config The slicing configuration.
	 * @param array           $seed   The record of the item that enters the step.
	 *
	 * @return array|FlowSuspension The items, or the suspension that paused the run.
	 */
	private function slice(FlowResumeState $state, array $config, array $seed=['seed' => true]): array|FlowSuspension {
		$config += ['source' => ['type' => 'src'], 'body' => [['type' => 'body']], 'paging' => 'cursor', 'collect' => false];
		try {
			return $this->node->execute(new FlowNodeCall(
				items: [FlowItems::item(json: $seed)],
				config: $config,
				context: [FlowNodeResumeState::CONTEXT_KEY => $state->forNode(nodeId: 'pages')]
			));
		} catch (FlowSuspension $suspension) {
			return $suspension;
		}
	}//end slice()

	/**
	 * After the passes of a slice the run pauses, to resume at once.
	 *
	 * @return void
	 */
	public function testASlicePausesTheRunAfterItsPasses(): void {
		$state = new FlowResumeState();

		$first = $this->slice(state: $state, config: ['passesPerRun' => 2]);

		$this->assertInstanceOf(FlowSuspension::class, $first);
		$this->assertNotNull($first->getResumeAt(), 'it resumes on a clock, not on a signal');
		$this->assertLessThanOrEqual(time(), $first->getResumeAt()->getTimestamp());
		$this->assertSame([null, 'p2'], $this->read);
		$this->assertSame(['index' => 2, 'cursor' => 'p3', 'progress' => ['passesDone' => 2, 'cursor' => 'p3', 'slices' => 1]], $state->read(nodeId: 'pages'));
	}//end testASlicePausesTheRunAfterItsPasses()

	/**
	 * Every slice goes on from the page the one before kept, and no page is read twice or skipped.
	 *
	 * @return void
	 */
	public function testEverySliceGoesOnFromThePageItKept(): void {
		$state = new FlowResumeState();

		$slices = 0;
		do {
			$result = $this->slice(state: $state, config: ['passesPerRun' => 2]);
			$slices++;
		} while ($result instanceof FlowSuspension);

		$this->assertSame(3, $slices);
		$this->assertSame([null, 'p2', 'p3', 'p4', 'p5', 'p6'], $this->read, 'each page once, in order');
		$this->assertCount(12, $this->handled);
		$this->assertSame([FlowItems::item(json: ['seed' => true])], $result, 'with collect off the step returns what entered it');
	}//end testEverySliceGoesOnFromThePageItKept()

	/**
	 * A pass that fails leaves the step at the last pass that completed, so a retry goes on from the failed page.
	 *
	 * @return void
	 */
	public function testAFailedPassIsRetriedFromItsPage(): void {
		$state = new FlowResumeState();
		$this->failOn = 'p4';
		try {
			$this->slice(state: $state, config: ['passesPerRun' => 10]);
			$this->fail('the body failure must surface');
		} catch (RuntimeException $failure) {
			$this->assertSame('the body failed on p4', $failure->getMessage());
		}

		$this->failOn = null;
		$this->read = [];
		$result = $this->slice(state: $state, config: ['passesPerRun' => 10]);

		$this->assertIsArray($result);
		$this->assertSame(['p4', 'p5', 'p6'], $this->read, 'the retry starts at the page that failed');
	}//end testAFailedPassIsRetriedFromItsPage()

	/**
	 * A slice also ends on its time limit.
	 *
	 * @return void
	 */
	public function testASliceEndsOnItsTimeLimit(): void {
		$state = new FlowResumeState();

		$result = $this->slice(state: $state, config: ['passesPerRun' => 100, 'maxSecondsPerRun' => 1, 'body' => [['type' => 'slow']]]);

		$this->assertInstanceOf(FlowSuspension::class, $result, 'whichever comes first: the time limit came first');
		$this->assertSame(2, $state->read(nodeId: 'pages')['index'], 'two passes of 0.6 s each pass the one-second limit');
		$this->assertSame([null, 'p2'], $this->read);
	}//end testASliceEndsOnItsTimeLimit()

	/**
	 * Without slicing the step runs every pass at once and collects, as before.
	 *
	 * @return void
	 */
	public function testWithoutSlicingEveryPassRunsAndIsCollected(): void {
		$out = $this->node->execute(new FlowNodeCall(
			items: [FlowItems::item(json: ['seed' => true])],
			config: ['source' => ['type' => 'src'], 'body' => [['type' => 'body']], 'paging' => 'cursor'],
			context: [FlowNodeResumeState::CONTEXT_KEY => (new FlowResumeState())->forNode(nodeId: 'pages')]
		));

		$this->assertCount(12, $out);
		$this->assertCount(6, $this->read);
	}//end testWithoutSlicingEveryPassRunsAndIsCollected()

	/**
	 * Every page is read from the items that entered the loop, so the source renders the same query each time.
	 *
	 * @return void
	 */
	public function testEveryCursorPageIsReadFromTheLoopsInput(): void {
		$seeds = [];
		$l10n = $this->createMock(IL10N::class);
		$dispatcher = $this->createMock(FlowStepDispatcher::class);
		$dispatcher->method('dispatch')->willReturnCallback(
			function (array $step, array $items, array $context) use (&$seeds): array {
				if ($step['type'] === 'src') {
					$seeds[] = $items[0]['json']['settings'] ?? null;
				}

				return $this->dispatch(step: $step, call: ['items' => $items, 'context' => $context]);
			}
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($dispatcher);
		$node = new IterateNode(presentation: new FlowNodePresentation(l10n: $l10n, urls: $this->createMock(IURLGenerator::class)), container: $container);

		$node->execute(new FlowNodeCall(
			items: [FlowItems::item(json: ['settings' => 'projects'])],
			config: ['source' => ['type' => 'src'], 'body' => [['type' => 'body']], 'paging' => 'cursor', 'collect' => false],
			context: []
		));

		$this->assertSame(array_fill(0, 6, 'projects'), $seeds);
	}//end testEveryCursorPageIsReadFromTheLoopsInput()

	/**
	 * A sliced step must not collect, and its bounds are positive whole numbers.
	 *
	 * @return void
	 */
	public function testASlicedStepThatCollectsIsRefused(): void {
		$valid = ['source' => ['type' => 'src'], 'body' => [['type' => 'body']], 'paging' => 'cursor'];
		$this->node->validateConfig($valid + ['passesPerRun' => 5, 'collect' => false]);

		foreach ([['passesPerRun' => 5], ['passesPerRun' => 0, 'collect' => false], ['maxSecondsPerRun' => '60', 'collect' => false], ['collect' => 'no']] as $config) {
			try {
				$this->node->validateConfig($valid + $config);
				$this->fail('refused: ' . json_encode($config));
			} catch (UnexpectedValueException $refused) {
				$this->assertNotSame('', $refused->getMessage());
			}
		}
	}//end testASlicedStepThatCollectsIsRefused()
	/**
	 * A slice size written as a placeholder is read from the item that enters the step.
	 *
	 * @return void
	 */
	public function testTheSliceSizeIsReadFromTheStepsInput(): void {
		$state = new FlowResumeState();
		$seed  = ['settings' => ['pagesPerSlice' => 3]];

		$first = $this->slice(state: $state, config: ['passesPerRun' => '{{ settings.pagesPerSlice }}'], seed: $seed);

		$this->assertInstanceOf(FlowSuspension::class, $first);
		$this->assertSame([null, 'p2', 'p3'], $this->read, 'three passes, as the input says');
	}//end testTheSliceSizeIsReadFromTheStepsInput()

	/**
	 * A placeholder that resolves to nothing usable fails the step instead of running it unsliced.
	 *
	 * @return void
	 */
	public function testAnUnusableSliceSizeFailsTheStep(): void {
		foreach ([[], ['settings' => ['pagesPerSlice' => 0]], ['settings' => ['pagesPerSlice' => 'many']]] as $seed) {
			$this->read = [];
			try {
				$this->slice(state: new FlowResumeState(), config: ['passesPerRun' => '{{ settings.pagesPerSlice }}'], seed: $seed);
				$this->fail('refused: ' . json_encode($seed));
			} catch (UnexpectedValueException $refused) {
				$this->assertStringContainsString('"passesPerRun"', $refused->getMessage());
			}
		}
	}//end testAnUnusableSliceSizeFailsTheStep()

	/**
	 * A slice size may be one whole placeholder; anything else that is not a number is refused on save.
	 *
	 * @return void
	 */
	public function testOnlyAWholePlaceholderIsAcceptedAsASliceSize(): void {
		$valid = ['source' => ['type' => 'src'], 'body' => [['type' => 'body']], 'paging' => 'cursor', 'collect' => false];
		$this->node->validateConfig($valid + ['passesPerRun' => '{{ settings.pagesPerSlice }}', 'maxSecondsPerRun' => '{{settings.seconds}}']);

		foreach (['5 pages', '{{ a }}{{ b }}', 'pages {{ a }}'] as $value) {
			try {
				$this->node->validateConfig($valid + ['passesPerRun' => $value]);
				$this->fail('refused: ' . $value);
			} catch (UnexpectedValueException $refused) {
				$this->assertNotSame('', $refused->getMessage());
			}
		}
	}//end testOnlyAWholePlaceholderIsAcceptedAsASliceSize()
}//end class
