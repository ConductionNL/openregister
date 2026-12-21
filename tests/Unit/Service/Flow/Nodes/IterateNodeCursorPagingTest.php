<?php

/**
 * The repeat step paging by cursor, and every pass as a sub-step.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowPageCursor;
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use OCA\OpenRegister\Service\Flow\FlowStepReport;
use OCA\OpenRegister\Service\Flow\FlowSubStep;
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
 * IterateNode with `paging: cursor`.
 */
class IterateNodeCursorPagingTest extends TestCase {

	/**
	 * The node under test.
	 *
	 * @var IterateNode
	 */
	private IterateNode $node;

	/**
	 * The dispatcher the node drives its source and body through.
	 *
	 * @var FlowStepDispatcher|\PHPUnit\Framework\MockObject\MockObject
	 */
	private $dispatcher;

	/**
	 * Build the node with a mocked dispatcher.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('imagePath')->willReturn('/icon.svg');

		$this->dispatcher = $this->createMock(FlowStepDispatcher::class);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($this->dispatcher);

		$this->node = new IterateNode(presentation: new FlowNodePresentation(l10n: $l10n, urls: $urls), container: $container);

	}//end setUp()

	/**
	 * A source behind a token: each call reads one page and names the next.
	 *
	 * @param array<string|null, array{items: int, next: string|null}> $pages The pages by cursor ('' for the first).
	 * @param list<mixed>                                              $seen  Receives each cursor the source was handed.
	 *
	 * @return \Closure The dispatch callback.
	 */
	private function tokenSource(array $pages, array &$seen): \Closure {
		return static function (array $step, array $items, array $context) use ($pages, &$seen): array {
			if ($step['type'] !== 'src') {
				// The body never sees the cursor: only the source pages.
				if (isset($context[FlowPageCursor::CONTEXT_KEY]) === true) {
					throw new \LogicException('the body must not get the page cursor');
				}

				return $items;
			}

			$cursor = FlowPageCursor::fromContext(context: $context);
			$seen[] = $cursor->current();
			$page = $pages[(string)$cursor->current()];
			$report = $context[FlowStepReport::CONTEXT_KEY] ?? null;
			if ($report instanceof FlowStepReport) {
				$report->subStep(step: (new FlowSubStep(name: 'GET ' . (string)$cursor->current()))->count(key: 'objects', value: $page['items'])->succeeded());
			}

			$cursor->next(cursor: $page['next']);

			return array_fill(0, $page['items'], FlowItems::item(json: ['token' => $cursor->current()]));
		};
	}//end tokenSource()

	/**
	 * Each pass reads the page the previous one named, and the page called last ends the loop.
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-iteration/spec.md#scenario-a-cursor-source-reads-one-page-per-pass
	 *
	 * @return void
	 */
	public function testEachPassReadsThePageThePreviousOneNamed(): void {
		$seen = [];
		$this->dispatcher->method('dispatch')->willReturnCallback(
			$this->tokenSource(
				pages: [
					'' => ['items' => 2, 'next' => 'abc'],
					'abc' => ['items' => 2, 'next' => 'def'],
					'def' => ['items' => 1, 'next' => null],
				],
				seen: $seen
			)
		);

		$out = $this->node->execute(new FlowNodeCall(
			items: [],
			config: ['source' => ['type' => 'src'], 'body' => [['type' => 'body']], 'paging' => 'cursor'],
			context: []
		));

		$this->assertSame([null, 'abc', 'def'], $seen, 'the first page has no cursor; then each named one, and no request past the last');
		$this->assertCount(5, $out, 'the items of every page are kept');

	}//end testEachPassReadsThePageThePreviousOneNamed()

	/**
	 * The cursor is on the seed item, so a source's templates can read it.
	 *
	 * @return void
	 */
	public function testTheSeedItemCarriesTheCursor(): void {
		$seeds = [];
		$this->dispatcher->method('dispatch')->willReturnCallback(
			static function (array $step, array $items, array $context) use (&$seeds): array {
				if ($step['type'] !== 'src') {
					return $items;
				}

				$seeds[] = $items[0]['json']['iteration'];
				$cursor = FlowPageCursor::fromContext(context: $context);
				$cursor->next(cursor: ($cursor->current() === null) ? ['page' => 2] : null);

				return [FlowItems::item(json: [])];
			}
		);

		$this->node->execute(new FlowNodeCall(items: [], config: ['source' => ['type' => 'src'], 'body' => [['type' => 'b']], 'paging' => 'cursor'], context: []));

		$this->assertSame(['index' => 0, 'first' => true, 'cursor' => null], $seeds[0]);
		$this->assertSame(['index' => 1, 'first' => false, 'cursor' => ['page' => 2]], $seeds[1]);

	}//end testTheSeedItemCarriesTheCursor()

	/**
	 * An empty page that names a next page does not end the loop, and the body skips it.
	 *
	 * @return void
	 */
	public function testAnEmptyPageWithANextPageCarriesOn(): void {
		$seen = [];
		$bodyRuns = 0;
		$source = $this->tokenSource(
			pages: [
				'' => ['items' => 0, 'next' => 'abc'],
				'abc' => ['items' => 3, 'next' => null],
			],
			seen: $seen
		);
		$this->dispatcher->method('dispatch')->willReturnCallback(
			static function (array $step, array $items, array $context) use ($source, &$bodyRuns): array {
				if ($step['type'] === 'body') {
					$bodyRuns++;
				}

				return $source($step, $items, $context);
			}
		);

		$out = $this->node->execute(new FlowNodeCall(items: [], config: ['source' => ['type' => 'src'], 'body' => [['type' => 'body']], 'paging' => 'cursor'], context: []));

		$this->assertSame([null, 'abc'], $seen);
		$this->assertSame(1, $bodyRuns, 'the body runs only for the page with items');
		$this->assertCount(3, $out);

	}//end testAnEmptyPageWithANextPageCarriesOn()

	/**
	 * A source that does not answer the cursor fails the step instead of rereading page one until the limit.
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-iteration/spec.md#scenario-a-source-that-does-not-page-by-cursor-is-refused
	 *
	 * @return void
	 */
	public function testASourceThatIgnoresTheCursorFails(): void {
		$this->dispatcher->method('dispatch')->willReturn([FlowItems::item(json: [])]);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessageMatches('/does not page by cursor/');

		$this->node->execute(new FlowNodeCall(items: [], config: ['source' => ['type' => 'src'], 'body' => [['type' => 'b']], 'paging' => 'cursor'], context: []));

	}//end testASourceThatIgnoresTheCursorFails()

	/**
	 * Every page is a sub-step of the repeat step, with what the source recorded as its children.
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-iteration/spec.md#scenario-every-page-shows-in-the-run
	 *
	 * @return void
	 */
	public function testEveryPageIsASubStepWithTheSourcesSubStepsUnderIt(): void {
		$seen = [];
		$this->dispatcher->method('dispatch')->willReturnCallback(
			$this->tokenSource(
				pages: [
					'' => ['items' => 2, 'next' => 'abc'],
					'abc' => ['items' => 1, 'next' => null],
				],
				seen: $seen
			)
		);
		$report = new FlowStepReport();

		$this->node->execute(new FlowNodeCall(
			items: [],
			config: ['source' => ['type' => 'src'], 'body' => [['type' => 'body']], 'paging' => 'cursor'],
			context: [FlowStepReport::CONTEXT_KEY => $report]
		));
		$substeps = $report->take()['substeps'];

		$this->assertSame(['Page 1', 'Page 2'], array_column($substeps, 'name'));
		$this->assertSame(['index' => 0, 'cursor' => null], $substeps[0]['input']);
		$this->assertSame(['next' => 'abc', 'last' => false], $substeps[0]['output']);
		$this->assertSame(['items' => 2, 'out' => 2], $substeps[0]['counts']);
		$this->assertSame(['next' => null, 'last' => true], $substeps[1]['output']);
		$this->assertSame('GET ', $substeps[0]['substeps'][0]['name'], 'the source\'s own sub-step sits under its page');
		$this->assertSame('GET abc', $substeps[1]['substeps'][0]['name']);

	}//end testEveryPageIsASubStepWithTheSourcesSubStepsUnderIt()

	/**
	 * A page that fails is recorded as a failed sub-step before the error goes on.
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-iteration/spec.md#scenario-a-failing-page-is-a-failed-sub-step
	 *
	 * @return void
	 */
	public function testAFailingMiddlePageIsAFailedSubStep(): void {
		$calls = 0;
		$this->dispatcher->method('dispatch')->willReturnCallback(
			static function (array $step, array $items, array $context) use (&$calls): array {
				if ($step['type'] !== 'src') {
					return $items;
				}

				$calls++;
				if ($calls === 2) {
					throw new RuntimeException('page 2 answered 502');
				}

				FlowPageCursor::fromContext(context: $context)->next(cursor: $calls + 1);

				return [FlowItems::item(json: [])];
			}
		);
		$report = new FlowStepReport();

		try {
			$this->node->execute(new FlowNodeCall(
				items: [],
				config: ['source' => ['type' => 'src'], 'body' => [['type' => 'b']], 'paging' => 'cursor'],
				context: [FlowStepReport::CONTEXT_KEY => $report]
			));
			$this->fail('the page error must reach the engine');
		} catch (RuntimeException $error) {
			$this->assertSame('page 2 answered 502', $error->getMessage());
		}

		$substeps = $report->take()['substeps'];
		$this->assertSame(['completed', 'failed'], array_column($substeps, 'status'));
		$this->assertSame('page 2 answered 502', $substeps[1]['error']);

	}//end testAFailingMiddlePageIsAFailedSubStep()

	/**
	 * A suspended pass is recorded as skipped, not failed.
	 *
	 * @return void
	 */
	public function testASuspendedPassIsSkipped(): void {
		$this->dispatcher->method('dispatch')->willThrowException(new FlowSuspension(reason: 'rate limited'));
		$report = new FlowStepReport();

		try {
			$this->node->execute(new FlowNodeCall(
				items: [],
				config: ['source' => ['type' => 'src'], 'body' => [['type' => 'b']], 'paging' => 'cursor'],
				context: [FlowStepReport::CONTEXT_KEY => $report]
			));
		} catch (FlowSuspension) {
			// Expected: the suspension goes on to the engine.
		}

		$substeps = $report->take()['substeps'];
		$this->assertSame('skipped', $substeps[0]['status']);
		$this->assertSame('rate limited', $substeps[0]['error']);

	}//end testASuspendedPassIsSkipped()

	/**
	 * Paging by index, every pass is a sub-step too, the empty last one included.
	 *
	 * @return void
	 */
	public function testPagingByIndexRecordsEveryPass(): void {
		$pages = [[FlowItems::item(json: [])], []];
		$this->dispatcher->method('dispatch')->willReturnCallback(
			static function (array $step, array $items, array $context) use (&$pages): array {
				if ($step['type'] === 'src') {
					return array_shift($pages);
				}

				return $items;
			}
		);
		$report = new FlowStepReport();

		$this->node->execute(new FlowNodeCall(items: [], config: ['source' => ['type' => 'src'], 'body' => [['type' => 'b']]], context: [FlowStepReport::CONTEXT_KEY => $report]));
		$substeps = $report->take()['substeps'];

		$this->assertSame(['Pass 1', 'Pass 2'], array_column($substeps, 'name'));
		$this->assertSame(['items' => 1, 'out' => 1], $substeps[0]['counts']);
		$this->assertSame(['items' => 0], $substeps[1]['counts']);
		$this->assertArrayNotHasKey('output', $substeps[0]);

	}//end testPagingByIndexRecordsEveryPass()

	/**
	 * Paging by cursor still has its limit.
	 *
	 * @return void
	 */
	public function testACursorThatNeverEndsHitsTheLimit(): void {
		$this->dispatcher->method('dispatch')->willReturnCallback(
			static function (array $step, array $items, array $context): array {
				FlowPageCursor::fromContext(context: $context)?->next(cursor: 'again');

				return [FlowItems::item(json: [])];
			}
		);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessageMatches('/did not finish within 3 iterations/');

		$this->node->execute(new FlowNodeCall(items: [], config: ['source' => ['type' => 'src'], 'body' => [['type' => 'b']], 'paging' => 'cursor', 'maxIterations' => 3], context: []));

	}//end testACursorThatNeverEndsHitsTheLimit()

	/**
	 * An unknown paging mode is refused at save time.
	 *
	 * @return void
	 */
	public function testAnUnknownPagingModeIsRefused(): void {
		$this->expectException(UnexpectedValueException::class);

		$this->node->validateConfig(['source' => ['type' => 'src'], 'body' => [['type' => 'b']], 'paging' => 'offset']);

	}//end testAnUnknownPagingModeIsRefused()

	/**
	 * Outside a cursor-paged source, no cursor is found.
	 *
	 * @return void
	 */
	public function testNoCursorOutsideACursorPagedSource(): void {
		$this->assertNull(FlowPageCursor::fromContext(context: []));
		$this->assertNull(FlowPageCursor::fromContext(context: [FlowPageCursor::CONTEXT_KEY => 'not a cursor']));

	}//end testNoCursorOutsideACursorPagedSource()
}//end class
