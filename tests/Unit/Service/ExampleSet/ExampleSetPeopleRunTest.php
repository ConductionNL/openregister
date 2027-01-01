<?php

/**
 * Unit tests for ExampleSetPeopleRun.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetAccountsInstall;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetAccountTerms;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The record a people run keeps of the group names it changed.
 */
#[CoversClass(ExampleSetPeopleRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAccountTerms::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAccountsInstall::class)]
class ExampleSetPeopleRunTest extends TestCase {

	/**
	 * A run with the given record.
	 *
	 * @param array<string, mixed> $record The record.
	 *
	 * @return ExampleSetPeopleRun
	 */
	private function peopleRun(array $record): ExampleSetPeopleRun {
		$install = new ExampleSetAccountsInstall(
			plan: [],
			terms: new ExampleSetAccountTerms(set: 'demo', adopt: [], password: 'demo')
		);

		return new ExampleSetPeopleRun(install: $install, record: $record);
	}//end peopleRun()

	/**
	 * The first name change of a group is recorded.
	 *
	 * @return void
	 */
	public function testTheFirstNameChangeOfAGroupIsRecorded(): void {
		$run = $this->peopleRun(record: ['users' => []]);

		$run->keepFirstGroupName(gid: 'team', names: ['old' => 'team', 'new' => 'The team']);

		$this->assertSame(expected: ['team' => ['old' => 'team', 'new' => 'The team']], actual: $run->record['groupNames']);
	}//end testTheFirstNameChangeOfAGroupIsRecorded()

	/**
	 * A later change of the same group keeps the original name, and another group gets its own entry.
	 *
	 * @return void
	 */
	public function testALaterChangeKeepsTheOriginalName(): void {
		$run = $this->peopleRun(record: ['groupNames' => ['team' => ['old' => 'Team', 'new' => 'The team']]]);

		$run->keepFirstGroupName(gid: 'team', names: ['old' => 'The team', 'new' => 'Our team']);
		$run->keepFirstGroupName(gid: 'board', names: ['old' => '', 'new' => 'Board']);

		$this->assertSame(
			expected: [
				'team'  => ['old' => 'Team', 'new' => 'The team'],
				'board' => ['old' => '', 'new' => 'Board'],
			],
			actual: $run->record['groupNames']
		);
	}//end testALaterChangeKeepsTheOriginalName()
}//end class
