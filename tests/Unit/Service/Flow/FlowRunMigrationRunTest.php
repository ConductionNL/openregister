<?php

/**
 * FlowRunMigrationRun: the run being moved keeps the version it was on before the move.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\Flow\FlowRunMigration;
use OCA\OpenRegister\Service\Flow\FlowRunMigrationRun;
use PHPUnit\Framework\TestCase;

/**
 * Tests for FlowRunMigrationRun.
 */
class FlowRunMigrationRunTest extends TestCase {

	/**
	 * The run's current version is captured as the version it moves from.
	 *
	 * @return void
	 */
	public function testTheRunsCurrentVersionIsCapturedAsTheVersionItMovesFrom(): void {
		$run = new FlowRun();
		$run->setFlowVersion(3);
		$migration = new FlowRunMigration(runUuid: 'run-1', targetVersion: 5, reason: 'Fix', actor: 'admin');

		$moving = new FlowRunMigrationRun(run: $run, migration: $migration);

		$this->assertSame(expected: 3, actual: $moving->from);
	}//end testTheRunsCurrentVersionIsCapturedAsTheVersionItMovesFrom()

	/**
	 * The captured version does not follow a later write to the run.
	 *
	 * @return void
	 */
	public function testTheCapturedVersionDoesNotFollowALaterWriteToTheRun(): void {
		$run = new FlowRun();
		$run->setFlowVersion(3);
		$moving = new FlowRunMigrationRun(
			run: $run,
			migration: new FlowRunMigration(runUuid: 'run-1', targetVersion: 5, reason: 'Fix', actor: 'admin')
		);

		$run->setFlowVersion(5);

		$this->assertSame(expected: 3, actual: $moving->from);
		$this->assertSame(expected: 5, actual: $moving->run->getFlowVersion());
	}//end testTheCapturedVersionDoesNotFollowALaterWriteToTheRun()

	/**
	 * A run with no version yet moves from nothing, and the migration is kept as asked.
	 *
	 * @return void
	 */
	public function testARunWithNoVersionMovesFromNothingAndKeepsTheMigration(): void {
		$migration = new FlowRunMigration(runUuid: 'run-2', targetVersion: 2, reason: 'Start', actor: 'bot');

		$moving = new FlowRunMigrationRun(run: new FlowRun(), migration: $migration);

		$this->assertSame(expected: null, actual: $moving->from);
		$this->assertSame(expected: $migration, actual: $moving->migration);
	}//end testARunWithNoVersionMovesFromNothingAndKeepsTheMigration()

}//end class
