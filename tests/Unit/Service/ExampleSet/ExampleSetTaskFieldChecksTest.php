<?php

/**
 * Unit tests for the checks on a filled example-set task that read only the task and the set's accounts.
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
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-tasks-on-its-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\OpenRegister\Kernel\Contracts\TaskInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetExternalTask;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetTaskChecklist;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetTaskDates;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetTaskFieldChecks;
use OCA\OpenRegister\Support\NameList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The shape checks (fields, title and object, people, external party) and the timing checks (dates, checklist),
 * each in the order ExampleSetTasks asks them.
 */
#[CoversClass(ExampleSetTaskFieldChecks::class)]
#[UsesClass(ExampleSetExternalTask::class)]
#[UsesClass(ExampleSetTaskChecklist::class)]
#[UsesClass(ExampleSetTaskDates::class)]
#[UsesClass(NameList::class)]
final class ExampleSetTaskFieldChecksTest extends TestCase {

	private const USERS = ['ann', 'bob'];

	private const TASK = ['title' => 'Check the permit', 'objectUuid' => 'obj-1', 'assignee' => 'ann'];

	public function testAWellFormedTaskPassesEveryCheck(): void {
		$checks = new ExampleSetTaskFieldChecks();

		$this->assertSame(['', '', ''], $checks->shapeReasons(data: self::TASK, users: self::USERS));
		$this->assertSame(['', ''], $checks->timingReasons(data: self::TASK, now: time()));
	}//end testAWellFormedTaskPassesEveryCheck()

	public function testAnUnknownFieldIsNamed(): void {
		$reasons = (new ExampleSetTaskFieldChecks())->shapeReasons(data: self::TASK + ['colour' => 'red', 'size' => 2], users: self::USERS);

		$this->assertSame('field "colour", "size" is not a task field a set may write', $reasons[0]);
	}//end testAnUnknownFieldIsNamed()

	public function testATaskNeedsATitleAndAnObject(): void {
		$checks = new ExampleSetTaskFieldChecks();

		$this->assertSame('a task needs a title', $checks->shapeReasons(data: ['title' => '  '] + self::TASK, users: self::USERS)[0]);
		$this->assertSame(
			'a task needs the object it is on (objectUuid)',
			$checks->shapeReasons(data: ['objectUuid' => 7] + self::TASK, users: self::USERS)[0]
		);
	}//end testATaskNeedsATitleAndAnObject()

	public function testAPersonOutsideTheSetsAccountsIsRefused(): void {
		$checks = new ExampleSetTaskFieldChecks();

		$this->assertSame(
			'assignee "eve" is not an account the set creates or adopts',
			$checks->shapeReasons(data: ['assignee' => 'eve'] + self::TASK, users: self::USERS)[1]
		);
		$this->assertSame(
			'requester "eve" is not an account the set creates or adopts',
			$checks->shapeReasons(data: self::TASK + ['requester' => 'eve'], users: self::USERS)[1]
		);
	}//end testAPersonOutsideTheSetsAccountsIsRefused()

	public function testAnExternalTasksPartyIsNotCheckedAgainstTheAccounts(): void {
		$data = [
			'assignee'      => TaskInterface::EXTERNAL_PARTY_PREFIX.'party-9',
			'performerType' => TaskInterface::PERFORMER_EXTERNAL,
		] + self::TASK;

		$this->assertSame(['', '', ''], (new ExampleSetTaskFieldChecks())->shapeReasons(data: $data, users: self::USERS));
	}//end testAnExternalTasksPartyIsNotCheckedAgainstTheAccounts()

	public function testAnInternalTaskWithUploadRulesIsRefusedThirdInLine(): void {
		$reasons = (new ExampleSetTaskFieldChecks())->shapeReasons(data: self::TASK + ['uploadRules' => []], users: self::USERS);

		$this->assertSame(['', '', 'uploadRules apply to an external task only (performerType: external)'], $reasons);
	}//end testAnInternalTaskWithUploadRulesIsRefusedThirdInLine()

	public function testTheTimingChecksAreTheDatesThenTheChecklist(): void {
		$data = self::TASK + [
			'dueAt'     => '2030-01-10',
			'expiresAt' => '2030-01-01',
			'checklist' => 'not a list',
		];

		$reasons = (new ExampleSetTaskFieldChecks())->timingReasons(data: $data, now: time());

		$this->assertSame('expiresAt lies before dueAt: a task that dies before it is due is a configuration error', $reasons[0]);
		$this->assertSame('checklist must be a list of items', $reasons[1]);
	}//end testTheTimingChecksAreTheDatesThenTheChecklist()
}//end class
