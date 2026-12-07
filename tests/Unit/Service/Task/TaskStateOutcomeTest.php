<?php

/**
 * Direct test of how a task outcome reads as approving or rejecting.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Service\Task\TaskState;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins TaskState's outcome readers and the approving set a step declares.
 */
class TaskStateOutcomeTest extends TestCase {

	/**
	 * Outcomes against the default approving set.
	 *
	 * @return array<string, array{string|null, bool, bool}>
	 */
	public static function outcomes(): array {
		return [
			'approved' => ['approved', true, false],
			'done' => ['done', true, false],
			'case and spaces' => ['  Approved ', true, false],
			'rejected' => ['rejected', false, true],
			'returned' => ['returned', false, true],
			'declined' => ['Declined', false, true],
			'denied' => [' denied', false, true],
			'unknown' => ['maybe', false, false],
			'empty' => ['', false, false],
			'null' => [null, false, false],
		];
	}//end outcomes()

	/**
	 * Approving and rejecting are read case- and space-insensitively.
	 *
	 * @param string|null $outcome   The recorded outcome.
	 * @param bool        $approving Whether it approves.
	 * @param bool        $rejecting Whether it rejects.
	 *
	 * @return void
	 */
	#[DataProvider('outcomes')]
	public function testDefaultReading(?string $outcome, bool $approving, bool $rejecting): void {
		$this->assertSame($approving, TaskState::isApprovingOutcome(outcome: $outcome));
		$this->assertSame($rejecting, TaskState::isRejectingOutcome(outcome: $outcome));
	}//end testDefaultReading()

	/**
	 * A declared approving set replaces the default, but can never make a
	 * rejecting outcome approve.
	 *
	 * @return void
	 */
	public function testADeclaredSetCannotApproveARejection(): void {
		$approving = ['akkoord', 'rejected'];
		$this->assertTrue(TaskState::isApprovingOutcome(outcome: 'Akkoord', approving: $approving));
		$this->assertFalse(TaskState::isApprovingOutcome(outcome: 'approved', approving: $approving));
		$this->assertFalse(TaskState::isApprovingOutcome(outcome: 'rejected', approving: $approving));
	}//end testADeclaredSetCannotApproveARejection()

	/**
	 * Declarations and the approving set they give.
	 *
	 * @return array<string, array{mixed, array, array}>
	 */
	public static function declarations(): array {
		return [
			'a list' => [['Akkoord', ' ok '], ['akkoord', 'ok'], ['akkoord', 'ok']],
			'blank and non-string entries dropped' => [['', '  ', 3, null, 'Ja'], ['ja'], ['ja']],
			'empty list' => [[], [], TaskState::APPROVING_OUTCOMES],
			'only blanks' => [['', ' '], [], TaskState::APPROVING_OUTCOMES],
			'not a list' => ['approved', [], TaskState::APPROVING_OUTCOMES],
			'null' => [null, [], TaskState::APPROVING_OUTCOMES],
		];
	}//end declarations()

	/**
	 * approvingSet() normalises a declaration; approvingSetOrDefault() falls
	 * back to the default when nothing usable is declared.
	 *
	 * @param mixed $declared  The declared set.
	 * @param array $set       What approvingSet() gives.
	 * @param array $orDefault What approvingSetOrDefault() gives.
	 *
	 * @return void
	 */
	#[DataProvider('declarations')]
	public function testApprovingSet(mixed $declared, array $set, array $orDefault): void {
		$this->assertSame($set, TaskState::approvingSet(declared: $declared));
		$this->assertSame($orDefault, TaskState::approvingSetOrDefault(declared: $declared));
	}//end testApprovingSet()
}//end class
