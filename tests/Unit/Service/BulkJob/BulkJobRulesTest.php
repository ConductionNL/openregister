<?php

/**
 * BulkJobRules: the pause, retry and stored-row rules that need neither store nor queue.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\BulkJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\BulkJob;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\BulkAction\BulkActionInterface;
use OCA\OpenRegister\BulkAction\ReversibleBulkActionInterface;
use OCA\OpenRegister\Db\BulkJob;
use OCA\OpenRegister\Exception\BulkJobRefusedException;
use OCA\OpenRegister\Service\BulkJob\BulkJobRules;
use PHPUnit\Framework\TestCase;

class BulkJobRulesTest extends TestCase {

	/**
	 * The rules under test.
	 *
	 * @var BulkJobRules
	 */
	private BulkJobRules $rules;

	protected function setUp(): void {
		$this->rules = new BulkJobRules();
	}

	private function job(string $state, string $selectionType=BulkJob::SELECTION_IDS): BulkJob {
		$job = new BulkJob();
		$job->setState($state);
		$job->setSelectionType($selectionType);

		return $job;
	}

	public function testARunningJobOverIdsCanBePaused(): void {
		$this->rules->assertPausable(job: $this->job(BulkJob::STATE_RUNNING));
		$this->addToAssertionCount(1);
	}

	public function testAJobThatIsNotRunningCannotBePaused(): void {
		$this->expectException(BulkJobRefusedException::class);
		$this->expectExceptionMessage('Only a running job can be paused. This one is previewed.');
		$this->rules->assertPausable(job: $this->job(BulkJob::STATE_PREVIEWED));
	}

	public function testAnImportJobCannotBePaused(): void {
		$this->expectException(BulkJobRefusedException::class);
		$this->expectExceptionMessage('An import job cannot be paused.');
		$this->rules->assertPausable(job: $this->job(BulkJob::STATE_RUNNING, BulkJob::SELECTION_FILE_ROWS));
	}

	public function testAStoppedJobMayBeRetriedAndAStalledRunningOneToo(): void {
		$this->rules->assertStopped(job: $this->job(BulkJob::STATE_FAILED), stalled: false);
		$this->rules->assertStopped(job: $this->job(BulkJob::STATE_RUNNING), stalled: true);
		$this->addToAssertionCount(1);
	}

	public function testALiveRunningJobCannotBeRetried(): void {
		$this->expectException(BulkJobRefusedException::class);
		$this->expectExceptionMessage('Only a job that has stopped can be retried.');
		$this->rules->assertStopped(job: $this->job(BulkJob::STATE_RUNNING), stalled: false);
	}

	public function testTheRetryReportCountsRetriesAndRecoveredStalls(): void {
		$job = $this->job(BulkJob::STATE_FAILED);
		$job->setApplied(4);
		$job->setReport(['retries' => 1]);

		$report = $this->rules->retryReport(job: $job, stalled: true);
		$this->assertSame(2, $report['retries']);
		$this->assertSame(1, $report['stalledRunsRecovered']);
		$this->assertSame(4, $report['skippedAsAlreadyApplied']);

		$plain = $this->rules->retryReport(job: $this->job(BulkJob::STATE_FAILED), stalled: false);
		$this->assertArrayNotHasKey('stalledRunsRecovered', $plain);
	}

	public function testAnActionThatCannotBeReversedStoresNoWindow(): void {
		$action = $this->createMock(BulkActionInterface::class);

		$this->assertSame(['reversalWindow' => null, 'reversibleUntil' => null], $this->rules->reversalFields(action: $action));
	}

	public function testAReversibleActionStoresItsWindowAndDeadline(): void {
		$action = $this->createMock(ReversibleBulkActionInterface::class);
		$action->method('getReversalWindow')->willReturn(3600);

		$fields = $this->rules->reversalFields(action: $action);
		$this->assertSame(3600, $fields['reversalWindow']);
		$this->assertGreaterThan(time() + 3500, $fields['reversibleUntil']->getTimestamp());
	}
}
