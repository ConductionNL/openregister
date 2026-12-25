<?php

/**
 * Sub-steps in a step's report: storage, bounds and nesting.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowStepReport;
use OCA\OpenRegister\Service\Flow\FlowSubStep;
use OCA\OpenRegister\Service\Flow\FlowSubStepLog;
use PHPUnit\Framework\TestCase;

/**
 * FlowStepReport sub-steps, FlowSubStepLog and FlowSubStep.
 */
class FlowStepReportSubStepsTest extends TestCase {

	/**
	 * A sub-step is stored with its name, status, summaries, counts, error and duration.
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-run-substeps/spec.md#scenario-a-page-is-recorded-as-a-sub-step
	 *
	 * @return void
	 */
	public function testASubStepIsStoredWithEveryField(): void {
		$report = new FlowStepReport();
		$report->put(key: 'fetch', value: ['objects' => 3]);
		$report->subStep(
			step: (new FlowSubStep(name: 'Page 1'))
				->input(input: ['endpoint' => '/items', 'page' => 1])
				->output(output: ['next' => 2])
				->count(key: 'objects', value: 3)
				->succeeded()
		);
		$report->subStep(step: (new FlowSubStep(name: 'Page 2'))->failed(error: 'HTTP 502'));

		$detail = $report->take();

		$this->assertSame(['objects' => 3], $detail['fetch'], 'put() detail is kept beside the sub-steps');
		$this->assertCount(2, $detail['substeps']);
		$first = $detail['substeps'][0];
		$this->assertSame('Page 1', $first['name']);
		$this->assertSame('completed', $first['status']);
		$this->assertSame(['endpoint' => '/items', 'page' => 1], $first['input']);
		$this->assertSame(['next' => 2], $first['output']);
		$this->assertSame(['objects' => 3], $first['counts']);
		$this->assertIsInt($first['durationMs']);
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}\+00:00$/', $first['startedAt']);
		$this->assertArrayNotHasKey('error', $first);
		$this->assertSame('failed', $detail['substeps'][1]['status']);
		$this->assertSame('HTTP 502', $detail['substeps'][1]['error']);
		$this->assertArrayNotHasKey('substepsOmitted', $detail);

	}//end testASubStepIsStoredWithEveryField()

	/**
	 * Taking the report clears its sub-steps, so they never land on the next step's entry.
	 *
	 * @return void
	 */
	public function testTakeClearsTheSubSteps(): void {
		$report = new FlowStepReport();
		$report->subStep(step: (new FlowSubStep(name: 'one'))->succeeded());
		$report->take();

		$this->assertSame([], $report->take());

	}//end testTakeClearsTheSubSteps()

	/**
	 * Past the top-level limit sub-steps are counted, not stored.
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-run-substeps/spec.md#scenario-a-long-read-keeps-its-first-sub-steps-and-counts-the-rest
	 *
	 * @return void
	 */
	public function testPastTheLimitSubStepsAreCounted(): void {
		$report = new FlowStepReport();
		$total = (FlowSubStepLog::MAX_SUBSTEPS + 7);
		for ($index = 1; $index <= $total; $index++) {
			$report->subStep(step: (new FlowSubStep(name: 'Page ' . $index))->succeeded());
		}

		$detail = $report->take();

		$this->assertCount(FlowSubStepLog::MAX_SUBSTEPS, $detail['substeps']);
		$this->assertSame('Page 1', $detail['substeps'][0]['name'], 'the first sub-steps are the ones kept');
		$this->assertSame(['count' => 7, 'failed' => 0], $detail['substepsOmitted']);

	}//end testPastTheLimitSubStepsAreCounted()

	/**
	 * A failure past the limit is still stored, from the failed reserve, and the reserve is bounded too.
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-run-substeps/spec.md#scenario-a-failure-late-in-a-long-read-stays-visible
	 *
	 * @return void
	 */
	public function testFailuresPastTheLimitAreKeptFromAReserve(): void {
		$log = new FlowSubStepLog();
		for ($index = 0; $index < FlowSubStepLog::MAX_SUBSTEPS; $index++) {
			$log->add(step: (new FlowSubStep(name: 'ok'))->succeeded());
		}

		$log->add(step: (new FlowSubStep(name: 'late failure'))->failed(error: 'boom'));
		$log->add(step: (new FlowSubStep(name: 'late success'))->succeeded());
		for ($index = 0; $index < FlowSubStepLog::FAILED_RESERVE; $index++) {
			$log->add(step: (new FlowSubStep(name: 'more failures'))->failed(error: 'boom'));
		}

		$detail = $log->take();

		$this->assertCount((FlowSubStepLog::MAX_SUBSTEPS + FlowSubStepLog::FAILED_RESERVE), $detail['substeps']);
		$this->assertSame('late failure', $detail['substeps'][FlowSubStepLog::MAX_SUBSTEPS]['name']);
		$this->assertSame(['count' => 2, 'failed' => 1], $detail['substepsOmitted'], 'the late success and the failure past the reserve are counted');

	}//end testFailuresPastTheLimitAreKeptFromAReserve()

	/**
	 * Sub-steps recorded while one is open become its children, in order.
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-run-substeps/spec.md#scenario-a-page-read-inside-a-pass-sits-under-that-pass
	 *
	 * @return void
	 */
	public function testSubStepsNestUnderAnOpenSubStep(): void {
		$report = new FlowStepReport();
		$report->beginSubStep(step: new FlowSubStep(name: 'Pass 1'));
		$report->subStep(step: (new FlowSubStep(name: 'GET page 1'))->count(key: 'objects', value: 2)->succeeded());
		$report->subStep(step: (new FlowSubStep(name: 'write'))->succeeded());
		$report->endSubStep();
		$report->subStep(step: (new FlowSubStep(name: 'after'))->succeeded());

		$detail = $report->take();

		$this->assertSame(['Pass 1', 'after'], array_column($detail['substeps'], 'name'));
		$this->assertSame(['GET page 1', 'write'], array_column($detail['substeps'][0]['substeps'], 'name'));
		$this->assertArrayNotHasKey('substeps', $detail['substeps'][1]);

	}//end testSubStepsNestUnderAnOpenSubStep()

	/**
	 * Children are bounded per parent, and the omitted count sits on the parent.
	 *
	 * @return void
	 */
	public function testChildrenAreBoundedPerParent(): void {
		$log = new FlowSubStepLog();
		$log->begin(step: new FlowSubStep(name: 'parent'));
		for ($index = 0; $index < (FlowSubStepLog::MAX_CHILDREN + 3); $index++) {
			$log->add(step: (new FlowSubStep(name: 'child'))->succeeded());
		}

		$log->end();
		$parent = $log->take()['substeps'][0];

		$this->assertCount(FlowSubStepLog::MAX_CHILDREN, $parent['substeps']);
		$this->assertSame(['count' => 3, 'failed' => 0], $parent['substepsOmitted']);

	}//end testChildrenAreBoundedPerParent()

	/**
	 * Below the deepest kept level, sub-steps are only counted on their parent.
	 *
	 * @return void
	 */
	public function testSubStepsBelowTheDeepestLevelAreCounted(): void {
		$log = new FlowSubStepLog();
		for ($depth = 1; $depth <= FlowSubStepLog::MAX_DEPTH; $depth++) {
			$log->begin(step: new FlowSubStep(name: 'level ' . $depth));
		}

		$log->add(step: (new FlowSubStep(name: 'too deep'))->failed(error: 'x'));
		$detail = $log->take();

		$deepest = $detail['substeps'][0]['substeps'][0]['substeps'][0];
		$this->assertSame('level 3', $deepest['name']);
		$this->assertArrayNotHasKey('substeps', $deepest);
		$this->assertSame(['count' => 1, 'failed' => 1], $deepest['substepsOmitted']);

	}//end testSubStepsBelowTheDeepestLevelAreCounted()

	/**
	 * A sub-step still open when the report is taken is closed and kept, not lost.
	 *
	 * @return void
	 */
	public function testAnOpenSubStepIsKeptWhenTaken(): void {
		$report = new FlowStepReport();
		$report->beginSubStep(step: new FlowSubStep(name: 'unfinished'));
		$report->subStep(step: (new FlowSubStep(name: 'child'))->succeeded());

		$detail = $report->take();

		$this->assertSame('unfinished', $detail['substeps'][0]['name']);
		$this->assertSame('child', $detail['substeps'][0]['substeps'][0]['name']);

	}//end testAnOpenSubStepIsKeptWhenTaken()

	/**
	 * Ending with nothing open is harmless.
	 *
	 * @return void
	 */
	public function testEndingWithNothingOpenDoesNothing(): void {
		$report = new FlowStepReport();
		$report->endSubStep();

		$this->assertSame([], $report->take());

	}//end testEndingWithNothingOpenDoesNothing()

	/**
	 * Names, errors and summary values are cut; summaries keep a bounded number of keys.
	 *
	 * @return void
	 */
	public function testEveryPartOfASubStepIsBounded(): void {
		$input = [];
		for ($index = 0; $index < (FlowSubStep::MAX_SUMMARY_KEYS + 5); $index++) {
			$input['k' . $index] = $index;
		}

		$input['k0'] = str_repeat('a', (FlowSubStep::MAX_VALUE_LENGTH * 2));
		$input['k1'] = ['nested' => str_repeat('b', (FlowSubStep::MAX_VALUE_LENGTH * 2))];

		$entry = (new FlowSubStep(name: str_repeat('n', 1000)))
			->input(input: $input)
			->failed(error: str_repeat('e', 5000))
			->toArray();

		$this->assertSame(FlowSubStep::MAX_NAME_LENGTH, mb_strlen($entry['name']));
		$this->assertSame(FlowSubStep::MAX_ERROR_LENGTH, mb_strlen($entry['error']));
		$this->assertStringEndsWith(FlowSubStep::TRUNCATION_MARKER, $entry['error']);
		$this->assertCount(FlowSubStep::MAX_SUMMARY_KEYS, $entry['input']);
		$this->assertSame(FlowSubStep::MAX_VALUE_LENGTH, mb_strlen($entry['input']['k0']));
		$this->assertIsString($entry['input']['k1'], 'a nested value is kept as JSON text');
		$this->assertStringStartsWith('{"nested":"bbb', $entry['input']['k1']);
		$this->assertSame(2, $entry['input']['k2'], 'a short scalar is kept as it is');

	}//end testEveryPartOfASubStepIsBounded()

	/**
	 * A skipped sub-step carries its reason under `error`.
	 *
	 * @return void
	 */
	public function testASkippedSubStepCarriesItsReason(): void {
		$entry = (new FlowSubStep(name: 'Page 4'))->skipped(reason: 'rate limited')->toArray();

		$this->assertSame('skipped', $entry['status']);
		$this->assertSame('rate limited', $entry['error']);

	}//end testASkippedSubStepCarriesItsReason()
}//end class
