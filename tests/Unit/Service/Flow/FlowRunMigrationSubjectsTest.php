<?php

/**
 * Direct tests for FlowRunMigrationSubjects: the refusals and the outcome of a subject-wide migration.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\Flow\FlowRunMigrationSubjects;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Flow\FlowRunMigrationSubjects
 */
final class FlowRunMigrationSubjectsTest extends TestCase {

	/**
	 * Unreadable runs are refused as such, never read as "no runs".
	 *
	 * @return void
	 */
	public function testUnreadableRunsAreRefused(): void {
		$refusal = (new FlowRunMigrationSubjects())->subjectRefusal(live: null, targetDefinitionRef: '2');

		$this->assertFalse($refusal['migrated']);
		$this->assertStringContainsString('could not be read', $refusal['reason']);
		$this->assertSame([], $refusal['runs']);
	}//end testUnreadableRunsAreRefused()

	/**
	 * With no live runs there is nothing to move, and that counts as migrated.
	 *
	 * @return void
	 */
	public function testNoLiveRunsMeansNothingToMigrate(): void {
		$refusal = (new FlowRunMigrationSubjects())->liveRunsRefusal(live: [], targetDefinitionRef: '2');

		$this->assertTrue($refusal['migrated']);
		$this->assertStringContainsString('nothing to migrate', $refusal['reason']);
	}//end testNoLiveRunsMeansNothingToMigrate()

	/**
	 * A target that is not a version number names another flow and is refused with the run count.
	 *
	 * @return void
	 */
	public function testAnotherFlowIsRefusedWithTheCount(): void {
		$subjects = new FlowRunMigrationSubjects();

		$one = $subjects->liveRunsRefusal(live: [new FlowRun()], targetDefinitionRef: 'other-flow');
		$two = $subjects->liveRunsRefusal(live: [new FlowRun(), new FlowRun()], targetDefinitionRef: 'other-flow');

		$this->assertFalse($one['migrated']);
		$this->assertStringContainsString('1 flow run in progress', $one['reason']);
		$this->assertStringContainsString('2 flow runs in progress', $two['reason']);
	}//end testAnotherFlowIsRefusedWithTheCount()

	/**
	 * A version number with live runs is not refused here: the runs get migrated one by one.
	 *
	 * @return void
	 */
	public function testAVersionNumberIsNotRefused(): void {
		$this->assertNull((new FlowRunMigrationSubjects())->liveRunsRefusal(live: [new FlowRun()], targetDefinitionRef: '3'));
	}//end testAVersionNumberIsNotRefused()

	/**
	 * Every run moved: migrated, with the version in the reason. One failed: not migrated, with the first run's reason.
	 *
	 * @return void
	 */
	public function testOutcomeOverMixedRunOutcomes(): void {
		$subjects = new FlowRunMigrationSubjects();
		$moved    = [['migrated' => true, 'reason' => 'ok'], ['migrated' => true, 'reason' => 'ok']];
		$mixed    = [['migrated' => false, 'reason' => 'step gone'], ['migrated' => true, 'reason' => 'ok']];

		$all = $subjects->subjectOutcome(outcomes: $moved, targetDefinitionRef: '3');
		$some = $subjects->subjectOutcome(outcomes: $mixed, targetDefinitionRef: '3');

		$this->assertTrue($all['migrated']);
		$this->assertSame('Every run of this object moved to version 3.', $all['reason']);
		$this->assertSame($moved, $all['runs']);
		$this->assertFalse($some['migrated']);
		$this->assertSame('step gone', $some['reason']);
	}//end testOutcomeOverMixedRunOutcomes()
}//end class
