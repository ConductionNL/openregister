<?php

/**
 * Characterisation tests for the small static helpers TaskService's sequence-field
 * refusal and substitution return are built from.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskAudit;
use OCA\OpenRegister\Service\Task\TaskService;
use OCA\OpenRegister\Service\Task\TaskSubstitution;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The static helpers of TaskService, read through reflection.
 */
class TaskServiceSubstitutionHelpersTest extends TestCase {

	/**
	 * Call a private static helper.
	 *
	 * @param string              $method The helper.
	 * @param array<string,mixed> $args   Its named arguments.
	 *
	 * @return mixed
	 */
	private static function call(string $method, array $args): mixed {
		return (new ReflectionMethod(TaskService::class, $method))->invoke(null, ...$args);
	}//end call()

	/**
	 * Sequence fields come in declaration order, then the snapshot's approving outcomes.
	 *
	 * @return void
	 */
	public function testGivenSequenceFieldsListsEveryGivenField(): void {
		$data = [
			'legacyStepId' => 'step',
			'sequenceUuid' => 'seq',
			'sequencePosition' => null,
			'templateSnapshot' => ['approvingOutcomes' => null],
		];

		self::assertSame(['sequenceUuid', 'legacyStepId', 'templateSnapshot.approvingOutcomes'], self::call('givenSequenceFields', ['data' => $data]));
		self::assertSame([], self::call('givenSequenceFields', ['data' => ['templateSnapshot' => 'not an array', 'title' => 'x']]));
		self::assertSame([], self::call('givenSequenceFields', ['data' => ['templateSnapshot' => ['role' => 'clerks']]]));
	}//end testGivenSequenceFieldsListsEveryGivenField()

	/**
	 * An open task with both people trimmed answers the pair; anything else null.
	 *
	 * @return void
	 */
	public function testAbsentAndStandIn(): void {
		$task = new Task();
		$task->setState('open');
		$task->setOnBehalfOf(' alice ');
		$task->setAssignee(' bob ');
		self::assertSame(['alice', 'bob'], self::call('absentAndStandIn', ['task' => $task]));

		$task->setAssignee('  ');
		self::assertNull(self::call('absentAndStandIn', ['task' => $task]));

		$task->setAssignee('bob');
		$task->setOnBehalfOf(null);
		self::assertNull(self::call('absentAndStandIn', ['task' => $task]));

		$task->setOnBehalfOf('alice');
		$task->setState(Task::TERMINAL_STATES[0]);
		self::assertNull(self::call('absentAndStandIn', ['task' => $task]));
	}//end testAbsentAndStandIn()

	/**
	 * The stand-in acting or a reassigning action ends the hold; another actor's comment does not.
	 *
	 * @return void
	 */
	public function testMovesAwayFrom(): void {
		$entry = new TaskAudit();
		$entry->setActor('bob');
		$entry->setAction('comment');
		self::assertTrue(self::call('movesAwayFrom', ['entry' => $entry, 'standIn' => 'bob']));
		self::assertFalse(self::call('movesAwayFrom', ['entry' => $entry, 'standIn' => 'carol']));

		$entry->setActor('admin');
		$entry->setAction(TaskSubstitution::ACTION_RETURN);
		self::assertTrue(self::call('movesAwayFrom', ['entry' => $entry, 'standIn' => 'bob']));
		$entry->setAction('reassign');
		self::assertTrue(self::call('movesAwayFrom', ['entry' => $entry, 'standIn' => 'bob']));
	}//end testMovesAwayFrom()
}//end class
