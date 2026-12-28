<?php

/**
 * ExampleSetAccountsTeardown: the organisation part of an example set's remove.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetAccounts;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetAccountsTeardown;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetInstance;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRemovalRun;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetAccountsTeardown
 * @uses   \OCA\OpenRegister\Service\ExampleSet\ExampleSetRemovalRun
 */
class ExampleSetAccountsTeardownTest extends TestCase {

	/**
	 * A run holding the given organisations.
	 *
	 * @param array<int, string> $organisations The organisation uuids.
	 * @param array<int, string> $accounts      The accounts the record held.
	 *
	 * @return ExampleSetRemovalRun
	 */
	private function removalRun(array $organisations, array $accounts = []): ExampleSetRemovalRun {
		$run           = new ExampleSetRemovalRun('set-a', ['organisations' => $organisations]);
		$run->accounts = $accounts;
		$run->report   = ['removed' => ['organisations' => 0]];

		return $run;
	}//end removalRun()

	/**
	 * A deleted organisation is counted and leaves the record.
	 *
	 * @return void
	 */
	public function testADeletedOrganisationIsCountedAndForgotten(): void {
		$instance = $this->createMock(ExampleSetInstance::class);
		$instance->method('delete')->willReturn('deleted');
		$run = $this->removalRun(['o-1', 'o-2']);

		(new ExampleSetAccountsTeardown($this->createMock(ExampleSetAccounts::class), $instance))->organisations($run);

		$this->assertSame(2, $run->report['removed']['organisations']);
		$this->assertSame([], $run->record['organisations']);
	}//end testADeletedOrganisationIsCountedAndForgotten()

	/**
	 * An organisation that stays is named in the report with its reason and kept in the record.
	 *
	 * @return void
	 */
	public function testKeptOrganisationsAreReportedWithTheirReason(): void {
		$instance = $this->createMock(ExampleSetInstance::class);
		$instance->method('delete')->willReturnCallback(static fn (string $uuid) => match ($uuid) {
			'o-1' => ExampleSetInstance::FAILED,
			'o-2' => ExampleSetInstance::LEFT,
			default => ExampleSetInstance::IN_USE,
		});
		$run = $this->removalRun(['o-1', 'o-2', 'o-3']);

		(new ExampleSetAccountsTeardown($this->createMock(ExampleSetAccounts::class), $instance))->organisations($run);

		$this->assertSame(['o-1', 'o-2', 'o-3'], $run->record['organisations']);
		$this->assertSame(0, $run->report['removed']['organisations']);
		$this->assertSame(['OpenRegister organisation o-1'], $run->report['failed']);
		$this->assertSame(
			[
				'OpenRegister organisation o-2, which has members the set did not add',
				'OpenRegister organisation o-3, which objects the set did not remove still belong to',
			],
			$run->report['left']
		);
	}//end testKeptOrganisationsAreReportedWithTheirReason()

	/**
	 * Members the record held, and members that are no account any more, do not keep an organisation.
	 *
	 * @return void
	 */
	public function testIgnorableMembersAreTheRecordedAndTheVanishedAccounts(): void {
		$accounts = $this->createMock(ExampleSetAccounts::class);
		$accounts->method('userExists')->willReturnCallback(static fn (string $uid) => $uid === 'live');

		$seen     = [];
		$instance = $this->createMock(ExampleSetInstance::class);
		$instance->method('delete')->willReturnCallback(static function (string $uuid, ?callable $ignorable) use (&$seen) {
			$seen = [
				'recorded' => $ignorable('held'),
				'vanished' => $ignorable('gone'),
				'live'     => $ignorable('live'),
			];

			return 'deleted';
		});

		(new ExampleSetAccountsTeardown($accounts, $instance))->organisations($this->removalRun(['o-1'], ['held']));

		$this->assertSame(['recorded' => true, 'vanished' => true, 'live' => false], $seen);
	}//end testIgnorableMembersAreTheRecordedAndTheVanishedAccounts()
}//end class
